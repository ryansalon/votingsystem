<?php

namespace App\Providers;

use App\Models\PendingRequest;
use App\Models\Student;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer('layouts.admin', function ($view): void {
            $counts = Cache::remember('admin:sidebar_counts', 15, function (): array {
                return [
                    'pending_students' => Student::query()->where('status', 'pending')->count(),
                    'pending_requests' => PendingRequest::query()->where('status', 'pending')->count(),
                ];
            });

            $view->with('pendingStudentCount', $counts['pending_students']);
            $view->with('pendingRequestCount', $counts['pending_requests']);
        });
    }
}
