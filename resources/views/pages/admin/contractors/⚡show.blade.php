<?php

use App\Livewire\Concerns\RunsAccountActions;
use App\Livewire\Concerns\RunsContractorActions;
use App\Models\AccountSession;
use App\Models\AuditLog;
use App\Models\Contractor;
use App\Models\Transaction;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] class extends Component
{
    use RunsAccountActions, RunsContractorActions, WithPagination;

    public Contractor $contractor;

    /** Worker table search (name or mobile) */
    public string $workerSearch = '';

    public function mount(Contractor $contractor): void
    {
        $this->contractor = $contractor->load('account');
    }

    public function updatedWorkerSearch(): void
    {
        $this->resetPage('workersPage');
    }

    /** Totals only: v1 never shows individual attendance or money entries (§6.3, §11). */
    #[Computed]
    public function counts(): array
    {
        $money = $this->contractor->transactions()->selectRaw('kind, sum(amount) as total')->groupBy('kind')->pluck('total', 'kind');

        return [
            'attendance' => $this->contractor->attendance()->count(),
            'advancesTotal' => (int) ($money[Transaction::ADVANCE] ?? 0),
            'paymentsTotal' => (int) ($money[Transaction::PAYMENT] ?? 0),
            'sessions' => AccountSession::where('account_id', $this->contractor->account_id)->live()->count(),
        ];
    }

    #[Computed]
    public function sites()
    {
        return $this->contractor->sites()->withCount('workers')->orderBy('created_at')->get();
    }

    #[Computed]
    public function workers()
    {
        $term = trim($this->workerSearch);
        $digits = preg_replace('/\D/', '', $term);

        return $this->contractor->workers()
            ->with('site')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->when($digits !== '', fn ($q) => $q->orWhere('mobile', 'like', "%{$digits}%"))))
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(20, pageName: 'workersPage');
    }

    /** This contractor's entries from the audit log. */
    #[Computed]
    public function history()
    {
        return AuditLog::whereIn('target_id', [$this->contractor->id, $this->contractor->account_id])->latest()->limit(20)->get();
    }

    protected function contractorsChanged(): void
    {
        if (! $this->contractor->refresh()) {
            $this->redirectRoute('admin.contractors.index', navigate: true);

            return;
        }

        $this->contractor->load('account');
        unset($this->counts, $this->history);
    }

    protected function accountsChanged(): void
    {
        unset($this->counts, $this->history);
    }

    public function render()
    {
        return $this->view()->title($this->contractor->account->name);
    }
}
?>

<div>
    <x-slot:header>
        <nav class="flex items-center gap-2 text-sm" aria-label="Breadcrumb">
            <a href="{{ route('admin.contractors.index') }}" wire:navigate class="font-medium text-gray-500 hover:text-gray-700">Contractors</a>
            <span class="text-gray-300">/</span>
            <h2 class="truncate text-lg font-semibold text-gray-900">{{ $contractor->account->name }}</h2>
        </nav>
    </x-slot:header>

    @include('partials.banner')

    @php
        $account = $contractor->account;
        $isAdmin = auth('admin')->user()->isAdmin();
        $workerLookup = Route::has('admin.workers.index');
    @endphp

    {{-- Header --}}
    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-xl font-semibold text-gray-900">{{ $account->name }}</h3>
                    <x-status-chip :status="$contractor->status" />
                </div>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $contractor->trade }} &middot; first site: {{ $contractor->first_site_name }} &middot;
                    <a href="{{ route('admin.accounts.show', $account) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-800">Open account</a>
                </p>
            </div>

            {{-- Only the actions §4.2 allows from this status; suspend/reactivate are admin only --}}
            <div class="flex flex-wrap gap-2">
                @if ($contractor->allows('approve'))
                    <button type="button" wire:click="openAction('{{ $contractor->id }}', 'approve')" wire:loading.attr="disabled"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-60">Approve</button>
                @endif
                @if ($contractor->allows('reject'))
                    <button type="button" wire:click="openAction('{{ $contractor->id }}', 'reject')" wire:loading.attr="disabled"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Reject</button>
                @endif
                @if ($isAdmin && $contractor->allows('suspend'))
                    <button type="button" wire:click="openAction('{{ $contractor->id }}', 'suspend')" wire:loading.attr="disabled"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Suspend</button>
                @endif
                @if ($isAdmin && $contractor->allows('reactivate'))
                    <button type="button" wire:click="openAction('{{ $contractor->id }}', 'reactivate')" wire:loading.attr="disabled"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-60">Reactivate</button>
                @endif
                @if ($isAdmin)
                    <button type="button" wire:click="openAccountAction('{{ $account->id }}', 'logout')" wire:loading.attr="disabled"
                        class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-60">Force logout</button>
                    <button type="button" wire:click="openAccountAction('{{ $account->id }}', 'delete')" wire:loading.attr="disabled"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Delete account</button>
                @endif
            </div>
        </div>

        @if ($contractor->status === 'rejected' && $contractor->reject_reason)
            <p class="mt-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700"><span class="font-medium">Reject reason:</span> {{ $contractor->reject_reason }}</p>
        @elseif ($contractor->status === 'suspended' && $contractor->suspend_reason)
            <p class="mt-4 rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700"><span class="font-medium">Suspend reason:</span> {{ $contractor->suspend_reason }}</p>
        @endif

        <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-3 border-t border-gray-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-gray-500">Mobile</dt><dd class="font-medium text-gray-900">{{ Format::mobile($account->mobile) }}</dd></div>
            <div>
                <dt class="text-gray-500">Email</dt>
                <dd class="font-medium text-gray-900 break-all">
                    {{ $account->email ?? '—' }}
                    @if ($account->email)
                        @if ($account->emailVerified())
                            <span class="text-emerald-600">✓ verified</span>
                        @else
                            <span class="text-red-600">✗ not verified</span>
                        @endif
                    @endif
                </dd>
            </div>
            <div><dt class="text-gray-500">Address</dt><dd class="font-medium text-gray-900">{{ $account->address() ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">Signed up</dt><dd class="font-medium text-gray-900">{{ Format::dateTime($contractor->created_at) }}</dd></div>
            <div><dt class="text-gray-500">Approved at</dt><dd class="font-medium text-gray-900">{{ Format::dateTime($contractor->approved_at) }}</dd></div>
            <div><dt class="text-gray-500">Last sync</dt><dd class="font-medium text-gray-900">{{ $contractor->last_sync_at ? Format::dateTime($contractor->last_sync_at) : 'Never' }}</dd></div>
            <div><dt class="text-gray-500">Last login</dt><dd class="font-medium text-gray-900">{{ Format::dateTime($account->last_login_at) }}</dd></div>
            <div><dt class="text-gray-500">Logged-in phones</dt><dd class="font-medium text-gray-900">{{ $this->counts['sessions'] }}</dd></div>
        </dl>
    </section>

    {{-- Counts --}}
    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        @foreach ([['Attendance entries', number_format($this->counts['attendance']), 'calendar'], ['Advances total', Format::money($this->counts['advancesTotal']), 'banknotes'], ['Payments total', Format::money($this->counts['paymentsTotal']), 'banknotes']] as [$label, $value, $icon])
            <div class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5" wire:key="count-{{ $loop->index }}">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><x-icon :name="$icon" class="h-6 w-6" /></span>
                <div>
                    <p class="text-sm text-gray-500">{{ $label }} <span class="text-xs text-gray-400">(all time)</span></p>
                    <p class="text-2xl font-semibold text-gray-900">{{ $value }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- Sites --}}
        <section class="rounded-xl border border-gray-200 bg-white xl:col-span-1">
            <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">Sites</h3>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr>
                        <th class="px-4 py-2 font-medium">Name</th>
                        <th class="px-4 py-2 text-right font-medium">Workers</th>
                        <th class="px-4 py-2 font-medium">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->sites as $site)
                        <tr wire:key="site-{{ $site->id }}">
                            <td class="px-4 py-2 text-gray-900">{{ $site->name }}</td>
                            <td class="px-4 py-2 text-right text-gray-600">{{ $site->workers_count }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($site->created_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-gray-400">No sites synced yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- History --}}
        <section class="rounded-xl border border-gray-200 bg-white xl:col-span-2">
            <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">History</h3>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($this->history as $entry)
                    <li wire:key="h-{{ $entry->id }}" class="px-4 py-2.5">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <span><span class="font-medium text-gray-900">{{ $entry->actionLabel() }}</span> <span class="text-gray-500">by {{ $entry->admin_name }} ({{ $entry->admin_role }})</span></span>
                            <span class="text-xs text-gray-400">{{ Format::dateTime($entry->created_at) }}</span>
                        </div>
                        @if ($entry->reason)
                            <p class="mt-0.5 text-gray-600">&ldquo;{{ $entry->reason }}&rdquo;</p>
                        @endif
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-gray-400">No admin actions yet.</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- Workers (read-only) --}}
    <section class="mt-6 rounded-xl border border-gray-200 bg-white">
        <div class="flex flex-col gap-3 border-b border-gray-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <h3 class="text-sm font-semibold text-gray-900">Workers <span class="font-normal text-gray-400">({{ $this->workers->total() }})</span></h3>
            <div class="sm:w-64">
                <label for="worker-search" class="sr-only">Search workers by name or mobile</label>
                <input wire:model.live.debounce.400ms="workerSearch" id="worker-search" type="search" placeholder="Search name or mobile"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-sm">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr>
                        <th class="px-4 py-2 font-medium">Name</th>
                        <th class="px-4 py-2 font-medium">Mobile</th>
                        <th class="px-4 py-2 font-medium">Skill</th>
                        <th class="px-4 py-2 text-right font-medium">Wage / day</th>
                        <th class="px-4 py-2 font-medium">Active</th>
                        <th class="px-4 py-2 font-medium">App link</th>
                        <th class="px-4 py-2 font-medium">Left</th>
                        <th class="px-4 py-2 font-medium">Joined</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->workers as $w)
                        <tr wire:key="w-{{ $w->id }}">
                            <td class="px-4 py-2 text-gray-900">
                                {{ $w->name }}
                                @if ($w->site) <span class="block text-xs text-gray-400">{{ $w->site->name }}</span> @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2">
                                @if ($workerLookup)
                                    <a href="{{ route('admin.workers.index', ['mobile' => $w->mobile]) }}" wire:navigate class="text-indigo-600 hover:text-indigo-800">{{ Format::mobile($w->mobile) }}</a>
                                @else
                                    <span class="text-gray-600">{{ Format::mobile($w->mobile) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-gray-600">{{ $w->skillLabel() }}</td>
                            <td class="px-4 py-2 text-right text-gray-600">{{ Format::money($w->wage) }}</td>
                            <td class="px-4 py-2">
                                @if ($w->active)
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Active</span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 text-gray-600">{{ ucfirst($w->link_status) }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">
                                @if ($w->left_at)
                                    {{ Format::date($w->left_at) }} <span class="text-xs text-gray-400">by {{ $w->left_by }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($w->join) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">{{ $workerSearch !== '' ? 'No workers match.' : 'No workers synced yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($this->workers->hasPages())
            <div class="border-t border-gray-100 px-4 py-3">{{ $this->workers->links() }}</div>
        @endif
    </section>

    @include('partials.contractor-action-modal')
    @include('partials.account-action-modal')
</div>
