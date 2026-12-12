<?php

use App\Models\Account;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Contractor;
use App\Models\Worker;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Audit log')] class extends Component
{
    use WithPagination;

    public const ACTIONS = [
        'contractor.approve', 'contractor.reject', 'contractor.suspend', 'contractor.reactivate',
        'account.logout', 'account.delete', 'worker.release', 'admin.login',
    ];

    #[Url]
    public string $adminId = '';

    #[Url]
    public string $action = '';

    #[Url]
    public string $targetId = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['adminId', 'action', 'targetId'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['adminId', 'action', 'targetId']);
        $this->resetPage();
    }

    #[Computed]
    public function admins()
    {
        return Admin::orderBy('name')->get(['id', 'name', 'role']);
    }

    /** GET /admin/audit (ADMIN_PANEL.md §9.6). Read-only: the server writes every entry. */
    #[Computed]
    public function entries()
    {
        return AuditLog::query()
            ->when($this->adminId !== '', fn ($q) => $q->where('admin_id', $this->adminId))
            ->when(in_array($this->action, self::ACTIONS, true), fn ($q) => $q->where('action', $this->action))
            ->when(trim($this->targetId) !== '', fn ($q) => $q->where('target_id', trim($this->targetId)))
            ->latest()
            ->paginate(25);
    }

    /** Links for targets that still exist, looked up once per page instead of once per row. */
    #[Computed]
    public function targetLinks(): array
    {
        $ids = fn (string $type) => $this->entries->where('target_type', $type)->pluck('target_id')->unique()->all();
        $links = [];

        foreach (Contractor::whereIn('id', $ids('contractor'))->pluck('id') as $id) {
            $links[$id] = route('admin.contractors.show', $id);
        }

        foreach (Account::whereIn('id', $ids('account'))->pluck('id') as $id) {
            $links[$id] = route('admin.accounts.show', $id);
        }

        foreach (Worker::whereIn('id', $ids('worker'))->pluck('mobile', 'id') as $id => $mobile) {
            $links[$id] = route('admin.workers.index', ['mobile' => $mobile]);
        }

        return $links;
    }
}
?>

<div>
    <x-slot:header>
        <h2 class="text-lg font-semibold text-gray-900">Audit log</h2>
    </x-slot:header>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label for="audit-admin" class="block text-xs font-medium text-gray-500">Admin</label>
            <select wire:model.live="adminId" id="audit-admin" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">All admins</option>
                @foreach ($this->admins as $a)
                    <option value="{{ $a->id }}">{{ $a->name }} ({{ $a->role }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="audit-action" class="block text-xs font-medium text-gray-500">Action</label>
            <select wire:model.live="action" id="audit-action" class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">All actions</option>
                @foreach ($this::ACTIONS as $a)
                    <option value="{{ $a }}">{{ (new AuditLog(['action' => $a]))->actionLabel() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="audit-target" class="block text-xs font-medium text-gray-500">Target ID</label>
            <input wire:model.live.debounce.400ms="targetId" id="audit-target" type="search" placeholder="Contractor, account or worker ID"
                class="mt-1 block w-full rounded-lg border-gray-300 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
        @if ($adminId !== '' || $action !== '' || $targetId !== '')
            <div class="flex items-end">
                <button type="button" wire:click="clearFilters" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Clear filters</button>
            </div>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="w-full min-w-[860px] text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Time</th>
                    <th class="px-4 py-3 font-medium">Admin</th>
                    <th class="px-4 py-3 font-medium">Action</th>
                    <th class="px-4 py-3 font-medium">Target</th>
                    <th class="px-4 py-3 font-medium">Reason</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->entries as $e)
                    <tr wire:key="audit-{{ $e->id }}" class="align-top">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ Format::dateTime($e->created_at) }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <span class="font-medium text-gray-900">{{ $e->admin_name }}</span>
                            <span class="block text-xs text-gray-400">{{ $e->admin_role }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-medium text-gray-900">{{ $e->actionLabel() }}</span>
                            <span class="block font-mono text-xs text-gray-400">{{ $e->action }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @if ($e->target_id)
                                @if ($url = $this->targetLinks[$e->target_id] ?? null)
                                    <a href="{{ $url }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-800">{{ $e->target_label }}</a>
                                @else
                                    <span class="text-gray-700">{{ $e->target_label }}</span>
                                    @if ($e->action === 'account.delete') <span class="block text-xs text-gray-400">deleted</span> @endif
                                @endif
                                <button type="button" wire:click="$set('targetId', '{{ $e->target_id }}')" class="block text-xs text-gray-400 hover:text-gray-600" title="Show only this target">
                                    {{ $e->target_type }} &middot; filter
                                </button>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $e->reason ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">No entries match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->entries->links() }}</div>
</div>
