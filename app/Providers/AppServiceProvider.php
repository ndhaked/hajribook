<?php

namespace App\Providers;

use App\Models\Admin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Suspend, reactivate, force logout, delete account and the audit log (ADMIN_PANEL.md §2)
        Gate::define('admin-only', fn (Admin $admin) => $admin->isAdmin());

        // Unsigned app endpoints (signup, login, OTP…): a per-IP cap on top of the per-mobile/email limits
        RateLimiter::for('app-public', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}
