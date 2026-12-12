<?php

use App\Livewire\Concerns\RunsContractorActions;
use App\Models\Contractor;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Contractors')] class extends Component
{
    use RunsContractorActions, WithPagination;

    /** pending_admin · active · rejected · suspended · all */
    #[Url]
    public string $status = Contractor::PENDING;

    #[Url]
    public string $q = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    /** GET /admin/contractors (ADMIN_PANEL.md §9.3) */
    #[Computed]
    public function contractors()
    {
        $status = in_array($this->status, Contractor::STATUSES, true) ? $this->status : null;

        return Contractor::query()
            ->with('account')
            ->withCount(['workers as active_workers_count' => fn ($q) => $q->where('active', true)])
            ->when($status, fn ($q) => $q->status($status))
            ->search($this->q)
            // Pending: first come, first served. Other tabs: newest first.
            ->orderBy('created_at', $status === Contractor::PENDING ? 'asc' : 'desc')
            ->paginate(20);
    }

    #[Computed]
    public function tabCounts(): array
    {
        $counts = Contractor::query()->search($this->q)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            Contractor::PENDING => (int) ($counts[Contractor::PENDING] ?? 0),
            Contractor::ACTIVE => (int) ($counts[Contractor::ACTIVE] ?? 0),
            Contractor::REJECTED => (int) ($counts[Contractor::REJECTED] ?? 0),
            Contractor::SUSPENDED => (int) ($counts[Contractor::SUSPENDED] ?? 0),
            'all' => (int) $counts->sum(),
        ];
    }

    protected function contractorsChanged(): void
    {
        unset($this->contractors, $this->tabCounts);
    }
}
?>

<div>
    <x-slot:header>
        <h2 class="text-lg font-semibold text-gray-900">Contractors</h2>
    </x-slot:header>

    @include('partials.banner')

    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav class="flex gap-1 overflow-x-auto rounded-lg bg-gray-100 p-1 text-sm" aria-label="Status">
            @foreach ([Contractor::PENDING => 'Pending', Contractor::ACTIVE => 'Active', Contractor::REJECTED => 'Rejected', Contractor::SUSPENDED => 'Suspended', 'all' => 'All'] as $key => $label)
                <button type="button" wire:click="$set('status', '{{ $key }}')" wire:key="tab-{{ $key }}"
                    @if ($status === $key) aria-current="page" @endif
                    class="flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition {{ $status === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800' }}">
                    {{ $label }}
                    <span class="rounded-full px-1.5 text-xs {{ $key === Contractor::PENDING && $this->tabCounts[$key] > 0 ? 'bg-amber-500 text-white' : 'bg-gray-200 text-gray-600' }}">{{ $this->tabCounts[$key] }}</span>
                </button>
            @endforeach
        </nav>

        <div class="relative lg:w-80">
            <label for="contractor-search" class="sr-only">Search by name, mobile or email</label>
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400"><x-icon name="search" class="h-4 w-4" /></span>
            <input wire:model.live.debounce.400ms="q" id="contractor-search" type="search" placeholder="Search name, mobile or email"
                class="block w-full rounded-lg border-gray-300 pl-9 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="w-full min-w-[1000px] text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Name</th>
                    <th class="px-4 py-3 font-medium">Mobile</th>
                    <th class="px-4 py-3 font-medium">Email</th>
                    <th class="px-4 py-3 font-medium">Trade</th>
                    <th class="px-4 py-3 font-medium">First site</th>
                    <th class="px-4 py-3 font-medium">Signed up</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium text-right">Workers (active)</th>
                    <th class="px-4 py-3 font-medium">Last sync</th>
                    @if ($status === Contractor::PENDING)
                        <th class="px-4 py-3 font-medium text-right"><span class="sr-only">Actions</span></th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->contractors as $c)
                    @php($url = route('admin.contractors.show', $c))
                    <tr wire:key="c-{{ $c->id }}" class="cursor-pointer hover:bg-gray-50" x-on:click="Livewire.navigate('{{ $url }}')">
                        <td class="px-4 py-3 font-medium text-gray-900">
                            <a href="{{ $url }}" wire:navigate class="hover:text-indigo-700">{{ $c->account->name }}</a>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ Format::mobile($c->account->mobile) }}</td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $c->account->email }}
                            @if ($c->account->emailVerified())
                                <span class="text-emerald-600" title="Email verified">✓<span class="sr-only"> verified</span></span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->trade }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->first_site_name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600" title="{{ Format::dateTime($c->created_at) }}">{{ Format::ago($c->created_at) }}</td>
                        <td class="px-4 py-3"><x-status-chip :status="$c->status" /></td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ $c->active_workers_count }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $c->last_sync_at ? Format::ago($c->last_sync_at) : 'Never' }}</td>
                        @if ($status === Contractor::PENDING)
                            <td class="whitespace-nowrap px-4 py-3 text-right" x-on:click.stop>
                                <button type="button" wire:click="openAction('{{ $c->id }}', 'approve')" wire:loading.attr="disabled"
                                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-60">Approve</button>
                                <button type="button" wire:click="openAction('{{ $c->id }}', 'reject')" wire:loading.attr="disabled"
                                    class="ml-1 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Reject</button>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="px-4 py-10 text-center text-gray-500">
                            @if ($q !== '')
                                No contractors match &ldquo;{{ $q }}&rdquo;.
                            @elseif ($status === Contractor::PENDING)
                                No contractors waiting for approval 🎉
                            @else
                                No contractors here yet.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->contractors->links() }}</div>

    @include('partials.contractor-action-modal')
</div>
