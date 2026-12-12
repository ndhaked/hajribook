<?php

use App\Livewire\Concerns\RunsAccountActions;
use App\Models\Account;
use App\Models\AccountSession;
use App\Models\AuditLog;
use App\Models\LinkRequest;
use App\Models\Worker;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::admin')] class extends Component
{
    use RunsAccountActions;

    public Account $account;

    public function mount(Account $account): void
    {
        $this->account = $account->load('contractor');
    }

    #[Computed]
    public function sessions(): int
    {
        return AccountSession::where('account_id', $this->account->id)->live()->count();
    }

    /** Every contractor's worker row linked to this account, with first and last attendance dates. */
    #[Computed]
    public function workerLinks()
    {
        return Worker::where('account_id', $this->account->id)
            ->where('deleted', false)
            ->with('contractor.account')
            ->withMin('attendance as first_date', 'date')
            ->withMax('attendance as last_date', 'date')
            ->orderByDesc('active')
            ->latest()
            ->get();
    }

    /** Link requests this account made that no contractor has answered yet. */
    #[Computed]
    public function pendingRequests()
    {
        return LinkRequest::where('account_id', $this->account->id)
            ->where('status', 'pending')
            ->where('deleted', false)
            ->with('contractor.account')
            ->latest()
            ->get();
    }

    #[Computed]
    public function history()
    {
        return AuditLog::whereIn('target_id', array_filter([$this->account->id, $this->account->contractor?->id]))->latest()->limit(20)->get();
    }

    protected function accountsChanged(): void
    {
        unset($this->sessions, $this->history);
    }

    public function render()
    {
        return $this->view()->title($this->account->name);
    }
}
?>

<div>
    <x-slot:header>
        <nav class="flex items-center gap-2 text-sm" aria-label="Breadcrumb">
            <a href="{{ route('admin.accounts.index') }}" wire:navigate class="font-medium text-gray-500 hover:text-gray-700">Accounts</a>
            <span class="text-gray-300">/</span>
            <h2 class="truncate text-lg font-semibold text-gray-900">{{ $account->name }}</h2>
        </nav>
    </x-slot:header>

    @include('partials.banner')

    {{-- Never shows passwords, OTPs, tokens or access codes (§6.6) --}}
    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="flex min-w-0 items-center gap-4">
                @if ($account->photo_url)
                    <img src="{{ $account->photo_url }}" alt="" class="h-14 w-14 rounded-full object-cover">
                @else
                    <span class="flex h-14 w-14 items-center justify-center rounded-full bg-indigo-100 text-xl font-semibold text-indigo-700">{{ mb_substr($account->name, 0, 1) }}</span>
                @endif
                <div class="min-w-0">
                    <h3 class="text-xl font-semibold text-gray-900">{{ $account->name }}</h3>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        @foreach ($account->roles() as $r)
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $r === 'contractor' ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700' }}">{{ ucfirst($r) }}</span>
                        @endforeach
                        @if ($account->contractor)
                            <x-status-chip :status="$account->contractor->status" />
                            <a href="{{ route('admin.contractors.show', $account->contractor) }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Open contractor &rarr;</a>
                        @endif
                    </div>
                </div>
            </div>

            @can('admin-only')
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="openAccountAction('{{ $account->id }}', 'logout')" wire:loading.attr="disabled"
                        class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-60">Force logout</button>
                    <button type="button" wire:click="openAccountAction('{{ $account->id }}', 'delete')" wire:loading.attr="disabled"
                        class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Delete account</button>
                </div>
            @endcan
        </div>

        <dl class="mt-5 grid grid-cols-1 gap-x-6 gap-y-3 border-t border-gray-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-gray-500">Mobile</dt><dd class="font-medium text-gray-900">{{ Format::mobile($account->mobile) }}</dd></div>
            <div>
                <dt class="text-gray-500">Email</dt>
                <dd class="font-medium text-gray-900 break-all">
                    {{ $account->email ?? '—' }}
                    @if ($account->email)
                        @if ($account->emailVerified()) <span class="text-emerald-600">✓ verified</span> @else <span class="text-red-600">✗ not verified</span> @endif
                    @endif
                </dd>
            </div>
            <div><dt class="text-gray-500">Address</dt><dd class="font-medium text-gray-900">{{ $account->address() ?: '—' }}</dd></div>
            <div><dt class="text-gray-500">Created</dt><dd class="font-medium text-gray-900">{{ Format::dateTime($account->created_at) }}</dd></div>
            <div><dt class="text-gray-500">Last login</dt><dd class="font-medium text-gray-900">{{ Format::dateTime($account->last_login_at) }}</dd></div>
            <div><dt class="text-gray-500">Logged-in phones</dt><dd class="font-medium text-gray-900">{{ $this->sessions }}</dd></div>
        </dl>
    </section>

    {{-- Worker links --}}
    <section class="mt-6 rounded-xl border border-gray-200 bg-white">
        <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">Worker links <span class="font-normal text-gray-400">(contractors that have this person as a worker)</span></h3>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-sm">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr>
                        <th class="px-4 py-2 font-medium">Contractor</th>
                        <th class="px-4 py-2 font-medium">App link</th>
                        <th class="px-4 py-2 font-medium">Active</th>
                        <th class="px-4 py-2 font-medium">Left</th>
                        <th class="px-4 py-2 font-medium">First attendance</th>
                        <th class="px-4 py-2 font-medium">Last attendance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->workerLinks as $w)
                        <tr wire:key="link-{{ $w->id }}" class="{{ $w->active ? 'bg-emerald-50/40' : '' }}">
                            <td class="px-4 py-2">
                                <a href="{{ route('admin.contractors.show', $w->contractor) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-800">{{ $w->contractor->account->name }}</a>
                                <span class="block text-xs text-gray-400">saved as &ldquo;{{ $w->name }}&rdquo;</span>
                            </td>
                            <td class="px-4 py-2 text-gray-600">{{ ucfirst($w->link_status) }}</td>
                            <td class="px-4 py-2">
                                @if ($w->active)
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Active</span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">
                                @if ($w->left_at) {{ Format::date($w->left_at) }} <span class="text-xs text-gray-400">by {{ $w->left_by }}</span> @else — @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($w->first_date) }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($w->last_date) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Not linked to any contractor&rsquo;s worker list.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-gray-200 bg-white">
            <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">Pending link requests</h3>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($this->pendingRequests as $r)
                    <li wire:key="req-{{ $r->id }}" class="flex items-center justify-between gap-3 px-4 py-2.5">
                        <a href="{{ route('admin.contractors.show', $r->contractor) }}" wire:navigate class="font-medium text-gray-900 hover:text-indigo-700">{{ $r->contractor->account->name }}</a>
                        <span class="text-xs text-gray-500">asked {{ Format::ago($r->created_at) }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-gray-400">No pending requests.</li>
                @endforelse
            </ul>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white">
            <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">History</h3>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($this->history as $entry)
                    <li wire:key="h-{{ $entry->id }}" class="px-4 py-2.5">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <span><span class="font-medium text-gray-900">{{ $entry->actionLabel() }}</span> <span class="text-gray-500">by {{ $entry->admin_name }} ({{ $entry->admin_role }})</span></span>
                            <span class="text-xs text-gray-400">{{ Format::dateTime($entry->created_at) }}</span>
                        </div>
                        @if ($entry->reason) <p class="mt-0.5 text-gray-600">&ldquo;{{ $entry->reason }}&rdquo;</p> @endif
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-gray-400">No admin actions yet.</li>
                @endforelse
            </ul>
        </section>
    </div>

    @include('partials.account-action-modal')
</div>
