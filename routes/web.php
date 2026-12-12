<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Public: app users delete their own account without the app (Google Play, ADMIN_PANEL.md §8)
Route::livewire('/delete-account', 'pages::delete-account')->middleware('throttle:30,1')->name('delete-account');

// Swagger docs of the app API, for the app developers. Off in production unless API_DOCS=true.
if (config('hajri.api_docs')) {
    Route::view('/api-docs', 'api-docs')->name('api-docs');
    Route::get('/api-docs/openapi.yaml', fn () => response()->file(resource_path('docs/openapi.yaml'), [
        'Content-Type' => 'application/yaml; charset=utf-8',
        'Cache-Control' => 'no-cache',
    ]))->name('api-docs.spec');
}

// Admin panel (ADMIN_PANEL.md §5)

Route::middleware('guest:admin')->group(function () {
    Route::livewire('/login', 'pages::admin.login')->name('admin.login');
});

Route::middleware(['auth:admin', 'admin.active'])->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('admin.dashboard');

    Route::livewire('/contractors', 'pages::admin.contractors.index')->name('admin.contractors.index');
    Route::livewire('/contractors/{contractor}', 'pages::admin.contractors.show')->name('admin.contractors.show');

    Route::livewire('/accounts', 'pages::admin.accounts.index')->name('admin.accounts.index');
    Route::livewire('/accounts/{account}', 'pages::admin.accounts.show')->name('admin.accounts.show');

    Route::livewire('/workers', 'pages::admin.workers.index')->name('admin.workers.index');

    Route::livewire('/audit', 'pages::admin.audit.index')->middleware('can:admin-only')->name('admin.audit.index');

    Route::post('/logout', function (Request $request) {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    })->name('admin.logout');
});
