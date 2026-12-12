<?php

use App\Livewire\Concerns\RunsContractorActions;
use App\Models\Account;
use App\Models\Attendance;
use App\Models\Contractor;
use App\Models\Worker;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Dashboard')] class extends Component
{
    use RunsContractorActions;

    /** GET /admin/stats (ADMIN_PANEL.md §9.2) */
    #[Computed]
    public function stats(): array
    {
        return [
            'pendingContractors' => Contractor::status(Contractor::PENDING)->count(),
            'activeContractors' => Contractor::status(Contractor::ACTIVE)->count(),
            'workerAccounts' => Account::where('is_worker', true)->count(),
            'workerRows' => Worker::where('deleted', false)->count(),
            'attendanceToday' => Attendance::where('deleted', false)->whereDate('date', today())->count(),
            'signupsLast7Days' => Account::where('created_at', '>=', now()->subDays(7))->count(),
        ];
    }

    /** The 5 oldest pending contractors: first come, first served. */
    #[Computed]
    public function oldestPending()
    {
        return Contractor::status(Contractor::PENDING)->with('account')->oldest()->limit(5)->get();
    }

    protected function contractorsChanged(): void
    {
        unset($this->stats, $this->oldestPending);
    }
}
?>

<div>
    <x-slot:header>
        <h2 class="text-lg font-semibold text-gray-900">Dashboard</h2>
    </x-slot:header>

    @include('partials.banner')

    @php
        $stats = $this->stats;
        $tiles = [
            ['Active contractors', $stats['activeContractors'], 'briefcase', 'bg-emerald-50 text-emerald-600', route('admin.contractors.index', ['status' => 'active'])],
            ['Worker accounts', $stats['workerAccounts'], 'users', 'bg-sky-50 text-sky-600', null],
            ['Worker rows', $stats['workerRows'], 'user-group', 'bg-indigo-50 text-indigo-600', null],
            ['Attendance entries today', $stats['attendanceToday'], 'calendar', 'bg-teal-50 text-teal-600', null],
            ['New signups (7 days)', $stats['signupsLast7Days'], 'sparkles', 'bg-violet-50 text-violet-600', null],
        ];
    @endphp

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- The approval queue --}}
        <a href="{{ route('admin.contractors.index', ['status' => 'pending_admin']) }}" wire:navigate
            class="flex items-center gap-5 rounded-xl border border-amber-200 bg-gradient-to-br from-amber-50 to-white p-6 transition hover:border-amber-300 hover:shadow-sm lg:row-span-2">
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white"><x-icon name="badge-check" class="h-8 w-8" /></span>
            <div>
                <p class="text-sm font-medium text-amber-800">Pending approval</p>
                <p class="text-4xl font-bold text-gray-900">{{ number_format($stats['pendingContractors']) }}</p>
                <p class="mt-1 text-xs text-amber-700">Open the queue &rarr;</p>
            </div>
        </a>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2 lg:grid-cols-3">
            @foreach ($tiles as [$label, $value, $icon, $tone, $url])
                <{{ $url ? 'a' : 'div' }} @if ($url) href="{{ $url }}" wire:navigate @endif wire:key="tile-{{ $loop->index }}"
                    class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-5 {{ $url ? 'transition hover:border-indigo-200 hover:shadow-sm' : '' }}">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg {{ $tone }}"><x-icon :name="$icon" class="h-6 w-6" /></span>
                    <div>
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="text-2xl font-semibold text-gray-900">{{ number_format($value) }}</p>
                    </div>
                </{{ $url ? 'a' : 'div' }}>
            @endforeach
        </div>
    </div>

    <section class="mt-6 rounded-xl border border-gray-200 bg-white">
        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
            <h3 class="text-sm font-semibold text-gray-900">Waiting longest</h3>
            <a href="{{ route('admin.contractors.index', ['status' => 'pending_admin']) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:text-indigo-800">See all pending</a>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @forelse ($this->oldestPending as $c)
                <li wire:key="pending-{{ $c->id }}" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <a href="{{ route('admin.contractors.show', $c) }}" wire:navigate class="font-medium text-gray-900 hover:text-indigo-700">{{ $c->account->name }}</a>
                        <p class="text-xs text-gray-500">{{ Format::mobile($c->account->mobile) }} &middot; {{ $c->trade }} &middot; signed up {{ Format::ago($c->created_at) }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" wire:click="openAction('{{ $c->id }}', 'approve')" wire:loading.attr="disabled"
                            class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-60">Approve</button>
                        <button type="button" wire:click="openAction('{{ $c->id }}', 'reject')" wire:loading.attr="disabled"
                            class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Reject</button>
                    </div>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-gray-500">No contractors waiting for approval 🎉</li>
            @endforelse
        </ul>
    </section>

    @include('partials.contractor-action-modal')
</div>
