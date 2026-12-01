<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\VoterParticipation;
use App\Services\TallyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $student = Auth::guard('student')->user();
        $now = now();

        $elections = Election::query()
            ->where('school_year', $student->school_year)
            ->where('semester', $student->semester)
            ->orderBy('start_at')
            ->get();

        $activeElections = $elections->filter(fn (Election $e) => $e->computedStatus($now) === 'active');
        $upcomingElections = $elections->filter(fn (Election $e) => $e->computedStatus($now) === 'upcoming');
        $pastElections = $elections->filter(fn (Election $e) => $e->computedStatus($now) === 'completed');

        $votedIds = VoterParticipation::query()
            ->where('student_id', $student->student_id)
            ->whereIn('election_id', $elections->pluck('election_id'))
            ->pluck('election_id')
            ->all();

        return view('student.dashboard', compact(
            'student',
            'activeElections',
            'upcomingElections',
            'pastElections',
            'votedIds'
        ));
    }

    public function candidates(Request $request): View
    {
        $student = Auth::guard('student')->user();
        $elections = Election::query()
            ->where('school_year', $student->school_year)
            ->where('semester', $student->semester)
            ->orderByDesc('start_at')
            ->get();

        // Strictly scope selectedElectionId to elections belonging to the student's registered term
        $allowedIds = $elections->pluck('election_id')->all();
        $selectedElectionId = (int)$request->query('election_id', 0);
        if ($selectedElectionId > 0 && !in_array($selectedElectionId, $allowedIds, true)) {
            $selectedElectionId = 0;
        }
        if ($selectedElectionId === 0 && $elections->isNotEmpty()) {
            $selectedElectionId = (int)$elections->first()->election_id;
        }

        $candidates = $selectedElectionId > 0
            ? Candidate::query()
                ->with(['student', 'position', 'party', 'election'])
                ->where('approved', true)
                ->where('election_id', $selectedElectionId)
                ->get()
                ->sortBy([
                    fn (Candidate $c) => Position::priority((string)($c->position?->position_name ?? '')),
                    fn (Candidate $c) => strtolower((string)($c->student?->last_name ?? '')),
                ])
                ->groupBy(fn (Candidate $c) => $c->position?->position_name ?? 'Other')
            : collect();

        return view('student.candidates', compact('student', 'elections', 'selectedElectionId', 'candidates'));
    }

    public function results(Request $request, TallyService $tallyService): View
    {
        $student = Auth::guard('student')->user();
        $completedElections = Election::query()
            ->where('school_year', $student->school_year)
            ->where('semester', $student->semester)
            ->where(function ($q) {
                $q->where('status', 'completed')
                    ->orWhere('end_at', '<', now());
            })
            ->orderByDesc('end_at')
            ->get();

        $allowedIds = $completedElections->pluck('election_id')->all();
        $electionId = (int)$request->query('election_id', 0);
        $notice = null;

        if ($electionId > 0 && !in_array($electionId, $allowedIds, true)) {
            $notice = "Results are restricted to completed elections for {$student->school_year} ({$student->semester} Semester).";
            $electionId = 0;
        }
        if ($electionId === 0 && $completedElections->isNotEmpty()) {
            $electionId = (int)$completedElections->first()->election_id;
        }

        $tally = $tallyService->getElectionTally($electionId);

        return view('student.results', compact('student', 'completedElections', 'electionId', 'tally', 'notice'));
    }

    public function tally(Request $request, TallyService $tallyService): View
    {
        $student = Auth::guard('student')->user();
        $now = now();
        $activeElections = Election::query()
            ->where('school_year', $student->school_year)
            ->where('semester', $student->semester)
            ->where('status', '!=', 'completed')
            ->where('start_at', '<=', $now)
            ->where('end_at', '>=', $now)
            ->orderBy('start_at')
            ->get();

        $allowedIds = $activeElections->pluck('election_id')->all();
        $electionId = (int)$request->query('election_id', 0);
        if ($electionId > 0 && !in_array($electionId, $allowedIds, true)) {
            $electionId = 0;
        }
        if ($electionId === 0 && $activeElections->isNotEmpty()) {
            $electionId = (int)$activeElections->first()->election_id;
        }

        $selectedElection = $activeElections->firstWhere('election_id', $electionId);
        // Anti-bandwagon privacy: hide candidate counts from students while polls are open unless explicitly enabled
        $turnoutOnly = $selectedElection ? !$selectedElection->show_live_tally : false;
        $tally = $tallyService->getElectionTally($electionId, $turnoutOnly);

        return view('student.tally', compact('student', 'activeElections', 'electionId', 'tally'));
    }
}
