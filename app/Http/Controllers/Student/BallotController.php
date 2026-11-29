<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\VoterParticipation;
use App\Services\BallotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BallotController extends Controller
{
    public function show(Request $request, BallotService $ballotService): View
    {
        $student = Auth::guard('student')->user();

        $elections = Election::query()
            ->where('school_year', $student->school_year)
            ->where('semester', $student->semester)
            ->orderBy('start_at')
            ->get();

        $allowedIds = $elections->pluck('election_id')->all();
        $electionId = (int)$request->query('election_id', 0);
        $errorNotice = null;

        if ($electionId > 0 && !in_array($electionId, $allowedIds, true)) {
            $errorNotice = "That election is outside your registered term ({$student->school_year}, {$student->semester} Semester).";
            $electionId = 0;
        }

        if ($electionId === 0 && $elections->isNotEmpty()) {
            $activeFirst = $elections->first(fn (Election $e) => $e->computedStatus() === 'active');
            $electionId = (int)($activeFirst?->election_id ?? $elections->first()->election_id);
        }

        $election = $electionId > 0 ? $elections->firstWhere('election_id', $electionId) : null;
        $electionStatus = $election?->computedStatus() ?? '';

        // Split-ledger check: voter participation is completely decoupled from anonymous ballot/vote rows
        $existingParticipation = $election
            ? VoterParticipation::query()
                ->where('election_id', $election->election_id)
                ->where('student_id', $student->student_id)
                ->first()
            : null;

        $ballotData = ($election && !$existingParticipation)
            ? $ballotService->eligiblePositionsAndCandidates($election->election_id, $student->institute_name)
            : ['positions' => [], 'candidates_by_position' => []];

        $receipt = session('ballot_receipt');
        if ($receipt && (int)($receipt['election_id'] ?? 0) !== $electionId) {
            $receipt = null;
        }

        return view('student.ballot', [
            'student' => $student,
            'elections' => $elections,
            'election' => $election,
            'electionId' => $electionId,
            'electionStatus' => $electionStatus,
            'existingParticipation' => $existingParticipation,
            'positions' => $ballotData['positions'],
            'candidatesByPosition' => $ballotData['candidates_by_position'],
            'errorNotice' => $errorNotice,
            'receipt' => $receipt,
        ]);
    }

    public function cast(Request $request, BallotService $ballotService): RedirectResponse
    {
        $student = Auth::guard('student')->user();
        $electionId = (int)$request->input('election_id', 0);

        $result = $ballotService->castBallot($student, $electionId, $request->input('vote'));

        if ($result['ok']) {
            return redirect()
                ->route('student.ballot', ['election_id' => $electionId])
                ->with('ballot_receipt', $result);
        }

        return redirect()
            ->route('student.ballot', ['election_id' => $electionId])
            ->withErrors(['ballot' => $result['error']]);
    }
}
