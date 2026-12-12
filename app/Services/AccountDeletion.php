<?php

namespace App\Services;

use App\Models\Account;
use App\Models\LinkRequest;
use App\Models\Transaction;
use App\Models\Worker;
use App\Support\Rev;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an app account immediately (API.md §3.5). Shared by the admin panel and the app's own POST /me/delete.
 *
 * - Worker side: contractors keep their worker rows and records; rows linked to this account become "unclaimed".
 * - Contractor side: the whole book (sites, workers, attendance, advances, payments, link requests) goes with it,
 *   which frees those workers' mobiles for other contractors.
 */
class AccountDeletion
{
    /** What deleting this account removes, for the confirm dialog (ADMIN_PANEL.md §6.7). */
    public function preview(Account $account): array
    {
        $contractor = $account->contractor;
        $money = $contractor
            ? $contractor->transactions()->selectRaw('kind, sum(amount) as total')->groupBy('kind')->pluck('total', 'kind')
            : collect();

        return [
            'isContractor' => (bool) $contractor,
            'sites' => $contractor ? $contractor->sites()->count() : 0,
            'workers' => $contractor ? $contractor->workers()->count() : 0,
            'attendance' => $contractor ? $contractor->attendance()->count() : 0,
            'advancesTotal' => (int) ($money[Transaction::ADVANCE] ?? 0),
            'paymentsTotal' => (int) ($money[Transaction::PAYMENT] ?? 0),
            // Worker side: rows in other contractors' books that become unclaimed
            'linkedRows' => Worker::where('account_id', $account->id)->where('deleted', false)
                ->when($contractor, fn ($q) => $q->where('contractor_id', '!=', $contractor->id))->count(),
        ];
    }

    public function delete(Account $account): void
    {
        DB::transaction(function () use ($account) {
            $ownContractorId = $account->contractor?->id;

            // Contractors keep their records; each linked row gets a new rev so their phones pick up the change
            Worker::where('account_id', $account->id)
                ->when($ownContractorId, fn ($q) => $q->where('contractor_id', '!=', $ownContractorId))
                ->get()
                ->each(fn (Worker $w) => $w->update([
                    'link_status' => 'unclaimed',
                    'account_id' => null,
                    'rev' => Rev::next(),
                ]));

            LinkRequest::where('account_id', $account->id)
                ->when($ownContractorId, fn ($q) => $q->where('contractor_id', '!=', $ownContractorId))
                ->get()
                ->each(fn (LinkRequest $r) => $r->update([
                    'status' => $r->status === 'pending' ? 'rejected' : $r->status,
                    'account_id' => null,
                    'rev' => Rev::next(),
                ]));

            // Cascades: contractor → sites, workers, attendance, transactions, link requests; sessions
            $account->delete();
        });
    }
}
