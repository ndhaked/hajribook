{{-- Confirm / reason dialog for App\Livewire\Concerns\RunsContractorActions --}}
@if ($actionName)
    @php
        $name = e($actionTargetName);
        [$title, $text, $button, $danger] = match ($actionName) {
            'approve' => ['Approve contractor', "<strong>{$name}</strong> can use the app right away and gets an &ldquo;approved&rdquo; email.", 'Approve', false],
            'reject' => ['Reject signup', "<strong>{$name}</strong> can&rsquo;t use the app. They see your reason in the app and by email, so write it for them.", 'Reject', true],
            'suspend' => ['Suspend contractor', "<strong>{$name}</strong> will be logged out on all phones and can&rsquo;t use the app. Their workers stay linked to them; release workers separately if needed.", 'Suspend', true],
            'reactivate' => ['Reactivate contractor', "<strong>{$name}</strong> can log in and use the app again, and gets an email.", 'Reactivate', false],
        };
        $needsReason = in_array($actionName, \App\Services\ContractorActions::NEEDS_REASON, true);
    @endphp

    <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/30 px-4" wire:key="contractor-action-modal"
        role="dialog" aria-modal="true" aria-labelledby="action-title" x-data x-on:keydown.escape.window="$wire.cancelAction()">
        <div class="bg-white rounded-xl shadow-lg w-full max-w-md p-6">
            <h3 id="action-title" class="text-lg font-semibold text-gray-900">{{ $title }}</h3>
            <p class="mt-2 text-sm text-gray-600">{!! $text !!}</p>

            <form wire:submit="confirmAction" class="mt-4 space-y-4">
                @if ($needsReason)
                    <div>
                        <label for="action-reason" class="block text-sm font-medium text-gray-700">Reason <span class="text-red-600">*</span></label>
                        <textarea wire:model="actionReason" id="action-reason" rows="3" maxlength="300" required autofocus
                            placeholder="e.g. Mobile number doesn't match the business documents"
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"></textarea>
                        <p class="mt-1 text-xs text-gray-400">5 to 300 characters. Use the user&rsquo;s language if you can.</p>
                        @error('actionReason') <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="cancelAction" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="confirmAction"
                        class="rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm disabled:opacity-60 {{ $danger ? 'bg-red-600 hover:bg-red-500' : 'bg-indigo-600 hover:bg-indigo-500' }}">
                        <span wire:loading.remove wire:target="confirmAction">{{ $button }}</span>
                        <span wire:loading wire:target="confirmAction">Working&hellip;</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
