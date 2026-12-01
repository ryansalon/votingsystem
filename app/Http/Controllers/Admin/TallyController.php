<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Services\TallyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TallyController extends Controller
{
    public function index(Request $request, TallyService $tallyService): View
    {
        $elections = Election::query()->orderByDesc('start_at')->get();
        $electionId = (int)$request->query('election_id', 0);
        if ($electionId === 0 && $elections->isNotEmpty()) {
            $electionId = (int)$elections->first()->election_id;
        }

        $selected = $electionId > 0 ? Election::query()->find($electionId) : null;
        $turnoutOnly = $this->shouldSealForUser($selected);

        $tally = $tallyService->getElectionTally($electionId, $turnoutOnly);
        $election = $tally['election'];
        $electionStatus = $election?->computedStatus() ?? '';

        return view('admin.tally.index', compact('elections', 'electionId', 'tally', 'election', 'electionStatus'));
    }

    public function live(Request $request, TallyService $tallyService): JsonResponse
    {
        $electionId = (int)$request->query('election_id', 0);
        if ($electionId <= 0) {
            return response()->json(['success' => false, 'message' => 'Invalid election ID.'], 422);
        }

        $selected = Election::query()->find($electionId);
        if (!$selected) {
            return response()->json(['success' => false, 'message' => 'Election not found.'], 404);
        }

        $turnoutOnly = $this->shouldSealForUser($selected);
        $tally = $tallyService->getElectionTally($electionId, $turnoutOnly);

        return response()->json([
            'success' => true,
            'tallies_sealed' => (bool) ($tally['tallies_sealed'] ?? false),
            'total_votes' => $tally['total_votes'],
            'eligible_students' => $tally['eligible_students'],
            'voter_turnout' => $tally['voter_turnout'],
            'tally' => array_values($tally['vote_tally']),
            'recent_votes' => $tally['recent_votes'],
        ]);
    }

    private function shouldSealForUser(?Election $election): bool
    {
        $user = Auth::guard('web')->user();
        if (!$election || !$user || !$user->isStaff()) {
            return false;
        }
        return $election->computedStatus() === 'active' && !$election->show_live_tally;
    }
}
