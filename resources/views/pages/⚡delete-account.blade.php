<?php

use App\Exceptions\ApiException;
use App\Models\Account;
use App\Services\AccountDeletion;
use App\Services\AppAuth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Public page where app users delete their own account without the app (ADMIN_PANEL.md §8, API.md §3.5).
 * No token is kept: the final step checks the password again before deleting.
 */
new #[Layout('layouts::app')] #[Title('Delete your Hajri Book account')] class extends Component
{
    /** login → confirm → done */
    #[Locked]
    public string $step = 'login';

    public string $role = 'contractor';
    public string $mobile = '';
    public string $password = '';
    public string $confirmPassword = '';

    // Set by the server after a correct login; the browser can't change them
    #[Locked]
    public string $verifiedMobile = '';

    #[Locked]
    public string $verifiedRole = '';

    #[Locked]
    public bool $deletesBook = false;

    public ?string $error = null;

    public function login(AppAuth $auth): void
    {
        $this->error = null;

        $this->validate([
            'role' => ['required', 'in:contractor,worker'],
            'mobile' => ['required', 'regex:/^\D*[6-9](\D*\d){9}\D*$/'],
            'password' => ['required', 'string'],
        ], [
            'mobile.regex' => 'Enter your 10-digit mobile number / 10 अंकों का मोबाइल नंबर डालें',
        ]);

        $account = $this->check($auth, $this->role, $this->mobile, $this->password);

        if (! $account) {
            return;
        }

        $this->verifiedMobile = $account->mobile;
        $this->verifiedRole = $this->role;
        // Deleting the account deletes every role (API.md §3.5); a contractor role takes the whole book with it
        $this->deletesBook = in_array('contractor', $account->roles(), true);
        $this->password = '';
        $this->step = 'confirm';
    }

    public function deleteAccount(AppAuth $auth, AccountDeletion $deletion): void
    {
        $this->error = null;

        if ($this->step !== 'confirm') {
            return;
        }

        $this->validate(['confirmPassword' => ['required', 'string']]);

        $account = $this->check($auth, $this->verifiedRole, $this->verifiedMobile, $this->confirmPassword);

        if (! $account) {
            return;
        }

        $deletion->delete($account);

        $this->reset(['mobile', 'password', 'confirmPassword', 'verifiedMobile', 'verifiedRole']);
        $this->step = 'done';
    }

    public function startOver(): void
    {
        $this->reset();
    }

    protected function check(AppAuth $auth, string $role, string $mobile, string $password): ?Account
    {
        try {
            return $auth->attempt($role, $mobile, $password);
        } catch (ApiException $e) {
            $this->error = match ($e->errorCode) {
                'INVALID_CREDENTIALS' => 'Wrong mobile or password / गलत मोबाइल या पासवर्ड',
                'TOO_MANY_ATTEMPTS' => 'Too many attempts. Try again in a few minutes / बहुत ज़्यादा कोशिशें। कुछ मिनट बाद फिर से कोशिश करें',
                'ROLE_NOT_ENABLED' => $role === 'contractor'
                    ? 'This number has no contractor account. Choose "Worker" / इस नंबर पर ठेकेदार खाता नहीं है। "मज़दूर" चुनें'
                    : 'This number has no worker account. Choose "Contractor" / इस नंबर पर मज़दूर खाता नहीं है। "ठेकेदार" चुनें',
                'ACCOUNT_REJECTED', 'ACCOUNT_SUSPENDED' => 'Your account is not approved or is suspended. To delete it, email '.config('hajri.support_email').' from your account email / आपका खाता स्वीकृत नहीं है या निलंबित है। इसे हटाने के लिए ईमेल करें',
                default => 'Something went wrong. Try again / कुछ गलत हो गया। फिर से कोशिश करें',
            };

            return null;
        }
    }
}
?>

<div class="relative flex min-h-screen justify-center overflow-hidden bg-gradient-to-br from-sky-50 via-white to-teal-50 px-4 py-10 font-sans text-slate-900 antialiased">
    <div class="pointer-events-none absolute -left-24 -top-24 h-72 w-72 rounded-full bg-teal-200/40 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-24 -right-24 h-80 w-80 rounded-full bg-sky-200/50 blur-3xl"></div>

    <div class="relative w-full max-w-md">
        <div class="mb-6 text-center">
            <div class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-teal-500 to-sky-600 shadow-lg shadow-teal-500/30">
                <svg class="h-8 w-8 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5v-15Z"/><path d="M5 19.5A1.5 1.5 0 0 0 6.5 21H19v-3"/><path d="m9 10.5 2 2 4-4"/>
                </svg>
            </div>
            <h1 class="text-xl font-bold tracking-tight">Delete your Hajri Book account</h1>
            <p class="mt-0.5 text-lg font-semibold text-slate-700">अपना हाज़िरी बुक खाता हटाएँ</p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white/90 p-6 shadow-xl shadow-slate-200/60 backdrop-blur sm:p-8">
            @if ($error)
                <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $error }}</div>
            @endif

            @if ($step === 'login')
                <p class="mb-5 text-sm text-slate-600">
                    Log in with the mobile number and password you use in the app.<br>
                    <span class="text-slate-500">ऐप वाले मोबाइल नंबर और पासवर्ड से लॉग इन करें।</span>
                </p>

                <form wire:submit="login" class="space-y-5">
                    <fieldset>
                        <legend class="block text-sm font-medium text-slate-700">I am a / मैं हूँ</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach (['contractor' => ['Contractor', 'ठेकेदार'], 'worker' => ['Worker', 'मज़दूर']] as $value => [$en, $hi])
                                <label class="flex cursor-pointer flex-col items-center rounded-xl border px-3 py-3 text-sm transition {{ $role === $value ? 'border-teal-500 bg-teal-50 ring-2 ring-teal-500/30' : 'border-slate-300 hover:border-slate-400' }}">
                                    <input type="radio" wire:model.live="role" value="{{ $value }}" class="sr-only">
                                    <span class="font-semibold">{{ $en }}</span>
                                    <span class="text-slate-500">{{ $hi }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div>
                        <label for="mobile" class="block text-sm font-medium text-slate-700">Mobile number / मोबाइल नंबर</label>
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-slate-400">+91</span>
                            <input wire:model="mobile" id="mobile" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="14" placeholder="98765 43210"
                                class="block w-full rounded-xl border-slate-300 bg-slate-50 py-2.5 pl-11 pr-3 text-base shadow-sm focus:border-teal-500 focus:bg-white focus:ring-2 focus:ring-teal-500/30">
                        </div>
                        @error('mobile') <p class="mt-1.5 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label for="password" class="block text-sm font-medium text-slate-700">Password / पासवर्ड</label>
                        <div class="relative mt-1.5">
                            <input wire:model="password" id="password" x-bind:type="show ? 'text' : 'password'" type="password" autocomplete="current-password"
                                class="block w-full rounded-xl border-slate-300 bg-slate-50 py-2.5 pl-3 pr-11 text-base shadow-sm focus:border-teal-500 focus:bg-white focus:ring-2 focus:ring-teal-500/30">
                            <button type="button" x-on:click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600" aria-label="Show or hide password">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        @error('password') <p class="mt-1.5 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="login"
                        class="flex w-full items-center justify-center rounded-xl bg-gradient-to-r from-teal-600 to-sky-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-teal-600/25 transition hover:from-teal-500 hover:to-sky-500 disabled:opacity-70">
                        <span wire:loading.remove wire:target="login">Continue / आगे बढ़ें</span>
                        <span wire:loading wire:target="login">Checking&hellip;</span>
                    </button>
                </form>

                <p class="mt-5 text-xs text-slate-500">
                    Forgot your password? Reset it in the app first, or contact <a href="mailto:{{ config('hajri.support_email') }}" class="font-medium text-teal-700 underline">{{ config('hajri.support_email') }}</a>.<br>
                    पासवर्ड भूल गए? पहले ऐप में बदलें, या ऊपर दिए ईमेल पर संपर्क करें।
                </p>
            @elseif ($step === 'confirm')
                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    @if ($deletesBook)
                        <p class="font-semibold">Your account and all your records (sites, workers, attendance, payments) will be deleted now. This can't be undone.</p>
                        <p class="mt-2">आपका खाता और आपके सारे रिकॉर्ड (साइट, मज़दूर, हाज़िरी, भुगतान) अभी हटा दिए जाएँगे। इसे वापस नहीं लाया जा सकता।</p>
                    @else
                        <p class="font-semibold">Your app account will be deleted now. Your contractors keep their own attendance and payment records for you.</p>
                        <p class="mt-2">आपका ऐप खाता अभी हटा दिया जाएगा। आपके ठेकेदार आपकी हाज़िरी और भुगतान के अपने रिकॉर्ड रखेंगे।</p>
                    @endif
                </div>

                <form wire:submit="deleteAccount" class="mt-5 space-y-5">
                    <div>
                        <label for="confirm-password" class="block text-sm font-medium text-slate-700">Enter your password again to confirm / पुष्टि के लिए पासवर्ड फिर से डालें</label>
                        <input wire:model="confirmPassword" id="confirm-password" type="password" autocomplete="current-password" autofocus
                            class="mt-1.5 block w-full rounded-xl border-slate-300 bg-slate-50 py-2.5 px-3 text-base shadow-sm focus:border-red-500 focus:bg-white focus:ring-2 focus:ring-red-500/30">
                        @error('confirmPassword') <p class="mt-1.5 text-sm text-red-600" role="alert">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-between">
                        <button type="button" wire:click="startOver" class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel / रद्द करें</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="deleteAccount"
                            class="rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-red-500 disabled:opacity-70">
                            <span wire:loading.remove wire:target="deleteAccount">Delete my account / खाता हटाएँ</span>
                            <span wire:loading wire:target="deleteAccount">Deleting&hellip;</span>
                        </button>
                    </div>
                </form>
            @else
                <div class="text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                        <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg>
                    </div>
                    <p class="mt-4 text-lg font-semibold">Your account has been deleted.</p>
                    <p class="mt-1 text-slate-600">आपका खाता हटा दिया गया है।</p>
                </div>
            @endif
        </div>
    </div>
</div>
