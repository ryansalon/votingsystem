<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Services\AuditService;
use App\Services\BallotService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BallotRecordController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string)$request->query('search', ''));

        // Split-ledger ballot secrecy: ballot table holds no student_id at all
        $ballots = Ballot::query()
            ->join('election', 'ballot.election_id', '=', 'election.election_id')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('election.name', 'like', "%{$search}%")
                        ->orWhere('ballot.receipt_code', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('ballot.submitted_at')
            ->orderByDesc('ballot.ballot_id')
            ->select([
                'ballot.ballot_id',
                'ballot.receipt_code',
                'ballot.submitted_at',
                'ballot.signature_hash',
                'election.name as election_name',
            ])
            ->paginate(15)
            ->withQueryString();

        return view('admin.ballots.index', compact('ballots', 'search'));
    }

    public function exportCsv(Request $request, AuditService $audit): StreamedResponse
    {
        $search = trim((string)$request->query('search', ''));
        $filename = 'ballot_records_' . now()->format('Y-m-d') . '.csv';
        $audit->log('ballots.exported_csv', 'ballot', null, ['search' => $search], $request);

        return response()->streamDownload(function () use ($search) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Ballot ID', 'Receipt Code', 'Election Name', 'Batch Window', 'Verification Digest']);

            Ballot::query()
                ->join('election', 'ballot.election_id', '=', 'election.election_id')
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('election.name', 'like', "%{$search}%")
                            ->orWhere('ballot.receipt_code', 'like', "%{$search}%");
                    });
                })
                ->orderByDesc('ballot.submitted_at')
                ->orderByDesc('ballot.ballot_id')
                ->select([
                    'ballot.ballot_id',
                    'ballot.receipt_code',
                    'election.name as election_name',
                    'ballot.submitted_at',
                    'ballot.signature_hash',
                ])
                ->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            BallotService::csvSafeCell($row->ballot_id),
                            BallotService::csvSafeCell($row->receipt_code ?? ''),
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
