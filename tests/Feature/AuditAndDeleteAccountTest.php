<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Contractor;
use App\Models\Site;
use App\Models\Worker;
use App\Services\ContractorActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AuditAndDeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;
    protected Admin $support;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = Admin::create(['name' => 'Asha', 'email' => 'asha@hajribook.test', 'password' => 'secret-pass', 'role' => Admin::ROLE_ADMIN]);
        $this->support = Admin::create(['name' => 'Priya', 'email' => 'priya@hajribook.test', 'password' => 'secret-pass', 'role' => Admin::ROLE_SUPPORT]);
    }

    protected function contractor(string $name, string $mobile, string $status = Contractor::PENDING): Contractor
    {
        $account = Account::create(['name' => $name, 'mobile' => $mobile, 'email' => "{$mobile}@gmail.com", 'password' => 'Hajri2026']);

        return Contractor::create(['account_id' => $account->id, 'status' => $status, 'trade' => 'Builder', 'first_site_name' => 'Site']);
    }

    // ---- Audit log (§6.8) ----

    public function test_audit_log_is_admin_only(): void
    {
        $this->actingAs($this->support, 'admin')->get('/audit')->assertForbidden();
        $this->actingAs($this->support, 'admin')->get('/')->assertDontSee('Audit log');

        $this->actingAs($this->admin, 'admin')->get('/audit')->assertOk();
        $this->actingAs($this->admin, 'admin')->get('/')->assertSee('Audit log');
    }

    public function test_every_action_shows_with_admin_reason_and_target_link(): void
    {
        $ramji = $this->contractor('Ramji Prajapat', '9876543210');
        $vijay = $this->contractor('Vijay Singh', '9844455566');

        app(ContractorActions::class)->run('approve', $ramji->id, $this->support);
        app(ContractorActions::class)->run('reject', $vijay->id, $this->admin, 'Wrong business documents');

        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.audit.index')
            ->assertSeeInOrder(['Rejected contractor', 'Approved contractor'])   // newest first
            ->assertSee('Wrong business documents')
            ->assertSee('Priya')
            ->assertSee(route('admin.contractors.show', $ramji), false)
            ->set('action', 'contractor.approve')
            ->assertSee('Ramji Prajapat (9876543210)')
            ->assertDontSee('Vijay Singh (9844455566)')
            ->set('action', '')
            ->set('adminId', $this->admin->id)
            ->assertSee('Vijay Singh (9844455566)')
            ->assertDontSee('Ramji Prajapat (9876543210)')
            ->call('clearFilters')
            ->set('targetId', $ramji->id)
            ->assertSee('Ramji Prajapat (9876543210)')
            ->assertDontSee('Vijay Singh (9844455566)');
    }

    public function test_admin_login_is_recorded(): void
    {
        Livewire::test('pages::admin.login')
            ->set('email', 'priya@hajribook.test')
            ->set('password', 'secret-pass')
            ->call('login');

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login', 'admin_id' => $this->support->id]);
    }

    // ---- Public delete-account page (§8) ----

    public function test_page_is_public(): void
    {
        $this->get('/delete-account')
            ->assertOk()
            ->assertSee('Delete your Hajri Book account')
            ->assertSee('अपना हाज़िरी बुक खाता हटाएँ')
            ->assertSee('Forgot your password?');
    }

    public function test_worker_deletes_their_account(): void
    {
        $ramji = $this->contractor('Ramji Prajapat', '9876543210', Contractor::ACTIVE);
        $ramesh = Account::create(['name' => 'Ramesh Yadav', 'mobile' => '9812345601', 'password' => 'ramesh1', 'is_worker' => true]);
        $row = Worker::create(['contractor_id' => $ramji->id, 'name' => 'Ramesh', 'mobile' => '9812345601', 'link_status' => 'active', 'account_id' => $ramesh->id]);

        Livewire::test('pages::delete-account')
            ->set('role', 'worker')
            ->set('mobile', '98123 45601')
            ->set('password', 'ramesh1')
            ->call('login')
            ->assertSet('step', 'confirm')
            ->assertSee('Your contractors keep their own attendance and payment records')
            ->set('confirmPassword', 'wrong')
            ->call('deleteAccount')
            ->assertSee('Wrong mobile or password')
            ->assertSet('step', 'confirm')
            ->set('confirmPassword', 'ramesh1')
            ->call('deleteAccount')
            ->assertSet('step', 'done')
            ->assertSee('Your account has been deleted.');

        $this->assertModelMissing($ramesh);
        $this->assertSame('unclaimed', $row->fresh()->link_status);   // Ramji keeps the row
    }

    public function test_pending_contractor_can_delete_with_their_book(): void
    {
        $c = $this->contractor('Deepak Meena', '9866677788');
        Site::create(['contractor_id' => $c->id, 'name' => 'Station Road']);

        Livewire::test('pages::delete-account')
            ->set('role', 'contractor')
            ->set('mobile', '9866677788')
            ->set('password', 'Hajri2026')
            ->call('login')
            ->assertSet('step', 'confirm')
            ->assertSee('all your records (sites, workers, attendance, payments)')
            ->set('confirmPassword', 'Hajri2026')
            ->call('deleteAccount')
            ->assertSet('step', 'done');

        $this->assertSame(0, Account::count());
        $this->assertSame(0, Site::count());
        $this->assertSame(0, AuditLog::count());   // the user did it, not an admin
    }

    public function test_login_errors(): void
    {
        $this->contractor('Ramji Prajapat', '9876543210', Contractor::ACTIVE);
        $this->contractor('Rakesh Gupta', '9855566677', Contractor::SUSPENDED);

        $page = Livewire::test('pages::delete-account');

        $page->set('role', 'worker')->set('mobile', '9876543210')->set('password', 'Hajri2026')->call('login')
            ->assertSee('This number has no worker account')->assertSet('step', 'login');

        $page->set('role', 'contractor')->set('mobile', '9855566677')->set('password', 'Hajri2026')->call('login')
            ->assertSee('not approved or is suspended')->assertSet('step', 'login');

        $page->set('mobile', '123')->call('login')->assertHasErrors('mobile');

        foreach (range(1, 5) as $try) {
            $page->set('mobile', '9876543210')->set('password', 'wrong')->call('login')->assertSee('Wrong mobile or password');
        }

        $page->set('password', 'Hajri2026')->call('login')->assertSee('Too many attempts')->assertSet('step', 'login');
    }

    public function test_the_browser_cannot_switch_the_account_being_deleted(): void
    {
        $this->contractor('Ramji Prajapat', '9876543210', Contractor::ACTIVE);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        Livewire::test('pages::delete-account')->set('verifiedMobile', '9876543210');
    }
}
