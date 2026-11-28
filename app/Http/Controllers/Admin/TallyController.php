<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Services\TallyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        $tally = $tallyService->getElectionTally($electionId);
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

        $tally = $tallyService->getElectionTally($electionId);
        if (!$tally['election']) {
            return response()->json(['success' => false, 'message' => 'Election not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'total_votes' => $tally['total_votes'],
            'eligible_students' => $tally['eligible_students'],
            'voter_turnout' => $tally['voter_turnout'],
            'tally' => array_values($tally['vote_tally']),
            'recent_votes' => $tally['recent_votes'],
        ]);
    }
}
