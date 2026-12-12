<?php

namespace Tests\Feature;

use App\Exceptions\AdminActionException;
use App\Mail\ContractorStatusMail;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Contractor;
use App\Services\ContractorActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ContractorsTest extends TestCase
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

    protected function contractor(string $name, string $status = Contractor::PENDING, ?string $createdAt = null): Contractor
    {
        $account = Account::create([
            'name' => $name,
            'mobile' => '9'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT),
            'email' => Str::slug($name).'@gmail.com',
            'email_verified_at' => now(),
            'password' => 'Hajri2026',
        ]);

        $contractor = new Contractor([
            'account_id' => $account->id,
            'status' => $status,
            'trade' => 'Civil contractor',
            'first_site_name' => 'Shanti Nagar',
        ]);
        $contractor->created_at = $createdAt ?? now();
        $contractor->save();

        return $contractor;
    }

    public function test_pending_tab_is_oldest_first_and_searchable(): void
    {
        $this->contractor('Newer Person', createdAt: now()->subDay());
        $this->contractor('Older Person', createdAt: now()->subDays(5));
        $this->contractor('Active Person', Contractor::ACTIVE);

        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.contractors.index')
            ->assertSeeInOrder(['Older Person', 'Newer Person'])
            ->assertDontSee('Active Person')
            ->set('q', 'newer')
            ->assertSee('Newer Person')
            ->assertDontSee('Older Person')
            ->set('q', '')
            ->set('status', 'all')
            ->assertSeeInOrder(['Active Person', 'Newer Person', 'Older Person']);
    }

    public function test_dashboard_shows_the_queue(): void
    {
        $this->contractor('Ramji Prajapat');

        $this->actingAs($this->support, 'admin')
            ->get('/')
            ->assertOk()
            ->assertSee('Pending approval')
            ->assertSee('Ramji Prajapat');
    }

    public function test_support_can_approve_from_the_list(): void
    {
        $c = $this->contractor('Ramji Prajapat');
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.contractors.index')
            ->call('openAction', $c->id, 'approve')
            ->assertSet('actionName', 'approve')
            ->call('confirmAction')
            ->assertDispatched('toast', message: 'Approved Ramji Prajapat')
            ->assertSet('actionName', null);

        $c->refresh();
        $this->assertSame(Contractor::ACTIVE, $c->status);
        $this->assertNotNull($c->approved_at);
        Mail::assertSent(ContractorStatusMail::class, fn ($m) => $m->action === 'approve' && $m->hasTo($c->account->email));
        $this->assertDatabaseHas('audit_logs', ['action' => 'contractor.approve', 'target_id' => $c->id, 'admin_id' => $this->support->id]);
    }

    public function test_reject_needs_a_reason_and_can_be_approved_later(): void
    {
        $c = $this->contractor('Vijay Singh');
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.contractors.show', ['contractor' => $c])
            ->call('openAction', $c->id, 'reject')
            ->set('actionReason', 'bad')
            ->call('confirmAction')
            ->assertHasErrors('actionReason')
            ->set('actionReason', 'Wrong business documents')
            ->call('confirmAction')
            ->assertHasNoErrors();

        $c->refresh();
        $this->assertSame(Contractor::REJECTED, $c->status);
        $this->assertSame('Wrong business documents', $c->reject_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contractor.reject', 'reason' => 'Wrong business documents']);

        // Change of mind: rejected → active
        app(ContractorActions::class)->run('approve', $c->id, $this->support);
        $this->assertSame(Contractor::ACTIVE, $c->fresh()->status);
        $this->assertNull($c->fresh()->reject_reason);
    }

    public function test_second_admin_acting_on_the_same_contractor_sees_already_changed(): void
    {
        $c = $this->contractor('Ramji Prajapat');
        $this->actingAs($this->support, 'admin');

        // Both admins open the dialog...
        $second = Livewire::test('pages::admin.contractors.index')->call('openAction', $c->id, 'approve');

        // ...the first one approves...
        app(ContractorActions::class)->run('approve', $c->id, $this->admin);

        // ...and the second gets the "already changed" banner instead of a second approval
        $second->call('confirmAction')
            ->assertSet('banner', 'This was already changed by someone else. Refreshing.')
            ->assertSet('actionName', null);

        $this->assertSame(1, AuditLog::where('action', 'contractor.approve')->count());
    }

    public function test_only_allowed_status_changes_happen(): void
    {
        $actions = app(ContractorActions::class);

        $this->expectExceptionObject(AdminActionException::invalidState('Contractor is already pending.'));
        $actions->run('suspend', $this->contractor('Pending Person')->id, $this->admin, 'Some reason here');
    }

    public function test_support_cannot_suspend_or_reactivate(): void
    {
        $c = $this->contractor('Active Person', Contractor::ACTIVE);

        try {
            app(ContractorActions::class)->run('suspend', $c->id, $this->support, 'Unpaid wages reported');
            $this->fail('Support was allowed to suspend');
        } catch (AdminActionException $e) {
            $this->assertSame('ADMIN_FORBIDDEN', $e->errorCode);
        }

        $this->actingAs($this->support, 'admin')
            ->get(route('admin.contractors.show', $c))
            ->assertOk()
            ->assertDontSee('>Suspend<', false);

        $this->assertSame(Contractor::ACTIVE, $c->fresh()->status);
    }

    public function test_suspend_logs_the_contractor_out_everywhere_and_reactivate_works(): void
    {
        $c = $this->contractor('Rakesh Gupta', Contractor::ACTIVE);

        foreach (range(1, 2) as $i) {
            AccountSession::create([
                'account_id' => $c->account_id,
                'role' => 'contractor',
                'expires_at' => now()->addDays(30),
            ]);
        }

        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.contractors.show', ['contractor' => $c])
            ->assertSee('Suspend')
            ->call('openAction', $c->id, 'suspend')
            ->set('actionReason', 'Several workers reported unpaid wages')
            ->call('confirmAction')
            ->assertHasNoErrors()
            ->assertSee('Reactivate');

        $this->assertSame(Contractor::SUSPENDED, $c->fresh()->status);
        $this->assertSame(0, AccountSession::where('account_id', $c->account_id)->live()->count());
        Mail::assertSent(ContractorStatusMail::class, fn ($m) => $m->action === 'suspend');

        app(ContractorActions::class)->run('reactivate', $c->id, $this->admin);
        $this->assertSame(Contractor::ACTIVE, $c->fresh()->status);
    }

    public function test_detail_page_shows_totals_and_history(): void
    {
        $c = $this->contractor('Ramji Prajapat');
        app(ContractorActions::class)->run('approve', $c->id, $this->support);

        $this->actingAs($this->support, 'admin')
            ->get(route('admin.contractors.show', $c))
            ->assertOk()
            ->assertSee('Ramji Prajapat')
            ->assertSee('Attendance entries')
            ->assertSee('Approved contractor')
            ->assertSee('Priya');
    }
}
