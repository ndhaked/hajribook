{{-- Force logout / Delete account dialog for App\Livewire\Concerns\RunsAccountActions --}}
@if ($accountAction)
    @php
        $isDelete = $accountAction === 'delete';
        $p = $deletePreview;
    @endphp

    <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/30 px-4" wire:key="account-action-modal"
        role="dialog" aria-modal="true" aria-labelledby="account-action-title" x-data x-on:keydown.escape.window="$wire.cancelAccountAction()">
        <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-6 shadow-lg">
            <h3 id="account-action-title" class="text-lg font-semibold text-gray-900">{{ $isDelete ? 'Delete account' : 'Force logout' }}</h3>

            @if ($isDelete)
                <p class="mt-2 text-sm text-gray-600">
                    <strong>{{ $accountActionName }}</strong>&rsquo;s account is deleted <strong>now</strong>, the same as if they deleted it in the app. This can&rsquo;t be undone.
                </p>

                <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    <p class="font-medium">What will be removed</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5">
                        <li>The app account, its logins and all its sessions</li>
                        @if ($p['isContractor'])
                            <li>
                                The whole book:
                                {{ $p['sites'] }} {{ str('site')->plural($p['sites']) }},
                                {{ $p['workers'] }} {{ str('worker')->plural($p['workers']) }},
                                {{ number_format($p['attendance']) }} attendance {{ str('entry')->plural($p['attendance']) }},
                                {{ \App\Support\Format::money($p['advancesTotal']) }} in advances and
                                {{ \App\Support\Format::money($p['paymentsTotal']) }} in payments
                            </li>
                            <li>Their workers&rsquo; numbers become free for other contractors</li>
                        @endif
                        @if ($p['linkedRows'] > 0)
                            <li>
                                {{ $p['linkedRows'] }} worker {{ str('row')->plural($p['linkedRows']) }} in other contractors&rsquo; books {{ $p['linkedRows'] === 1 ? 'becomes' : 'become' }}
                                &ldquo;unclaimed&rdquo;. Those contractors keep their records.
                            </li>
                        @endif
                    </ul>
                </div>
            @else
                <p class="mt-2 text-sm text-gray-600">
                    <strong>{{ $accountActionName }}</strong> is logged out on every phone and must log in again. Their data doesn&rsquo;t change.
                </p>
            @endif

            <form wire:submit="confirmAccountAction" class="mt-4 space-y-4"
                x-data="{ typed: '', mobile: @js($accountActionMobile) }">
                <div>
                    <label for="account-reason" class="block text-sm font-medium text-gray-700">Reason <span class="text-red-600">*</span></label>
                    <textarea wire:model="accountReason" id="account-reason" rows="2" maxlength="300" required autofocus
                        placeholder="{{ $isDelete ? 'e.g. User asked by email to delete their account' : 'e.g. User lost their phone' }}"
                        class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm"></textarea>
                    <p class="mt-1 text-xs text-gray-400">5 to 300 characters. Kept in the audit log.</p>
                    @error('accountReason') <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                </div>

                @if ($isDelete)
                    <div>
                        <label for="confirm-mobile" class="block text-sm font-medium text-gray-700">
                            Type the account&rsquo;s mobile number <span class="font-mono">{{ $accountActionMobile }}</span> to confirm
                        </label>
                        <input wire:model="confirmMobile" x-model="typed" id="confirm-mobile" type="text" inputmode="numeric" maxlength="10" autocomplete="off"
                            class="mt-1 block w-full rounded-lg border-gray-300 font-mono shadow-sm focus:border-red-500 focus:ring-red-500 sm:text-sm">
                        @error('confirmMobile') <p class="mt-1 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="cancelAccountAction" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="confirmAccountAction"
                        @if ($isDelete) x-bind:disabled="typed.replace(/\D/g, '') !== mobile" @endif
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 disabled:cursor-not-allowed disabled:opacity-50">
                        <span wire:loading.remove wire:target="confirmAccountAction">{{ $isDelete ? 'Delete account now' : 'Log out everywhere' }}</span>
                        <span wire:loading wire:target="confirmAccountAction">Working&hellip;</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
