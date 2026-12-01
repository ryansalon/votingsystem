<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Institute;
use App\Models\Notification;
use App\Models\Party;
use App\Models\PendingRequest;
use App\Models\Position;
use App\Models\Student;
use App\Services\TallyService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(TallyService $tallyService): View
    {
        $user = Auth::guard('web')->user();
        $now = now();

        $stats = Cache::remember('admin:dashboard_stats', 15, function () use ($now): array {
            return [
                'students' => Student::query()->count(),
                'pending_students' => Student::query()->where('status', 'pending')->count(),
                'candidates' => Candidate::query()->count(),
                'positions' => Position::query()->count(),
                'active_elections' => Election::query()
                    ->where('status', '!=', 'completed')
                    ->where('start_at', '<=', $now)
                    ->where('end_at', '>=', $now)
                    ->count(),
                'institutes' => Institute::query()->distinct()->count('institute_name'),
                'parties' => Party::query()->count(),
                'ballots' => Ballot::query()->count(),
                'pending_requests' => PendingRequest::query()->where('status', 'pending')->count(),
            ];
        });

        $activeElection = Election::query()
            ->where('status', '!=', 'completed')
            ->where('start_at', '<=', $now)
            ->where('end_at', '>=', $now)
            ->orderBy('start_at')
            ->first();

        $sealLiveTally = $activeElection !== null && $user->isStaff() && !$activeElection->show_live_tally;
        $liveTally = $activeElection ? $tallyService->getElectionTally($activeElection->election_id, $sealLiveTally) : null;

        $approvalHistory = PendingRequest::query()
            ->with(['requester', 'approver'])
            ->whereIn('status', ['approved', 'rejected'])
            ->orderByDesc('approved_at')
            ->limit(6)
            ->get();

        $staffNotifications = $user->isStaff()
            ? Notification::query()
                ->where('user_type', 'staff')
                ->where('user_id', $user->user_id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
            : collect();

        $instituteBreakdown = Student::query()
            ->select('institute_name')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count")
            ->groupBy('institute_name')
            ->orderByDesc('total')
            ->get();

        $recentElections = Election::query()
            ->withCount('ballots')
            ->orderByDesc('start_at')
            ->limit(3)
            ->get();

        return view('admin.dashboard', compact(
            'user',
            'stats',
            'activeElection',
            'liveTally',
            'approvalHistory',
            'staffNotifications',
            'instituteBreakdown',
            'recentElections'
        ));
    }
}
