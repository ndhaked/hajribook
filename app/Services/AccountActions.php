<?php

namespace App\Services;

use App\Exceptions\AdminActionException;
use App\Mail\AccountDeletedMail;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\Admin;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Force logout and delete an app account (ADMIN_PANEL.md §6.6, §6.7, §9.4). Admin role only. */
class AccountActions
{
    public function __construct(protected AccountDeletion $deletion)
    {
    }

    /** Revokes every session; the user must log in again. Returns how many were revoked. */
    public function forceLogout(string $accountId, Admin $admin, ?string $reason): int
    {
        $this->authorize($admin);
        $reason = $this->reason($reason);

        return DB::transaction(function () use ($accountId, $admin, $reason) {
            $account = $this->find($accountId);

            $revoked = AccountSession::where('account_id', $account->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);

            AuditLog::record($admin, 'account.logout', $account, $account->label(), $reason, ['revoked' => $revoked]);

            return $revoked;
        });
    }

    public function delete(string $accountId, Admin $admin, ?string $reason, ?string $confirmMobile): void
    {
        $this->authorize($admin);
        $reason = $this->reason($reason);

        $account = $this->find($accountId);

        if (preg_replace('/\D/', '', (string) $confirmMobile) !== $account->mobile) {
            throw AdminActionException::validation("The mobile number you typed doesn't match this account.");
        }

        $preview = $this->deletion->preview($account);
        $email = $account->email;
        $name = $account->name;

        DB::transaction(function () use ($account, $admin, $reason, $preview) {
            AuditLog::record($admin, 'account.delete', $account, $account->label(), $reason, [
                'roles' => $account->roles(),
                'removed' => $preview,
            ]);

            $this->deletion->delete($account);
        });

        if ($email) {
            try {
                Mail::to($email)->send(new AccountDeletedMail($name));
            } catch (Throwable $e) {
                Log::error('Account deleted email failed', ['account' => $accountId, 'error' => $e->getMessage()]);
            }
        }
    }

    protected function authorize(Admin $admin): void
    {
        if (! $admin->isAdmin()) {
            throw AdminActionException::forbidden();
        }
    }

    protected function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
            throw AdminActionException::validation('The reason must be 5 to 300 characters.');
        }

        return $reason;
    }

    protected function find(string $accountId): Account
    {
        return Account::with('contractor')->find($accountId)
            ?? throw new AdminActionException('NOT_FOUND', 'This account no longer exists.', 404);
    }
}
