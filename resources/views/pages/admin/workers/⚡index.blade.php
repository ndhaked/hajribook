<?php

use App\Exceptions\AdminActionException;
use App\Models\Account;
use App\Models\Worker;
use App\Services\WorkerRelease;
use App\Support\Format;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Worker lookup')] class extends Component
{
    /** The number being looked up (10 digits) */
    #[Url]
    public string $mobile = '';

    /** What's typed in the search box */
    public string $input = '';

    public bool $releasing = false;
    public string $releaseReason = '';
    public ?string $banner = null;

    public function mount(): void
    {
        $this->input = $this->mobile;
    }

    public function search(): void
    {
        $digits = preg_replace('/\D/', '', $this->input);
        $digits = strlen($digits) === 12 && str_starts_with($digits, '91') ? substr($digits, 2) : $digits;

        $this->resetErrorBag();
        $this->banner = null;

        if (! preg_match('/^[6-9]\d{9}$/', $digits)) {
            $this->addError('input', 'Enter a 10-digit mobile number.');

            return;
        }

        $this->mobile = $this->input = $digits;
        $this->forgetResults();
    }

    #[Computed]
    public function valid(): bool
    {
        return (bool) preg_match('/^[6-9]\d{9}$/', $this->mobile);
    }

    /** GET /admin/workers?mobile= (ADMIN_PANEL.md §9.5): the app account with this number, if any. */
    #[Computed]
    public function account(): ?Account
    {
        return $this->valid ? Account::with('contractor')->where('mobile', $this->mobile)->first() : null;
    }

    #[Computed]
    public function linkCount(): int
    {
        return $this->account ? Worker::where('account_id', $this->account->id)->where('deleted', false)->count() : 0;
    }

    /** Every worker row with this mobile across all contractors. Deleted rows aren't shown. */
    #[Computed]
    public function rows()
    {
        if (! $this->valid) {
            return collect();
        }

        return Worker::where('mobile', $this->mobile)
            ->where('deleted', false)
            ->with('contractor.account')
            ->withMax('attendance as last_attendance', 'date')
            ->orderByDesc('active')
            ->orderByDesc('join')
            ->get();
    }

    #[Computed]
    public function activeRow(): ?Worker
    {
        return $this->rows->firstWhere('active', true);
    }

    public function openRelease(): void
    {
        $this->resetErrorBag();
        $this->banner = null;

        if (! $this->activeRow) {
            $this->staleData();

            return;
        }

        $this->releaseReason = '';
        $this->releasing = true;
    }

    public function cancelRelease(): void
    {
        $this->releasing = false;
        $this->releaseReason = '';
        $this->resetErrorBag();
    }

    public function release(WorkerRelease $release): void
    {
        try {
            $worker = $release->release($this->mobile, auth('admin')->user(), $this->releaseReason);
        } catch (AdminActionException $e) {
            if ($e->errorCode === 'VALIDATION_FAILED') {
                $this->addError('releaseReason', $e->getMessage());
            } elseif ($e->errorCode === 'NOT_ACTIVE') {
                $this->staleData();
            } else {
                $this->cancelRelease();
                $this->banner = $e->getMessage();
            }

            return;
        }

        $this->dispatch('toast', message: "Released {$worker->name} from {$worker->contractor->account->name}");
        $this->cancelRelease();
        $this->forgetResults();
    }

    protected function staleData(): void
    {
        $this->cancelRelease();
        $this->banner = 'This was already changed by someone else. Refreshing.';
        $this->forgetResults();
    }

    protected function forgetResults(): void
    {
        unset($this->valid, $this->account, $this->linkCount, $this->rows, $this->activeRow);
    }
}
?>

<div>
    <x-slot:header>
        <h2 class="text-lg font-semibold text-gray-900">Worker lookup</h2>
    </x-slot:header>

    @include('partials.banner')

    <section class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-sm text-gray-600">Find who has a worker&rsquo;s mobile number, for example when a contractor says &ldquo;another contractor already has this number&rdquo;.</p>
        <form wire:submit="search" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-start">
            <div class="sm:w-72">
                <label for="lookup-mobile" class="sr-only">Mobile number</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-gray-400">+91</span>
                    <input wire:model="input" id="lookup-mobile" type="tel" inputmode="numeric" maxlength="14" autofocus placeholder="98123 45601"
                        class="block w-full rounded-lg border-gray-300 pl-11 font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                @error('input') <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="search"
                class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-60">Look up</button>
        </form>
    </section>

    @if ($this->valid)
        {{-- App account --}}
        <section class="mt-6 rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="text-sm font-semibold text-gray-900">App account with {{ Format::mobile($mobile) }}</h3>
            @if ($a = $this->account)
                <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    <a href="{{ route('admin.accounts.show', $a) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-800">{{ $a->name }}</a>
                    <span class="flex gap-1">
                        @foreach ($a->roles() as $r)
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $r === 'contractor' ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700' }}">{{ ucfirst($r) }}</span>
                        @endforeach
                    </span>
                    <span class="text-gray-600">{{ $a->email ?? 'No email' }}</span>
                    <span class="text-gray-600">Linked to {{ $this->linkCount }} contractor {{ str('row')->plural($this->linkCount) }}</span>
                </div>
            @else
                <p class="mt-2 text-sm text-gray-500">No one has signed up in the app with this number.</p>
            @endif
        </section>

        {{-- Worker rows across all contractors --}}
        <section class="mt-6 rounded-xl border border-gray-200 bg-white">
            <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">
                In contractors&rsquo; worker lists <span class="font-normal text-gray-400">({{ $this->rows->count() }})</span>
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-2 font-medium">Contractor</th>
                            <th class="px-4 py-2 font-medium">Saved as</th>
                            <th class="px-4 py-2 font-medium">Skill</th>
                            <th class="px-4 py-2 font-medium">Active</th>
                            <th class="px-4 py-2 font-medium">App link</th>
                            <th class="px-4 py-2 font-medium">Left</th>
                            <th class="px-4 py-2 font-medium">Joined</th>
                            <th class="px-4 py-2 font-medium">Last attendance</th>
                            <th class="px-4 py-2"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->rows as $w)
                            <tr wire:key="row-{{ $w->id }}" class="{{ $w->active ? 'bg-emerald-50' : '' }}">
                                <td class="px-4 py-2">
                                    <a href="{{ route('admin.contractors.show', $w->contractor) }}" wire:navigate class="font-medium text-indigo-600 hover:text-indigo-800">{{ $w->contractor->account->name }}</a>
                                    <span class="block text-xs text-gray-500">{{ Format::mobile($w->contractor->account->mobile) }} &middot; {{ \App\Models\Contractor::statusLabel($w->contractor->status) }}</span>
                                </td>
                                <td class="px-4 py-2 text-gray-900">{{ $w->name }}</td>
                                <td class="px-4 py-2 text-gray-600">{{ $w->skillLabel() }}</td>
                                <td class="px-4 py-2">
                                    @if ($w->active)
                                        <span class="inline-flex rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">Active here</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactive</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-gray-600">{{ ucfirst($w->link_status) }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600">
                                    @if ($w->left_at) {{ Format::date($w->left_at) }} <span class="text-xs text-gray-400">by {{ $w->left_by }}</span> @else — @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($w->join) }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ Format::date($w->last_attendance) }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right">
                                    @if ($w->active)
                                        <button type="button" wire:click="openRelease" wire:loading.attr="disabled"
                                            class="rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Release worker</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">No contractor has this number in their worker list. Any contractor can add it.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($this->rows->isNotEmpty() && ! $this->activeRow)
                <p class="border-t border-gray-100 px-4 py-3 text-sm text-emerald-700">This number isn&rsquo;t active with any contractor, so any contractor can add it.</p>
            @endif
        </section>
    @endif

    {{-- Release dialog --}}
    @if ($releasing && ($row = $this->activeRow))
        @php($contractorName = $row->contractor->account->name)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/30 px-4" wire:key="release-modal"
            role="dialog" aria-modal="true" aria-labelledby="release-title" x-data x-on:keydown.escape.window="$wire.cancelRelease()">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-lg">
                <h3 id="release-title" class="text-lg font-semibold text-gray-900">Release worker</h3>
                <p class="mt-2 text-sm text-gray-600">
                    <strong>{{ $row->name }}</strong> ({{ Format::mobile($row->mobile) }}) becomes inactive with <strong>{{ $contractorName }}</strong>.
                    Their history stays. Any contractor (including {{ $contractorName }}) can then add this number.
                </p>

                <form wire:submit="release" class="mt-4 space-y-4">
                    <div>
                        <label for="release-reason" class="block text-sm font-medium text-gray-700">Reason <span class="text-red-600">*</span></label>
                        <textarea wire:model="releaseReason" id="release-reason" rows="3" maxlength="300" required autofocus
                            placeholder="e.g. Worker moved to another contractor; {{ $contractorName }} unreachable"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"></textarea>
                        <p class="mt-1 text-xs text-gray-400">5 to 300 characters. Kept in the audit log; not sent to anyone.</p>
                        @error('releaseReason') <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="cancelRelease" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="release"
                            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 disabled:opacity-60">
                            <span wire:loading.remove wire:target="release">Release</span>
                            <span wire:loading wire:target="release">Working&hellip;</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
