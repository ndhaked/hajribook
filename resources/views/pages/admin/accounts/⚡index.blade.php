<?php

use App\Models\Account;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Accounts')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    /** '' (any) · contractor · worker */
    #[Url]
    public string $role = '';

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function updatedRole(): void
    {
        $this->resetPage();
    }

    /** GET /admin/accounts (ADMIN_PANEL.md §9.4) */
    #[Computed]
    public function accounts()
    {
        $term = trim($this->q);
        $digits = preg_replace('/\D/', '', $term);

        return Account::query()
            ->with('contractor')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->when($digits !== '', fn ($q) => $q->orWhere('mobile', 'like', "%{$digits}%"))))
            ->when($this->role === 'contractor', fn ($q) => $q->whereHas('contractor'))
            ->when($this->role === 'worker', fn ($q) => $q->where('is_worker', true))
            ->latest()
            ->paginate(20);
    }
}
?>

<div>
    <x-slot:header>
        <h2 class="text-lg font-semibold text-gray-900">Accounts</h2>
    </x-slot:header>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="relative sm:w-96">
            <label for="account-search" class="sr-only">Search by name, mobile or email</label>
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400"><x-icon name="search" class="h-4 w-4" /></span>
            <input wire:model.live.debounce.400ms="q" id="account-search" type="search" placeholder="Search name, mobile or email" autofocus
                class="block w-full rounded-lg border-gray-300 pl-9 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
        <div>
            <label for="account-role" class="sr-only">Role</label>
            <select wire:model.live="role" id="account-role" class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">All roles</option>
                <option value="contractor">Contractors</option>
                <option value="worker">Workers</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Name</th>
                    <th class="px-4 py-3 font-medium">Mobile</th>
                    <th class="px-4 py-3 font-medium">Email</th>
                    <th class="px-4 py-3 font-medium">Roles</th>
                    <th class="px-4 py-3 font-medium">Contractor status</th>
                    <th class="px-4 py-3 font-medium">Created</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->accounts as $a)
                    @php($url = route('admin.accounts.show', $a))
                    <tr wire:key="a-{{ $a->id }}" class="cursor-pointer hover:bg-gray-50" x-on:click="Livewire.navigate('{{ $url }}')">
                        <td class="px-4 py-3 font-medium text-gray-900"><a href="{{ $url }}" wire:navigate class="hover:text-indigo-700">{{ $a->name }}</a></td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ Format::mobile($a->mobile) }}</td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $a->email ?? '—' }}
                            @if ($a->emailVerified()) <span class="text-emerald-600" title="Email verified">✓<span class="sr-only"> verified</span></span> @endif
                        </td>
                        <td class="px-4 py-3">
                            @foreach ($a->roles() as $r)
                                <span class="mr-1 inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $r === 'contractor' ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700' }}">{{ ucfirst($r) }}</span>
                            @endforeach
                        </td>
                        <td class="px-4 py-3">
                            @if ($a->contractor) <x-status-chip :status="$a->contractor->status" /> @else <span class="text-gray-400">—</span> @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ Format::date($a->created_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">{{ $q !== '' ? "No accounts match \"{$q}\"." : 'No accounts yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->accounts->links() }}</div>
</div>
