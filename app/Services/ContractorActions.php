<?php

namespace App\Services;

use App\Exceptions\AdminActionException;
use App\Mail\ContractorStatusMail;
use App\Models\AccountSession;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Contractor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Approve, reject, suspend and reactivate a contractor (ADMIN_PANEL.md §4.2, §9.3).
 * Used by the panel now and by the /admin/* API later, so the rules live in one place.
 */
class ContractorActions
{
    public const ACTIONS = ['approve', 'reject', 'suspend', 'reactivate'];

    /** Actions only the admin role may run; support gets ADMIN_FORBIDDEN. */
    public const ADMIN_ONLY = ['suspend', 'reactivate'];

    public const NEEDS_REASON = ['reject', 'suspend'];

    public function run(string $action, string $contractorId, Admin $admin, ?string $reason = null): Contractor
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw AdminActionException::validation('Unknown action.');
        }

        if (in_array($action, self::ADMIN_ONLY, true) && ! $admin->isAdmin()) {
            throw AdminActionException::forbidden();
        }

        $reason = $reason !== null ? trim($reason) : null;

        if (in_array($action, self::NEEDS_REASON, true) && (mb_strlen((string) $reason) < 5 || mb_strlen((string) $reason) > 300)) {
            throw AdminActionException::validation('The reason must be 5 to 300 characters.');
        }

        $contractor = DB::transaction(function () use ($action, $contractorId, $admin, $reason) {
            // Lock the row so two admins acting at once can't both succeed (§12)
            $contractor = Contractor::with('account')->lockForUpdate()->find($contractorId);

            if (! $contractor) {
                throw new AdminActionException('NOT_FOUND', 'This contractor no longer exists.', 404);
            }

            if (! $contractor->allows($action)) {
                throw AdminActionException::invalidState('Contractor is already '.strtolower(Contractor::statusLabel($contractor->status)).'.');
            }

            match ($action) {
                'approve' => $contractor->fill([
                    'status' => Contractor::ACTIVE,
                    'approved_at' => now(),
                    'reject_reason' => null,
                ]),
                'reject' => $contractor->fill([
                    'status' => Contractor::REJECTED,
                    'reject_reason' => $reason,
                ]),
                'suspend' => $contractor->fill([
                    'status' => Contractor::SUSPENDED,
                    'suspend_reason' => $reason,
                ]),
                'reactivate' => $contractor->fill([
                    'status' => Contractor::ACTIVE,
                    'suspend_reason' => null,
                ]),
            };

            $contractor->save();

            // Suspended: logged out on every phone
            $revoked = $action === 'suspend'
                ? AccountSession::where('account_id', $contractor->account_id)->whereNull('revoked_at')->update(['revoked_at' => now()])
                : 0;

            AuditLog::record($admin, "contractor.{$action}", $contractor, $contractor->account->label(), $reason, $revoked ? ['sessionsRevoked' => $revoked] : []);

            return $contractor;
        });

        $this->sendEmail($contractor, $action, $reason);

        return $contractor;
    }

    /** The status change is already saved; a mail problem is logged, not shown as a failed action. */
    protected function sendEmail(Contractor $contractor, string $action, ?string $reason): void
    {
        if (! $contractor->account->email) {
            return;
        }

        try {
            Mail::to($contractor->account->email)->send(new ContractorStatusMail($contractor->account->name, $action, $reason));
        } catch (Throwable $e) {
            Log::error("Contractor {$action} email failed", ['contractor' => $contractor->id, 'error' => $e->getMessage()]);
        }
    }
}
