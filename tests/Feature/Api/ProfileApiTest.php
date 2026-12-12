<?php

namespace Tests\Feature\Api;

use App\Mail\OtpMail;
use App\Models\Account;
use App\Models\Attendance;
use App\Models\Contractor;
use App\Models\Site;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    protected Account $ramji;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['hajri.dev_otp' => false]);

        $this->ramji = Account::create(['name' => 'Ramji Prajapat', 'mobile' => '9876543210', 'email' => 'ramji@gmail.com', 'email_verified_at' => now(), 'password' => 'Hajri2026']);
        Contractor::create(['account_id' => $this->ramji->id, 'status' => Contractor::ACTIVE, 'trade' => 'Civil contractor', 'first_site_name' => 'Shanti Nagar']);

        $this->token = $this->login('contractor', '9876543210', 'Hajri2026');
    }

    protected function login(string $role, string $mobile, string $password): string
    {
        return $this->postJson('/v1/auth/login', compact('role', 'mobile', 'password'))->assertOk()->json('data.accessToken');
    }

    protected function lastCode(): string
    {
        $code = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    public function test_get_and_patch_profile(): void
    {
        $this->withToken($this->token)->getJson('/v1/me/profile')
            ->assertOk()->assertJsonPath('data.name', 'Ramji Prajapat')->assertJsonPath('data.contractor.status', 'active');

        $this->withToken($this->token)->patchJson('/v1/me/profile', [
            'name' => 'रामजी प्रजापत',
            'city' => 'Jaipur',
            'pincode' => '302001',
            'photoUrl' => 'https://cdn.example.com/abc.jpg',
            'mobile' => '9000000000',          // ignored
            'email' => 'other@gmail.com',      // ignored
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'रामजी प्रजापत')
            ->assertJsonPath('data.city', 'Jaipur')
            ->assertJsonPath('data.pincode', '302001')
            ->assertJsonPath('data.photoUrl', 'https://cdn.example.com/abc.jpg')
            ->assertJsonPath('data.mobile', '9876543210')
            ->assertJsonPath('data.email', 'ramji@gmail.com');

        $this->withToken($this->token)->patchJson('/v1/me/profile', ['pincode' => '12345'])
            ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED')->assertJsonPath('error.fields.pincode.0', 'Enter a 6-digit pincode.');

        // Clearing a field
        $this->withToken($this->token)->patchJson('/v1/me/profile', ['city' => null])->assertOk()->assertJsonPath('data.city', null);
    }

    public function test_change_email_with_an_otp_to_the_new_address(): void
    {
        Account::create(['name' => 'Someone', 'mobile' => '9876500001', 'email' => 'taken@gmail.com', 'password' => 'x123456']);

        $this->withToken($this->token)->postJson('/v1/me/email/change', ['newEmail' => 'taken@gmail.com'])
            ->assertStatus(409)->assertJsonPath('error.code', 'EMAIL_TAKEN');

        $challengeId = $this->withToken($this->token)->postJson('/v1/me/email/change', ['newEmail' => ' Ramji.New@Gmail.com '])
            ->assertOk()->assertJsonPath('data.emailMasked', 'ra•••@gmail.com')->json('data.challengeId');

        Mail::assertSent(OtpMail::class, fn ($m) => $m->hasTo('ramji.new@gmail.com') && $m->purpose === 'email_change');

        $this->withToken($this->token)->postJson('/v1/me/email/verify', ['challengeId' => $challengeId, 'otp' => '000000'])
            ->assertJsonPath('error.code', 'OTP_INVALID');

        $this->withToken($this->token)->postJson('/v1/me/email/verify', ['challengeId' => $challengeId, 'otp' => $this->lastCode()])
            ->assertOk()->assertJsonPath('data.email', 'ramji.new@gmail.com')->assertJsonPath('data.emailVerified', true);
    }

    public function test_someone_else_cannot_verify_my_email_change(): void
    {
        $challengeId = $this->withToken($this->token)->postJson('/v1/me/email/change', ['newEmail' => 'ramji.new@gmail.com'])->json('data.challengeId');

        Account::create(['name' => 'Ramesh', 'mobile' => '9812345601', 'password' => 'ramesh1', 'is_worker' => true]);
        $other = $this->login('worker', '9812345601', 'ramesh1');

        $this->withToken($other)->postJson('/v1/me/email/verify', ['challengeId' => $challengeId, 'otp' => $this->lastCode()])
            ->assertNotFound()->assertJsonPath('error.code', 'CHALLENGE_NOT_FOUND');
    }

    public function test_photo_upload(): void
    {
        Storage::fake('public');

        $url = $this->withToken($this->token)->post('/v1/uploads/photo', ['file' => UploadedFile::fake()->image('me.jpg', 200, 200), 'purpose' => 'account'], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.url');

        $this->assertStringContainsString('/storage/photos/account/', $url);
        $this->assertCount(1, Storage::disk('public')->files('photos/account'));

        $this->withToken($this->token)->post('/v1/uploads/photo', ['file' => UploadedFile::fake()->image('me.png', 200, 200)], ['Accept' => 'application/json'])
            ->assertStatus(415)->assertJsonPath('error.code', 'UNSUPPORTED_TYPE');

        // A text file renamed to .jpg is still refused
        $this->withToken($this->token)->post('/v1/uploads/photo', ['file' => UploadedFile::fake()->createWithContent('fake.jpg', 'not an image')], ['Accept' => 'application/json'])
            ->assertStatus(415);

        $this->withToken($this->token)->post('/v1/uploads/photo', ['file' => UploadedFile::fake()->create('big.jpg', 400, 'image/jpeg')], ['Accept' => 'application/json'])
            ->assertStatus(413)->assertJsonPath('error.code', 'FILE_TOO_LARGE');

        $this->withoutToken()->post('/v1/uploads/photo', ['file' => UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json'])->assertStatus(401);
    }

    public function test_contractor_deletes_their_account_and_book(): void
    {
        $contractor = $this->ramji->contractor;
        $site = Site::create(['contractor_id' => $contractor->id, 'name' => 'Shanti Nagar']);
        $worker = Worker::create(['contractor_id' => $contractor->id, 'site_id' => $site->id, 'name' => 'Ramesh', 'mobile' => '9812345601']);
        Attendance::create(['contractor_id' => $contractor->id, 'worker_id' => $worker->id, 'date' => today()->toDateString(), 'status' => 'P']);
        $otherPhone = $this->login('contractor', '9876543210', 'Hajri2026');

        $this->withToken($this->token)->postJson('/v1/me/delete', ['password' => 'wrong'])
            ->assertStatus(400)->assertJsonPath('error.code', 'CURRENT_PASSWORD_WRONG');

        $this->withToken($this->token)->postJson('/v1/me/delete', ['password' => 'Hajri2026'])
            ->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertSame(0, Account::count());
        $this->assertSame(0, Worker::count());
        $this->assertSame(0, Attendance::count());

        // Other phones get 401 on their next call
        $this->withToken($otherPhone)->getJson('/v1/me/profile')->assertStatus(401)->assertJsonPath('error.code', 'TOKEN_EXPIRED');

        // Mobile and email are free to sign up again
        $this->postJson('/v1/auth/signup', ['role' => 'contractor', 'name' => 'Ramji', 'mobile' => '9876543210', 'email' => 'ramji@gmail.com', 'password' => 'Hajri2026', 'contractor' => ['trade' => 'Builder', 'firstSiteName' => 'Site']])
            ->assertCreated();
    }

    public function test_delete_is_rate_limited(): void
    {
        foreach (range(1, 5) as $try) {
            $this->withToken($this->token)->postJson('/v1/me/delete', ['password' => 'wrong'])->assertJsonPath('error.code', 'CURRENT_PASSWORD_WRONG');
        }

        $this->withToken($this->token)->postJson('/v1/me/delete', ['password' => 'Hajri2026'])
            ->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');

        $this->assertModelExists($this->ramji);
    }
}
