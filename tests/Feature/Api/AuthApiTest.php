<?php

namespace Tests\Feature\Api;

use App\Mail\OtpMail;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\Admin;
use App\Models\Contractor;
use App\Models\LinkRequest;
use App\Models\Site;
use App\Models\Worker;
use App\Services\ContractorActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['hajri.dev_otp' => false, 'hajri.auto_approve_contractors' => false]);
    }

    /** The code from the last OTP email sent. */
    protected function lastCode(): string
    {
        $code = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    protected function contractorSignup(array $overrides = []): TestResponse
    {
        return $this->postJson('/v1/auth/signup', array_replace_recursive([
            'role' => 'contractor',
            'name' => 'Ramji Prajapat',
            'mobile' => '9876543210',
            'email' => ' Ramji.Prajapat@Gmail.com ',
            'password' => 'Hajri2026',
            'contractor' => ['trade' => 'Civil contractor', 'firstSiteName' => 'Shanti Nagar, Block B'],
        ], $overrides));
    }

    /** Signs a contractor up through the API and returns the Session. */
    protected function signedUpContractor(): array
    {
        $challengeId = $this->contractorSignup()->json('data.challenge.challengeId');

        return $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challengeId, 'otp' => $this->lastCode()])->json('data.session');
    }

    protected function worker(string $mobile = '9812345601', ?string $email = null): Account
    {
        return Account::create(['name' => 'Ramesh Yadav', 'mobile' => $mobile, 'email' => $email, 'email_verified_at' => $email ? now() : null, 'password' => 'ramesh1', 'is_worker' => true]);
    }

    protected function login(string $role, string $mobile, string $password): TestResponse
    {
        return $this->postJson('/v1/auth/login', compact('role', 'mobile', 'password'));
    }

    // ---- Signup (§2.1, §2.2) ----

    public function test_contractor_signup_sends_an_otp_then_creates_a_pending_contractor(): void
    {
        $res = $this->contractorSignup()->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.session', null);

        $challenge = $res->json('data.challenge');
        $this->assertSame('ra•••@gmail.com', $challenge['emailMasked']);
        $this->assertArrayNotHasKey('devOtp', $challenge);
        $this->assertSame(0, Account::count());   // nothing exists until the OTP is verified

        $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challenge['challengeId'], 'otp' => '000000'])
            ->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'OTP_INVALID')
            ->assertJsonPath('error.attemptsLeft', 4)
            ->assertJsonPath('error.fields.otp.0', 'Wrong code');

        $session = $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challenge['challengeId'], 'otp' => $this->lastCode()])
            ->assertOk()
            ->assertJsonPath('data.worker', null)
            ->json('data.session');

        $this->assertSame('contractor', $session['role']);
        $this->assertSame('pending_admin', $session['account']['contractor']['status']);
        $this->assertSame('ramji.prajapat@gmail.com', $session['account']['email']);
        $this->assertTrue($session['account']['emailVerified']);
        $this->assertSame(['contractor'], $session['account']['roles']);
        $this->assertSame('Shanti Nagar, Block B', Site::first()->name);   // first site made on the server
        $this->assertGreaterThan(0, Site::first()->rev);

        // The awaiting screen's "Check again"
        $this->withToken($session['accessToken'])->getJson('/v1/auth/me')
            ->assertOk()->assertJsonPath('data.contractor.status', 'pending_admin');

        // A pending contractor logs in normally (200, not an error)
        $this->login('contractor', '9876543210', 'Hajri2026')->assertOk()->assertJsonPath('data.account.contractor.status', 'pending_admin');
    }

    public function test_auto_approve_for_testing(): void
    {
        config(['hajri.auto_approve_contractors' => true]);

        $this->assertSame('active', $this->signedUpContractor()['account']['contractor']['status']);
    }

    public function test_signup_conflicts_and_validation(): void
    {
        $this->signedUpContractor();

        $this->contractorSignup(['email' => 'other@gmail.com'])->assertStatus(409)->assertJsonPath('error.code', 'MOBILE_TAKEN');
        $this->contractorSignup(['mobile' => '9876500001'])->assertStatus(409)->assertJsonPath('error.code', 'EMAIL_TAKEN');

        // Same mobile, other role (OQ-12)
        $this->postJson('/v1/auth/signup', ['role' => 'worker', 'name' => 'Ramji', 'mobile' => '9876543210', 'password' => 'secret1'])
            ->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_EXISTS_OTHER_ROLE');

        $this->postJson('/v1/auth/signup', ['role' => 'contractor', 'name' => '', 'mobile' => '12345', 'password' => '123'])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['name', 'mobile', 'email', 'password', 'contractor']]]);
    }

    public function test_worker_without_email_is_created_at_once_and_matched_to_contractors(): void
    {
        $session = $this->signedUpContractor();
        $contractor = Contractor::first();
        $row = Worker::create(['contractor_id' => $contractor->id, 'name' => 'Ramesh', 'mobile' => '9812345601', 'skill' => 'mason', 'wage' => 800]);

        $res = $this->postJson('/v1/auth/signup', ['role' => 'worker', 'name' => 'Ramesh Yadav', 'mobile' => '98123 45601', 'password' => 'ramesh1'])
            ->assertCreated()
            ->assertJsonPath('data.challenge', null)
            ->assertJsonPath('data.session.role', 'worker')
            ->assertJsonPath('data.worker.pendingLinks', 1)
            ->assertJsonPath('data.worker.activeLinks', 0);

        $this->assertNull($res->json('data.session.account.email'));
        $this->assertSame('pending', $row->fresh()->link_status);
        $this->assertDatabaseHas('link_requests', ['worker_id' => $row->id, 'account_name' => 'Ramesh Yadav', 'status' => 'pending']);
        $this->assertGreaterThan(0, LinkRequest::first()->rev);
        unset($session);
    }

    public function test_otp_resend_and_lock(): void
    {
        $challengeId = $this->contractorSignup()->json('data.challenge.challengeId');
        $first = $this->lastCode();

        $this->postJson('/v1/auth/otp/resend', ['challengeId' => $challengeId])
            ->assertStatus(429)->assertJsonPath('error.code', 'RESEND_TOO_SOON')->assertJsonStructure(['error' => ['retryAfter']]);

        $this->travel(31)->seconds();

        $this->postJson('/v1/auth/otp/resend', ['challengeId' => $challengeId])->assertOk()->assertJsonPath('data.challengeId', $challengeId);
        Mail::assertSentCount(2);

        foreach (range(1, 4) as $try) {
            $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challengeId, 'otp' => 'nope'.$try])->assertJsonPath('error.code', 'OTP_INVALID');
        }

        $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challengeId, 'otp' => 'nope5'])->assertStatus(429)->assertJsonPath('error.code', 'OTP_LOCKED');
        $this->postJson('/v1/auth/signup/verify', ['challengeId' => $challengeId, 'otp' => $first])->assertJsonPath('error.code', 'OTP_LOCKED');

        $this->postJson('/v1/auth/signup/verify', ['challengeId' => 'unknown', 'otp' => '123456'])->assertNotFound()->assertJsonPath('error.code', 'CHALLENGE_NOT_FOUND');
    }

    public function test_dev_otp_is_returned_only_in_dev_mode(): void
    {
        config(['hajri.dev_otp' => true]);

        $code = $this->contractorSignup()->json('data.challenge.devOtp');
        $this->assertSame($this->lastCode(), $code);
    }

    // ---- Login (§2.4) ----

    public function test_login_errors(): void
    {
        $this->signedUpContractor();
        $contractor = Contractor::first();
        $admin = Admin::create(['name' => 'Asha', 'email' => 'asha@hajribook.test', 'password' => 'secret-pass', 'role' => 'admin']);

        $this->login('contractor', '9876543210', 'wrong')->assertStatus(401)->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
        $this->login('worker', '9876543210', 'Hajri2026')->assertStatus(403)->assertJsonPath('error.code', 'ROLE_NOT_ENABLED');

        app(ContractorActions::class)->run('reject', $contractor->id, $admin, 'Wrong business documents');
        $this->login('contractor', '9876543210', 'Hajri2026')
            ->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_REJECTED')->assertJsonPath('error.reason', 'Wrong business documents');

        // The right password above cleared the counter, so 5 more wrong tries lock it
        foreach (range(1, 5) as $try) {
            $this->login('contractor', '9876543210', 'wrong');
        }

        $this->login('contractor', '9876543210', 'Hajri2026')->assertStatus(429)->assertJsonPath('error.code', 'TOO_MANY_ATTEMPTS');
    }

    // ---- Tokens (§1.2, §2.5–2.7, §8) ----

    public function test_refresh_rotates_and_a_reused_token_revokes_the_session(): void
    {
        $session = $this->signedUpContractor();

        $second = $this->postJson('/v1/auth/refresh', ['refreshToken' => $session['refreshToken']])->assertOk()->json('data');
        $this->assertNotSame($session['refreshToken'], $second['refreshToken']);
        $this->withToken($second['accessToken'])->getJson('/v1/auth/me')->assertOk();

        // The old token comes back (stolen copy): refused, and the whole session is logged out
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $session['refreshToken']])->assertStatus(401)->assertJsonPath('error.code', 'REFRESH_INVALID');
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $second['refreshToken']])->assertJsonPath('error.code', 'REFRESH_INVALID');
        $this->withToken($second['accessToken'])->getJson('/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'TOKEN_EXPIRED');
    }

    public function test_bad_or_expired_access_tokens(): void
    {
        $session = $this->signedUpContractor();

        $this->getJson('/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'TOKEN_EXPIRED');
        $this->withToken($session['accessToken'].'x')->getJson('/v1/auth/me')->assertStatus(401);

        $this->travel(16)->minutes();
        $this->withToken($session['accessToken'])->getJson('/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'TOKEN_EXPIRED');
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $session['refreshToken']])->assertOk();
    }

    public function test_suspend_logs_the_phone_out_on_its_next_call(): void
    {
        config(['hajri.auto_approve_contractors' => true]);
        $session = $this->signedUpContractor();
        $admin = Admin::create(['name' => 'Asha', 'email' => 'asha@hajribook.test', 'password' => 'secret-pass', 'role' => 'admin']);

        $this->withToken($session['accessToken'])->getJson('/v1/auth/me')->assertOk();

        app(ContractorActions::class)->run('suspend', Contractor::first()->id, $admin, 'Unpaid wages reported');

        $this->withToken($session['accessToken'])->getJson('/v1/auth/me')->assertStatus(401);
        $this->login('contractor', '9876543210', 'Hajri2026')->assertStatus(403)->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');
    }

    public function test_logout_ends_this_session_only(): void
    {
        $a = $this->signedUpContractor();
        $b = $this->login('contractor', '9876543210', 'Hajri2026')->json('data');

        $this->withToken($a['accessToken'])->postJson('/v1/auth/logout', ['refreshToken' => $a['refreshToken']])->assertOk()->assertExactJson(['success' => true, 'data' => []]);

        $this->withToken($a['accessToken'])->getJson('/v1/auth/me')->assertStatus(401);
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $a['refreshToken']])->assertStatus(401);
        $this->withToken($b['accessToken'])->getJson('/v1/auth/me')->assertOk();
    }

    // ---- Passwords (§2.8, §2.9) ----

    public function test_forgot_password_flow(): void
    {
        $session = $this->signedUpContractor();
        $this->worker('9812345601');   // no email

        $this->postJson('/v1/auth/password/forgot', ['role' => 'contractor', 'channel' => 'mobile', 'identifier' => '9999999999'])
            ->assertOk()->assertJsonPath('data.challenge', null)->assertJsonPath('data.noEmail', false);
        $this->postJson('/v1/auth/password/forgot', ['role' => 'worker', 'channel' => 'mobile', 'identifier' => '9812345601'])
            ->assertOk()->assertJsonPath('data.challenge', null)->assertJsonPath('data.noEmail', true);

        $challengeId = $this->postJson('/v1/auth/password/forgot', ['role' => 'contractor', 'channel' => 'email', 'identifier' => 'RAMJI.prajapat@gmail.com'])
            ->assertOk()->json('data.challenge.challengeId');

        $resetToken = $this->postJson('/v1/auth/password/forgot/verify', ['challengeId' => $challengeId, 'otp' => $this->lastCode()])
            ->assertOk()->json('data.resetToken');

        $this->postJson('/v1/auth/password/reset', ['resetToken' => $resetToken, 'newPassword' => '12'])
            ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED')->assertJsonStructure(['error' => ['fields' => ['newPassword']]]);
        $this->postJson('/v1/auth/password/reset', ['resetToken' => $resetToken, 'newPassword' => 'NewPass1'])->assertOk();
        $this->postJson('/v1/auth/password/reset', ['resetToken' => $resetToken, 'newPassword' => 'NewPass2'])->assertJsonPath('error.code', 'RESET_TOKEN_INVALID');

        // All old sessions are gone; the new password works
        $this->withToken($session['accessToken'])->getJson('/v1/auth/me')->assertStatus(401);
        $this->login('contractor', '9876543210', 'NewPass1')->assertOk();
    }

    public function test_change_password(): void
    {
        $here = $this->signedUpContractor();
        $other = $this->login('contractor', '9876543210', 'Hajri2026')->json('data');

        $this->withToken($here['accessToken'])->postJson('/v1/auth/password/change', ['currentPassword' => 'wrong', 'newPassword' => 'NewPass1'])
            ->assertStatus(400)->assertJsonPath('error.code', 'CURRENT_PASSWORD_WRONG');

        $fresh = $this->withToken($here['accessToken'])->postJson('/v1/auth/password/change', ['currentPassword' => 'Hajri2026', 'newPassword' => 'NewPass1'])
            ->assertOk()->json('data.session');

        $this->withToken($fresh['accessToken'])->getJson('/v1/auth/me')->assertOk();
        $this->withToken($other['accessToken'])->getJson('/v1/auth/me')->assertStatus(401);               // other phone logged out
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $here['refreshToken']])->assertStatus(401);  // old token of this phone
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $fresh['refreshToken']])->assertOk();        // ...didn't revoke the new one
        $this->assertSame(1, AccountSession::live()->count());
    }

    public function test_change_password_otp_needs_an_email(): void
    {
        $this->worker('9812345601');
        $token = $this->login('worker', '9812345601', 'ramesh1')->json('data.accessToken');

        $this->withToken($token)->postJson('/v1/auth/password/change/otp')->assertStatus(422)->assertJsonPath('error.code', 'NO_EMAIL');
    }

    // ---- Envelope and dev helpers ----

    public function test_unknown_routes_use_the_envelope(): void
    {
        $this->getJson('/v1/nothing-here')->assertNotFound()->assertJsonPath('success', false)->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_dev_otp_endpoint_needs_the_key(): void
    {
        config(['hajri.dev_otp' => true]);
        $this->contractorSignup();

        if (! config('hajri.dev_key')) {
            $this->markTestSkipped('HAJRI_DEV_KEY is not set, so /v1/dev/* is not registered.');
        }

        $this->getJson('/v1/dev/otp/latest?email=ramji.prajapat@gmail.com')->assertForbidden();
        $this->withHeader('X-Dev-Key', config('hajri.dev_key'))->getJson('/v1/dev/otp/latest?email=ramji.prajapat@gmail.com')
            ->assertOk()->assertJsonPath('data.otp', $this->lastCode());
    }
}
