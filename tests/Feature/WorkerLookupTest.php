<?php

namespace Tests\Feature;

use App\Exceptions\AdminActionException;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Attendance;
use App\Models\Contractor;
use App\Models\Worker;
use App\Services\WorkerRelease;
use App\Support\Rev;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkerLookupTest extends TestCase
{
    use RefreshDatabase;

    protected Admin $support;
    protected Worker $activeRow;
    protected Worker $oldRow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->support = Admin::create(['name' => 'Priya', 'email' => 'priya@hajribook.test', 'password' => 'secret-pass', 'role' => Admin::ROLE_SUPPORT]);

        $ramji = $this->contractor('Ramji Prajapat', '9876543210');
        $mohan = $this->contractor('Mohan Builders', '9876500001');

        $ramesh = Account::create(['name' => 'Ramesh Yadav', 'mobile' => '9812345601', 'password' => 'ramesh1', 'is_worker' => true]);

        // Active with Ramji now; worked for Mohan before and left himself
        $this->activeRow = Worker::create(['contractor_id' => $ramji->id, 'name' => 'Ramesh Yadav', 'mobile' => '9812345601', 'skill' => 'mason', 'wage' => 800, 'join' => '2025-04-01', 'active' => true, 'link_status' => 'active', 'account_id' => $ramesh->id, 'rev' => Rev::next()]);
        $this->oldRow = Worker::create(['contractor_id' => $mohan->id, 'name' => 'Ramesh', 'mobile' => '9812345601', 'skill' => 'mason', 'wage' => 700, 'join' => '2025-01-06', 'active' => false, 'link_status' => 'active', 'account_id' => $ramesh->id, 'left_at' => '2025-03-30', 'left_by' => 'worker']);

        Attendance::create(['contractor_id' => $ramji->id, 'worker_id' => $this->activeRow->id, 'date' => '2026-10-24', 'status' => 'P', 'wage' => 800]);
    }

    protected function contractor(string $name, string $mobile): Contractor
    {
        $account = Account::create(['name' => $name, 'mobile' => $mobile, 'email' => "{$mobile}@gmail.com", 'password' => 'Hajri2026']);

        return Contractor::create(['account_id' => $account->id, 'status' => Contractor::ACTIVE, 'trade' => 'Builder', 'first_site_name' => 'Site']);
    }

    public function test_lookup_shows_the_account_and_every_contractor_row(): void
    {
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.workers.index')
            ->set('input', '+91 98123 45601')
            ->call('search')
            ->assertSet('mobile', '9812345601')
            ->assertSee('Ramesh Yadav')                     // the app account
            ->assertSee('Linked to 2 contractor rows')
            ->assertSeeInOrder(['Ramji Prajapat', 'Active here', 'Mohan Builders', 'Inactive'])
            ->assertSee('24 Oct 2026')                      // last attendance
            ->assertSee('Release worker');
    }

    public function test_bad_numbers_and_unknown_numbers(): void
    {
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.workers.index')
            ->set('input', '12345')
            ->call('search')
            ->assertHasErrors('input')
            ->set('input', '9999999999')
            ->call('search')
            ->assertSee('No one has signed up in the app with this number.')
            ->assertSee('Any contractor can add it.');
    }

    public function test_support_can_release_the_active_row(): void
    {
        $this->actingAs($this->support, 'admin');

        Livewire::test('pages::admin.workers.index', ['mobile' => '9812345601'])
            ->call('openRelease')
            ->assertSet('releasing', true)
            ->assertSee('becomes inactive with')
            ->set('releaseReason', 'no')
            ->call('release')
            ->assertHasErrors('releaseReason')
            ->set('releaseReason', 'Worker moved to another contractor; Ramji unreachable')
            ->call('release')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Released Ramesh Yadav from Ramji Prajapat')
            ->assertDontSee('Release worker')
            ->assertSee('any contractor can add it');

        $row = $this->activeRow->fresh();
        $this->assertFalse($row->active);
        $this->assertSame('admin', $row->left_by);
        $this->assertTrue($row->left_at->isToday());
        $this->assertGreaterThan($this->activeRow->rev, $row->rev);  // reaches Ramji's phone on next sync
        $this->assertSame('active', $row->link_status);               // history and link stay

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'worker.release',
            'target_id' => $this->activeRow->id,
            'target_label' => 'Ramesh Yadav (9812345601) at Ramji Prajapat',
            'admin_id' => $this->support->id,
        ]);
    }

    public function test_releasing_twice_says_already_changed(): void
    {
        $this->actingAs($this->support, 'admin');

        $page = Livewire::test('pages::admin.workers.index', ['mobile' => '9812345601'])->call('openRelease');

        app(WorkerRelease::class)->release('9812345601', $this->support, 'Released by another admin first');

        $page->set('releaseReason', 'Worker moved to another contractor')
            ->call('release')
            ->assertSet('banner', 'This was already changed by someone else. Refreshing.')
            ->assertSet('releasing', false);

        try {
            app(WorkerRelease::class)->release('9812345601', $this->support, 'Third try at this');
            $this->fail('Released a number that is not active');
        } catch (AdminActionException $e) {
            $this->assertSame('NOT_ACTIVE', $e->errorCode);
        }
    }

    public function test_contractor_detail_links_mobiles_to_the_lookup(): void
    {
        $this->actingAs($this->support, 'admin')
            ->get(route('admin.contractors.show', $this->activeRow->contractor_id))
            ->assertSee(route('admin.workers.index', ['mobile' => '9812345601']), false);
    }
}
