<?php

namespace App\Services;

use App\Models\Account;
use App\Models\LinkRequest;
use App\Models\Worker;
use App\Support\Rev;
use Illuminate\Support\Facades\DB;

/**
 * When a worker account is created, find contractors who already have that mobile in their worker list
 * and ask each of them to approve the link (API.md §2.1, §2.2; flow §10.2). The contractor sees the
 * request on their next /sync/pull (linkRequests table) and the row's linkStatus turns "pending".
 */
class WorkerMatching
{
    /** @return array{pendingLinks: int, activeLinks: int} */
    public function forNewWorker(Account $account): array
    {
        return DB::transaction(function () use ($account) {
            $rows = Worker::where('mobile', $account->mobile)
                ->where('deleted', false)
                ->whereNull('account_id')
                ->where('link_status', 'unclaimed')
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $row->update(['link_status' => 'pending', 'rev' => Rev::next()]);

                LinkRequest::create([
                    'contractor_id' => $row->contractor_id,
                    'worker_id' => $row->id,
                    'account_id' => $account->id,
                    'account_name' => $account->name,
                    'mobile' => $account->mobile,
                    'status' => 'pending',
                    'updated_at_ms' => now()->getTimestampMs(),
                    'rev' => Rev::next(),
                ]);
            }

            return [
                'pendingLinks' => $rows->count(),
                'activeLinks' => Worker::where('account_id', $account->id)->where('link_status', 'active')->where('deleted', false)->count(),
            ];
        });
    }
}
