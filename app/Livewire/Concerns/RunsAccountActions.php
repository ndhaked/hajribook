<?php

namespace App\Livewire\Concerns;

use App\Exceptions\AdminActionException;
use App\Models\Account;
use App\Services\AccountActions;
use App\Services\AccountDeletion;

/**
 * The Force logout and Delete account dialogs (ADMIN_PANEL.md §6.6, §6.7). Admin role only.
 * Pair it with @include('partials.account-action-modal') in the component's view.
 */
trait RunsAccountActions
{
    /** 'logout' or 'delete' */
    public ?string $accountAction = null;
    public ?string $accountActionId = null;
    public string $accountActionName = '';
    public string $accountActionMobile = '';
    public string $accountReason = '';
    public string $confirmMobile = '';

    /** What a delete removes, shown in the dialog. */
    public array $deletePreview = [];

    /** Red banner above the page (§7 errors). Same declaration as in RunsContractorActions. */
    public ?string $banner = null;

    public function openAccountAction(string $accountId, string $action): void
    {
        $this->resetErrorBag();
        $this->banner = null;

        if (! auth('admin')->user()->isAdmin()) {
            $this->banner = 'Only an admin can do this.';

            return;
        }

        $account = Account::with('contractor')->find($accountId);

        if (! $account) {
            $this->banner = 'This account no longer exists.';

            return;
        }

        $this->accountAction = $action;
        $this->accountActionId = $account->id;
        $this->accountActionName = $account->name;
        $this->accountActionMobile = $account->mobile;
        $this->accountReason = '';
        $this->confirmMobile = '';
        $this->deletePreview = $action === 'delete' ? app(AccountDeletion::class)->preview($account) : [];
    }

    public function cancelAccountAction(): void
    {
        $this->reset(['accountAction', 'accountActionId', 'accountActionName', 'accountActionMobile', 'accountReason', 'confirmMobile', 'deletePreview']);
        $this->resetErrorBag();
    }

    public function confirmAccountAction(AccountActions $actions): void
    {
        if (! $this->accountAction || ! $this->accountActionId) {
            return;
        }

        $admin = auth('admin')->user();
        $name = $this->accountActionName;

        try {
            if ($this->accountAction === 'logout') {
                $revoked = $actions->forceLogout($this->accountActionId, $admin, $this->accountReason);
                $this->dispatch('toast', message: "Logged {$name} out of {$revoked} ".str('phone')->plural($revoked));
                $this->cancelAccountAction();
                $this->accountsChanged();

                return;
            }

            $actions->delete($this->accountActionId, $admin, $this->accountReason, $this->confirmMobile);
        } catch (AdminActionException $e) {
            if ($e->errorCode === 'VALIDATION_FAILED') {
                $this->addError(str_contains($e->getMessage(), 'mobile') ? 'confirmMobile' : 'accountReason', $e->getMessage());
            } else {
                $this->cancelAccountAction();
                $this->banner = $e->getMessage();
            }

            return;
        }

        // The account is gone, so leave its page
        session()->flash('toast', "Deleted {$name}");
        $this->redirectRoute('admin.accounts.index', navigate: true);
    }

    /** Components override this to refresh their data after a force logout. */
    protected function accountsChanged(): void
    {
        //
    }
}
