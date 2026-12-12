<?php

namespace App\Services;

use App\Exceptions\AdminActionException;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Worker;
use App\Support\Rev;
use Illuminate\Support\Facades\DB;

/**
 * Frees a worker's mobile from the contractor they're active with (ADMIN_PANEL.md §6.4, §9.5).
 * Support and admin can do it. The reason goes to the audit log only; nobody is emailed.
 */
class WorkerRelease
{
    public function release(string $mobile, Admin $admin, ?string $reason): Worker
    {
        $mobile = preg_replace('/\D/', '', $mobile);
        $reason = trim((string) $reason);

        if (! preg_match('/^[6-9]\d{9}$/', $mobile)) {
            throw AdminActionException::validation('Enter a 10-digit mobile number.');
        }

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
            throw AdminActionException::validation('The reason must be 5 to 300 characters.');
        }

        return DB::transaction(function () use ($mobile, $admin, $reason) {
            // At most one row per mobile is active (§4.3). Locked so two admins can't release it twice.
            $worker = Worker::with('contractor.account')
                ->where('mobile', $mobile)
                ->where('active', true)
                ->where('deleted', false)
                ->lockForUpdate()
                ->first();

            if (! $worker) {
                throw new AdminActionException('NOT_ACTIVE', 'This number is not active with any contractor.', 409);
            }

            // History stays. The new rev sends the change to the contractor's phone on its next sync.
            // leftBy=admin (not worker) means the contractor may turn the worker back on later.
            $worker->update([
                'active' => false,
                'left_at' => today(),
                'left_by' => 'admin',
                'updated_at_ms' => now()->getTimestampMs(),
                'rev' => Rev::next(),
            ]);

            $contractor = $worker->contractor->account;

            AuditLog::record($admin, 'worker.release', $worker, "{$worker->name} ({$worker->mobile}) at {$contractor->name}", $reason, [
                'contractorId' => $worker->contractor_id,
                'contractorName' => $contractor->name,
            ]);

            return $worker;
        });
    }
}
