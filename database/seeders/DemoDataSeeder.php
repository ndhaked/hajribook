<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Attendance;
use App\Models\Contractor;
use App\Models\LinkRequest;
use App\Models\Site;
use App\Models\Transaction;
use App\Models\Worker;
use App\Support\Rev;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Sample contractors, workers and records for local testing. Never run this on a real server. */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // [name, mobile, email, city, trade, first site, status, signed up, reason]
        $contractors = [
            ['Ramji Prajapat', '9876543210', 'ramji.prajapat@gmail.com', 'Jaipur', 'Civil contractor', 'Shanti Nagar, Block B', Contractor::ACTIVE, now()->subMonths(7), null],
            ['Mohan Lal Sharma', '9876500001', 'mohan.builders@gmail.com', 'Ajmer', 'Builder', 'Green Valley Tower', Contractor::ACTIVE, now()->subMonths(11), null],
            ['Deepak Meena', '9866677788', 'deepak.meena@yahoo.com', 'Kota', 'Tile contractor', 'Station Road Mall', Contractor::PENDING, now()->subDays(6), null],
            ['श्याम सुंदर वर्मा', '9811122233', 'shyam.verma@gmail.com', 'Jodhpur', 'राजमिस्त्री ठेकेदार', 'पावटा सर्किल', Contractor::PENDING, now()->subDays(3)->subHours(4), null],
            ['Suresh Patel', '9822233344', 'shree.constructions@gmail.com', 'Udaipur', 'Builder', 'Lake View Apartments', Contractor::PENDING, now()->subDay(), null],
            ['Imran Khan', '9833344455', 'imran.khan.works@gmail.com', 'Bikaner', 'Painting contractor', 'Rani Bazar', Contractor::PENDING, now()->subHours(5), null],
            ['Vijay Singh', '9844455566', 'vijay.singh@gmail.com', 'Alwar', 'Civil contractor', 'Bus Stand Road', Contractor::REJECTED, now()->subDays(12), "Mobile number doesn't match the business documents"],
            ['Rakesh Gupta', '9855566677', 'rakesh.gupta@gmail.com', 'Sikar', 'Plumbing contractor', 'Fatehpur Road', Contractor::SUSPENDED, now()->subMonths(4), 'Several workers reported unpaid wages. Please contact support.'],
        ];

        $made = [];

        foreach ($contractors as [$name, $mobile, $email, $city, $trade, $site, $status, $signedUp, $reason]) {
            $account = $this->account($name, $mobile, $email, $city, $signedUp, worker: false);

            $contractor = new Contractor([
                'account_id' => $account->id,
                'status' => $status,
                'trade' => $trade,
                'first_site_name' => $site,
                'ot_multiplier' => 1.5,
                'reject_reason' => $status === Contractor::REJECTED ? $reason : null,
                'suspend_reason' => $status === Contractor::SUSPENDED ? $reason : null,
                'approved_at' => in_array($status, [Contractor::ACTIVE, Contractor::SUSPENDED], true) ? $signedUp->copy()->addDay() : null,
                'last_sync_at' => in_array($status, [Contractor::ACTIVE, Contractor::SUSPENDED], true) ? now()->subMinutes(rand(10, 3000)) : null,
            ]);
            $contractor->created_at = $signedUp;
            $contractor->save();

            $made[$mobile] = $contractor;

            if (in_array($status, [Contractor::ACTIVE, Contractor::SUSPENDED], true)) {
                $this->site($contractor, $site, $signedUp);
            }
        }

        $ramji = $made['9876543210'];
        $mohan = $made['9876500001'];
        $rakesh = $made['9855566677'];

        $ramjiSite2 = $this->site($ramji, 'हरि नगर फेज़ 2', now()->subMonths(2));
        $ramjiSite1 = $ramji->sites()->first();
        $mohanSite = $mohan->sites()->first();
        $rakeshSite = $rakesh->sites()->first();

        // Worker app accounts
        $ramesh = $this->account('Ramesh Yadav', '9812345601', null, 'Jaipur', now()->subMonths(6), worker: true);
        $sunita = $this->account('Sunita Devi', '9812345602', 'sunita.devi@gmail.com', 'Ajmer', now()->subDays(2), worker: true);

        // Ramji's book. Ramesh is active here and linked to his app account...
        $this->worker($ramji, $ramjiSite1, 'Ramesh Yadav', '9812345601', 'mason', 800, '2025-04-01', linkStatus: 'active', account: $ramesh);
        $this->worker($ramji, $ramjiSite1, 'रामू', '9812345603', 'helper', 500, '2025-06-15');
        $this->worker($ramji, $ramjiSite1, 'Kailash Jat', '9812345604', 'bar_bender', 700, '2025-08-01');
        $this->worker($ramji, $ramjiSite2, 'Mukesh Saini', '9812345605', 'carpenter', 750, '2026-09-01');
        $this->worker($ramji, $ramjiSite2, 'गीता बाई', '9812345606', 'labour', 450, '2026-09-10');
        $this->worker($ramji, $ramjiSite2, 'Anil Kumawat', '9812345607', 'electrician', 900, '2026-01-20', active: false);

        // ...and he worked for Mohan before, then switched off "Working here" himself
        $this->worker($mohan, $mohanSite, 'Ramesh', '9812345601', 'mason', 700, '2025-01-06', active: false, linkStatus: 'active', account: $ramesh, leftAt: '2025-03-30', leftBy: 'worker');
        $this->worker($mohan, $mohanSite, 'Babulal', '9812345608', 'painter', 650, '2025-02-10');
        $this->worker($mohan, $mohanSite, 'Sohan Lal', '9812345609', 'tile', 750, '2025-11-01');
        $sunitaRow = $this->worker($mohan, $mohanSite, 'Sunita', '9812345602', 'helper', 450, '2026-10-01', linkStatus: 'pending');

        // The suspended contractor still holds a worker (a "release worker" case)
        $this->worker($rakesh, $rakeshSite, 'Prakash Bairwa', '9812345610', 'plumber', 700, '2026-05-01');

        // Sunita asked to see Mohan's records about her
        LinkRequest::create([
            'contractor_id' => $mohan->id,
            'worker_id' => $sunitaRow->id,
            'account_id' => $sunita->id,
            'account_name' => $sunita->name,
            'mobile' => $sunita->mobile,
            'status' => 'pending',
            'updated_at_ms' => now()->getTimestampMs(),
            'rev' => Rev::next(),
        ]);

        foreach ([$ramji, $mohan, $rakesh] as $contractor) {
            $this->records($contractor);
        }
    }

    protected function account(string $name, string $mobile, ?string $email, string $city, Carbon $createdAt, bool $worker): Account
    {
        $account = new Account([
            'name' => $name,
            'mobile' => $mobile,
            'email' => $email,
            'email_verified_at' => $email ? $createdAt : null,
            'password' => 'Hajri2026',
            'city' => $city,
            'district' => $city,
            'state' => 'Rajasthan',
            'is_worker' => $worker,
            'last_login_at' => now()->subHours(rand(1, 72)),
        ]);
        $account->created_at = $createdAt;
        $account->save();

        return $account;
    }

    protected function site(Contractor $contractor, string $name, Carbon $createdAt): Site
    {
        $site = new Site([
            'contractor_id' => $contractor->id,
            'name' => $name,
            'updated_at_ms' => $createdAt->getTimestampMs(),
            'rev' => Rev::next(),
        ]);
        $site->created_at = $createdAt;
        $site->save();

        return $site;
    }

    protected function worker(Contractor $contractor, Site $site, string $name, string $mobile, string $skill, int $wage, string $join,
        bool $active = true, string $linkStatus = 'unclaimed', ?Account $account = null, ?string $leftAt = null, ?string $leftBy = null): Worker
    {
        return Worker::create([
            'contractor_id' => $contractor->id,
            'site_id' => $site->id,
            'name' => $name,
            'mobile' => $mobile,
            'skill' => $skill,
            'wage' => $wage,
            'join' => $join,
            'active' => $active,
            'link_status' => $linkStatus,
            'account_id' => $account?->id,
            'left_at' => $leftAt,
            'left_by' => $leftBy,
            'updated_at_ms' => now()->getTimestampMs(),
            'rev' => Rev::next(),
        ]);
    }

    /** About a month of attendance for active workers, plus a few advances and payments. */
    protected function records(Contractor $contractor): void
    {
        foreach ($contractor->workers()->get() as $worker) {
            $from = $worker->active ? today()->subDays(29) : Carbon::parse($worker->left_at ?? today())->subDays(20);
            $to = $worker->active && $contractor->status === Contractor::ACTIVE ? today() : ($worker->left_at ?? today()->subDays(20));

            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if ($day->lt($worker->join)) {
                    continue;
                }

                $roll = rand(1, 20);

                Attendance::create([
                    'contractor_id' => $contractor->id,
                    'worker_id' => $worker->id,
                    'site_id' => $worker->site_id,
                    'date' => $day->toDateString(),
                    'status' => $roll === 1 ? 'A' : ($roll === 2 ? 'H' : 'P'),
                    'ot' => $roll > 17 ? 2 : 0,
                    'wage' => $worker->wage,
                    'ot_multiplier' => $contractor->ot_multiplier,
                    'updated_at_ms' => $day->getTimestampMs(),
                    'rev' => Rev::next(),
                ]);
            }

            foreach ([[Transaction::ADVANCE, 12, 1000], [Transaction::ADVANCE, 4, 500], [Transaction::PAYMENT, 1, $worker->wage * 20]] as [$kind, $daysAgo, $amount]) {
                Transaction::create([
                    'contractor_id' => $contractor->id,
                    'worker_id' => $worker->id,
                    'site_id' => $worker->site_id,
                    'kind' => $kind,
                    'date' => $to->copy()->subDays($daysAgo)->toDateString(),
                    'amount' => $amount,
                    'updated_at_ms' => now()->getTimestampMs(),
                    'rev' => Rev::next(),
                ]);
            }
        }
    }
}
