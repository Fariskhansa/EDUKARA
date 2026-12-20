<?php

namespace App\Providers;

use App\Models\SchoolSetting;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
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
        Paginator::defaultView('vendor.pagination.edukara');
        Paginator::defaultSimpleView('vendor.pagination.edukara');

        View::composer('*', function ($view): void {
            $profile = SchoolSetting::schoolProfile();
            $view->with([
                'schoolProfile' => $profile,
                'schoolName' => $profile['name'],
                'schoolAddress' => $profile['address'],
                'schoolLogo' => $profile['logo_path'],
                'schoolLogoUrl' => $profile['logo_url'],
            ]);
        });
    }
}
