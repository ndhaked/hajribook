<?php

namespace Tests\Feature;

use App\Exceptions\AdminActionException;
use App\Mail\AccountDeletedMail;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\Admin;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Contractor;
use App\Models\LinkRequest;
use App\Models\Site;
use App\Models\Transaction;
use App\Models\Worker;
use App\Services\AccountActions;
use App\Support\Rev;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $admin;
    protected Admin $support;

    protected Contractor $ramji;
    protected Account $ramesh;
    protected Worker $rameshRow;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->admin = Admin::create(['name' => 'Asha', 'email' => 'asha@hajribook.test', 'password' => 'secret-pass', 'role' => Admin::ROLE_ADMIN]);
        $this->support = Admin::create(['name' => 'Priya', 'email' => 'priya@hajribook.test', 'password' => 'secret-pass', 'role' => Admin::ROLE_SUPPORT]);

        // Ramji (contractor) has one site, two workers, attendance and money. Ramesh is one of them and has an app account.
        $ramjiAccount = Account::create(['name' => 'Ramji Prajapat', 'mobile' => '9876543210', 'email' => 'ramji@gmail.com', 'email_verified_at' => now(), 'password' => 'Hajri2026']);
        $this->ramji = Contractor::create(['account_id' => $ramjiAccount->id, 'status' => Contractor::ACTIVE, 'trade' => 'Civil contractor', 'first_site_name' => 'Shanti Nagar']);
        $site = Site::create(['contractor_id' => $this->ramji->id, 'name' => 'Shanti Nagar']);

        $this->ramesh = Account::create(['name' => 'Ramesh Yadav', 'mobile' => '9812345601', 'email' => 'ramesh@gmail.com', 'password' => 'ramesh1', 'is_worker' => true]);

        $this->rameshRow = Worker::create(['contractor_id' => $this->ramji->id, 'site_id' => $site->id, 'name' => 'Ramesh', 'mobile' => '9812345601', 'skill' => 'mason', 'wage' => 800, 'link_status' => 'active', 'account_id' => $this->ramesh->id, 'rev' => Rev::next()]);
        $other = Worker::create(['contractor_id' => $this->ramji->id, 'site_id' => $site->id, 'name' => 'Kailash', 'mobile' => '9812345604', 'skill' => 'helper', 'wage' => 500]);

        foreach ([$this->rameshRow, $other] as $w) {
            Attendance::create(['contractor_id' => $this->ramji->id, 'worker_id' => $w->id, 'site_id' => $site->id, 'date' => today()->toDateString(), 'status' => 'P', 'wage' => $w->wage]);
            Transaction::create(['contractor_id' => $this->ramji->id, 'worker_id' => $w->id, 'kind' => 'pay', 'date' => today()->toDateString(), 'amount' => 62000]);
        }

        LinkRequest::create(['contractor_id' => $this->ramji->id, 'worker_id' => $other->id, 'account_id' => $this->ramesh->id, 'account_name' => 'Ramesh Yadav', 'mobile' => '9812345601', 'status' => 'pending']);
    }

    protected function loginSession(Account $account): AccountSession
    {
        return AccountSession::create([
            'account_id' => $account->id,
            'role' => 'worker',
            'expires_at' => now()->addDays(30),
        ]);
    }

    public function test_search_by_name_mobile_and_role(): void
    {
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.accounts.index')
            ->assertSee('Ramji Prajapat')->assertSee('Ramesh Yadav')
            ->set('q', '98123 45601')
            ->assertSee('Ramesh Yadav')->assertDontSee('Ramji Prajapat')
            ->set('q', '')
            ->set('role', 'contractor')
            ->assertSee('Ramji Prajapat')->assertDontSee('Ramesh Yadav');
    }

    public function test_detail_shows_links_and_hides_admin_actions_from_support(): void
    {
        $this->actingAs($this->support, 'admin')
            ->get(route('admin.accounts.show', $this->ramesh))
            ->assertOk()
            ->assertSee('Ramji Prajapat')       // worker link and pending request
            ->assertSee('saved as')
            ->assertDontSee('Force logout')
            ->assertDontSee('Delete account')
            ->assertDontSee('ramesh1');         // never a password

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.accounts.show', $this->ramesh))
            ->assertSee('Force logout')
            ->assertSee('Delete account');
    }

    public function test_support_cannot_force_logout_or_delete(): void
    {
        foreach (['forceLogout' => [$this->ramesh->id, $this->support, 'Lost phone'], 'delete' => [$this->ramesh->id, $this->support, 'User asked', '9812345601']] as $method => $args) {
            try {
                app(AccountActions::class)->{$method}(...$args);
                $this->fail("Support was allowed to {$method}");
            } catch (AdminActionException $e) {
                $this->assertSame('ADMIN_FORBIDDEN', $e->errorCode);
            }
        }

        $this->assertModelExists($this->ramesh);
    }

    public function test_force_logout_revokes_every_session(): void
    {
        $this->loginSession($this->ramesh);
        $this->loginSession($this->ramesh);
        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.accounts.show', ['account' => $this->ramesh])
            ->call('openAccountAction', $this->ramesh->id, 'logout')
            ->set('accountReason', 'User lost their phone')
            ->call('confirmAccountAction')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Logged Ramesh Yadav out of 2 phones');

        $this->assertSame(0, AccountSession::where('account_id', $this->ramesh->id)->live()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.logout', 'target_id' => $this->ramesh->id, 'reason' => 'User lost their phone']);
    }

    public function test_delete_needs_the_typed_mobile(): void
    {
        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.accounts.show', ['account' => $this->ramesh])
            ->call('openAccountAction', $this->ramesh->id, 'delete')
            ->set('accountReason', 'User asked by email')
            ->set('confirmMobile', '9812345600')
            ->call('confirmAccountAction')
            ->assertHasErrors('confirmMobile');

        $this->assertModelExists($this->ramesh);
    }

    public function test_deleting_a_worker_leaves_the_contractors_rows_unclaimed(): void
    {
        $this->loginSession($this->ramesh);
        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.accounts.show', ['account' => $this->ramesh])
            ->call('openAccountAction', $this->ramesh->id, 'delete')
            ->assertSet('deletePreview.linkedRows', 1)
            ->set('accountReason', 'User asked by email')
            ->set('confirmMobile', '98123 45601')
            ->call('confirmAccountAction')
            ->assertRedirect(route('admin.accounts.index'));

        $this->assertModelMissing($this->ramesh);
        $this->assertSame(0, AccountSession::count());

        // Ramji keeps his row and records; the row is unclaimed with a new rev
        $row = $this->rameshRow->fresh();
        $this->assertSame('unclaimed', $row->link_status);
        $this->assertNull($row->account_id);
        $this->assertGreaterThan($this->rameshRow->rev, $row->rev);
        $this->assertSame(2, Attendance::count());
        $this->assertSame('rejected', LinkRequest::first()->status);

        Mail::assertSent(AccountDeletedMail::class, fn ($m) => $m->hasTo('ramesh@gmail.com'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.delete', 'target_id' => $this->ramesh->id, 'target_label' => 'Ramesh Yadav (9812345601)']);
    }

    public function test_deleting_a_contractor_removes_the_book_and_frees_the_numbers(): void
    {
        $account = $this->ramji->account;
        $this->actingAs($this->admin, 'admin');

        Livewire::test('pages::admin.contractors.show', ['contractor' => $this->ramji])
            ->call('openAccountAction', $account->id, 'delete')
            ->assertSet('deletePreview.sites', 1)
            ->assertSet('deletePreview.workers', 2)
            ->assertSet('deletePreview.attendance', 2)
            ->assertSet('deletePreview.paymentsTotal', 124000)
            ->assertSee('₹1,24,000')
            ->set('accountReason', 'Contractor asked to close the account')
            ->set('confirmMobile', '9876543210')
            ->call('confirmAccountAction')
            ->assertRedirect(route('admin.accounts.index'));

        $this->assertModelMissing($account);
        $this->assertSame(0, Contractor::count());
        $this->assertSame(0, Site::count());
        $this->assertSame(0, Worker::count());          // so 9812345601 is free for other contractors
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, Transaction::count());
        $this->assertModelExists($this->ramesh);         // the worker's own account stays

        $entry = AuditLog::where('action', 'account.delete')->first();
        $this->assertSame(124000, $entry->meta['removed']['paymentsTotal']);
    }
}
