<?php

namespace App\Livewire\Concerns;

use App\Exceptions\AdminActionException;
use App\Models\Contractor;
use App\Services\ContractorActions;

/**
 * The confirm / reason dialog for approve, reject, suspend and reactivate (ADMIN_PANEL.md §6.3, §7).
 * Pair it with @include('partials.contractor-action-modal') in the component's view.
 */
trait RunsContractorActions
{
    public ?string $actionName = null;
    public ?string $actionContractorId = null;
    public string $actionTargetName = '';
    public string $actionReason = '';

    /** Red banner above the page (§7 errors). */
    public ?string $banner = null;

    public function openAction(string $contractorId, string $action): void
    {
        $this->resetErrorBag();
        $this->banner = null;

        $contractor = Contractor::with('account')->find($contractorId);

        if (! $contractor || ! $contractor->allows($action)) {
            $this->staleData();

            return;
        }

        $this->actionName = $action;
        $this->actionContractorId = $contractor->id;
        $this->actionTargetName = $contractor->account->name;
        $this->actionReason = '';
    }

    public function cancelAction(): void
    {
        $this->reset(['actionName', 'actionContractorId', 'actionTargetName', 'actionReason']);
        $this->resetErrorBag();
    }

    public function confirmAction(ContractorActions $actions): void
    {
        if (! $this->actionName || ! $this->actionContractorId) {
            return;
        }

        try {
            $contractor = $actions->run($this->actionName, $this->actionContractorId, auth('admin')->user(), $this->actionReason ?: null);
        } catch (AdminActionException $e) {
            if ($e->errorCode === 'VALIDATION_FAILED') {
                $this->addError('actionReason', $e->getMessage());
            } elseif (in_array($e->errorCode, ['INVALID_STATE', 'NOT_FOUND'], true)) {
                $this->staleData();
            } else {
                $this->cancelAction();
                $this->banner = $e->getMessage();
            }

            return;
        }

        $done = ['approve' => 'Approved', 'reject' => 'Rejected', 'suspend' => 'Suspended', 'reactivate' => 'Reactivated'][$this->actionName];

        $this->dispatch('toast', message: "{$done} {$contractor->account->name}");
        $this->cancelAction();
        $this->contractorsChanged();
    }

    /** Someone else changed the contractor first (§7, §12): say so and show fresh data. */
    protected function staleData(): void
    {
        $this->cancelAction();
        $this->banner = 'This was already changed by someone else. Refreshing.';
        $this->contractorsChanged();
    }

    /** Forget cached data after a change. Components override this to refresh their computed properties. */
    protected function contractorsChanged(): void
    {
        //
    }
}
