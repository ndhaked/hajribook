<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ?? 'Admin' }} - {{ config('app.name') }}</title>

        @include('layouts.partials.fonts')

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="font-sans antialiased bg-gray-50 text-gray-900" x-data="{ sidebarOpen: false }">
        @php
            $adminUser = auth('admin')->user();

            $pendingCount = \App\Models\Contractor::status(\App\Models\Contractor::PENDING)->count();

            // [label, route, icon, route pattern, admin role only, badge]. An item shows once its page exists.
            $menu = [
                ['Contractors', 'admin.contractors.index', 'briefcase', 'admin.contractors.*', false, $pendingCount],
                ['Accounts', 'admin.accounts.index', 'identification', 'admin.accounts.*', false, 0],
                ['Worker lookup', 'admin.workers.index', 'search', 'admin.workers.*', false, 0],
                ['Audit log', 'admin.audit.index', 'shield', 'admin.audit.*', true, 0],
            ];
            $menu = array_filter($menu, fn ($item) => Route::has($item[1]) && (! $item[4] || $adminUser->isAdmin()));
        @endphp

        <div class="min-h-screen flex">

            <!-- Sidebar -->
            <aside
                class="fixed inset-y-0 left-0 z-30 w-64 bg-white border-r border-gray-200 transform transition-transform duration-200 ease-in-out lg:translate-x-0 lg:static lg:inset-auto flex flex-col"
                :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            >
                <div class="h-16 flex items-center gap-2.5 px-6 border-b border-gray-200 shrink-0">
                    <span class="h-9 w-9 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-sm font-bold">
                        {{ strtoupper(substr(config('app.name'), 0, 1)) }}
                    </span>
                    <span class="text-base font-semibold tracking-tight text-gray-900 leading-tight">{{ config('app.name') }}</span>
                </div>

                <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-sm" aria-label="Main">
                    <x-panel.nav-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')">
                        <x-slot name="icon"><x-icon name="home" class="w-5 h-5" /></x-slot>
                        Dashboard
                    </x-panel.nav-link>

                    @foreach ($menu as [$label, $routeName, $icon, $pattern, $adminOnly, $badge])
                        <x-panel.nav-link :href="route($routeName)" :active="request()->routeIs($pattern)">
                            <x-slot name="icon"><x-icon :name="$icon" class="w-5 h-5" /></x-slot>
                            {{ $label }}
                            @if ($badge > 0)
                                <span class="ml-2 rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-semibold leading-none text-white" title="{{ $badge }} waiting for approval">{{ $badge }}<span class="sr-only"> pending</span></span>
                            @endif
                        </x-panel.nav-link>
                    @endforeach
                </nav>
            </aside>

            <!-- Overlay for mobile -->
            <div
                x-show="sidebarOpen"
                x-cloak
                @click="sidebarOpen = false"
                class="fixed inset-0 z-20 bg-black/30 lg:hidden"
            ></div>

            <!-- Main column -->
            <div class="flex-1 flex flex-col min-w-0">
                <!-- Topbar -->
                <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 lg:px-8 sticky top-0 z-10">
                    <div class="flex items-center gap-3">
                        <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden text-gray-500 hover:text-gray-700" aria-label="Open menu">
                            <x-icon name="menu" class="h-6 w-6" />
                        </button>

                        @isset($header)
                            {{ $header }}
                        @endisset
                    </div>

                    <div class="flex items-center gap-3" x-data="{ open: false }">
                        <span class="hidden sm:inline-flex text-xs font-medium px-2.5 py-1 rounded-full {{ $adminUser->isAdmin() ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700' }}">
                            {{ $adminUser->roleLabel() }}
                        </span>

                        <div class="relative">
                            <button @click="open = !open" class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-gray-50" aria-label="Account menu">
                                <span class="w-8 h-8 rounded-full bg-indigo-600 text-white flex items-center justify-center text-sm font-semibold">
                                    {{ strtoupper(mb_substr($adminUser->name, 0, 1)) }}
                                </span>
                                <span class="hidden sm:inline text-sm font-medium text-gray-700">{{ $adminUser->name }}</span>
                                <x-icon name="chevron-down" class="h-4 w-4 text-gray-400" />
                            </button>

                            <div
                                x-show="open"
                                x-cloak
                                @click.outside="open = false"
                                class="absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-lg py-1 ring-1 ring-black/5"
                            >
                                <div class="px-4 py-2 border-b border-gray-100">
                                    <p class="text-sm font-medium text-gray-900 truncate">{{ $adminUser->name }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ $adminUser->email }} &middot; {{ $adminUser->roleLabel() }}</p>
                                </div>
                                <form method="POST" action="{{ route('admin.logout') }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                        <x-icon name="logout" class="h-4 w-4 text-gray-400" />
                                        Log out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>

                <!-- Page Content -->
                <main class="flex-1 p-4 lg:p-8">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <!-- Toasts: $this->dispatch('toast', message: '…') from a component, or session('toast') after a redirect -->
        <div
            x-data="{ toasts: [], add(message) { const id = Date.now() + Math.random(); this.toasts.push({ id, message }); setTimeout(() => this.toasts = this.toasts.filter(t => t.id !== id), 4000); } }"
            x-init="@if (session('toast')) add(@js(session('toast'))) @endif"
            x-on:toast.window="add($event.detail.message)"
            class="fixed bottom-4 right-4 z-50 flex flex-col gap-2"
            aria-live="polite"
        >
            <template x-for="toast in toasts" :key="toast.id">
                <div x-transition class="flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-3 text-sm text-white shadow-lg">
                    <x-icon name="badge-check" class="h-5 w-5 text-emerald-400" />
                    <span x-text="toast.message"></span>
                </div>
            </template>
        </div>

        @livewireScripts
    </body>
</html>
