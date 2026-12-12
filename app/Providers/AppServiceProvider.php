<?php

namespace App\Providers;

use App\Models\Pengguna;
use Illuminate\Support\Facades\Gate;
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
        Gate::define('admin', fn (Pengguna $user) => $user->isAdmin());
        Gate::define('kelola-pengguna', fn (Pengguna $user) => $user->isAdmin() || $user->isExecutive());
        Gate::define('semua-cabang', fn (Pengguna $user) => $user->isExecutive());
        Gate::define('input', fn (Pengguna $user) => ! $user->isExecutive());
    }
}
