<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Services\BallotService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BallotRecordController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string)$request->query('search', ''));

        // Vote secrecy: never select or expose student_id on ballot records
        $ballots = Ballot::query()
            ->join('election', 'ballot.election_id', '=', 'election.election_id')
            ->when($search !== '', fn ($q) => $q->where('election.name', 'like', "%{$search}%"))
            ->orderByDesc('ballot.submitted_at')
            ->select([
                'ballot.ballot_id',
                'ballot.submitted_at',
                'ballot.signature_hash',
                'election.name as election_name',
            ])
            ->paginate(15)
            ->withQueryString();

        return view('admin.ballots.index', compact('ballots', 'search'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $search = trim((string)$request->query('search', ''));
        $filename = 'ballot_records_' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($search) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Ballot ID', 'Election Name', 'Date Submitted', 'Verification Digest']);

            Ballot::query()
                ->join('election', 'ballot.election_id', '=', 'election.election_id')
                ->when($search !== '', fn ($q) => $q->where('election.name', 'like', "%{$search}%"))
                ->orderByDesc('ballot.submitted_at')
                ->select(['ballot.ballot_id', 'election.name as election_name', 'ballot.submitted_at', 'ballot.signature_hash'])
                ->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            BallotService::csvSafeCell($row->ballot_id),
                            BallotService::csvSafeCell($row->election_name),
                            BallotService::csvSafeCell($row->submitted_at),
                            BallotService::csvSafeCell($row->signature_hash),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
