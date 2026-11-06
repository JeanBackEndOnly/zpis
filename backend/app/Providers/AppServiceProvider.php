<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\EmployeeInformation;
use App\Models\Position;
use App\Models\UnitSection;
use App\Models\User;
use App\Observers\AuditObserver;
use App\Observers\EmployeeInformationObserver;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // X3: HTTPS only. Every link the system generates (signed file links, pagination, redirects) uses https://
        if (config('security.force_https')) {
            URL::forceScheme('https');
        }

        // Audit log: account, system management and announcement changes
        User::observe(AuditObserver::class);
        Department::observe(AuditObserver::class);
        UnitSection::observe(AuditObserver::class);
        Position::observe(AuditObserver::class);
        Announcement::observe(AuditObserver::class);

        // Leave credits: every new employee record gets its yearly credits automatically
        EmployeeInformation::observe(EmployeeInformationObserver::class);
    }
}