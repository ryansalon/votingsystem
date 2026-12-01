<?php

namespace App\Providers;

use App\Models\PendingRequest;
use App\Models\Student;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureRateLimiting();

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

    private function configureRateLimiting(): void
    {
        // Per-student ballot limiter so shared campus computer labs / NAT Wi-Fi never block distinct voters
        RateLimiter::for('ballot-cast', function (Request $request): Limit {
            $studentId = Auth::guard('student')->id();
            $key = $studentId !== null ? 'student:' . $studentId : 'ip:' . $request->ip();
            return Limit::perMinute(10)->by($key);
        });

        // High campus-NAT ceiling; per-(student_id|ip) 5-attempt lockout lives in StudentAuthController
        RateLimiter::for('student-login', function (Request $request): Limit {
            return Limit::perMinute(180)->by('student-login:' . $request->ip());
        });

        RateLimiter::for('staff-login', function (Request $request): Limit {
            return Limit::perMinute(60)->by('staff-login:' . $request->ip());
        });

        RateLimiter::for('student-signup', function (Request $request): Limit {
            return Limit::perMinute(60)->by('student-signup:' . $request->ip());
        });

        RateLimiter::for('receipt-verify', function (Request $request): Limit {
            return Limit::perMinute(120)->by('receipt-verify:' . $request->ip());
        });

        RateLimiter::for('password-update', function (Request $request): Limit {
            $actor = Auth::guard('student')->id() ?? Auth::guard('web')->id() ?? $request->ip();
            return Limit::perMinute(10)->by('pw:' . $actor);
        });

        RateLimiter::for('tally-live', function (Request $request): Limit {
            $actor = Auth::guard('web')->id() ?? $request->ip();
            return Limit::perMinute(60)->by('tally-live:' . $actor);
        });

        // DDoS / automated HTTP flood guard for public pages (high ceiling for shared campus NAT)
        RateLimiter::for('web-public', function (Request $request): Limit {
            return Limit::perMinute(240)->by('web-public:' . $request->ip());
        });

        // Authenticated admin/staff console flood guard
        RateLimiter::for('admin-console', function (Request $request): Limit {
            $actor = Auth::guard('web')->id() ?? $request->ip();
            return Limit::perMinute(120)->by('admin-console:' . $actor);
        });

        // Heavy CSV/Excel import & export rate limit to prevent CPU/DB exhaustion
        RateLimiter::for('admin-exports', function (Request $request): Limit {
            $actor = Auth::guard('web')->id() ?? $request->ip();
            return Limit::perMinute(15)->by('admin-exports:' . $actor);
        });
    }
}
