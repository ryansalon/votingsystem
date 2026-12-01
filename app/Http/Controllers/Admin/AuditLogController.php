<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditService;
use App\Services\BallotService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $actionFilter = trim((string)$request->query('action', ''));
        $roleFilter = trim((string)$request->query('role', ''));
        $search = trim((string)$request->query('search', ''));

        $logs = AuditLog::query()
            ->when($actionFilter !== '', fn ($q) => $q->where('action', $actionFilter))
            ->when($roleFilter !== '', fn ($q) => $q->where('actor_role', $roleFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('actor_label', 'like', "%{$search}%")
                        ->orWhere('action', 'like', "%{$search}%")
                        ->orWhere('target_type', 'like', "%{$search}%")
                        ->orWhere('target_id', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $actions = AuditLog::query()->distinct()->orderBy('action')->pluck('action');

        return view('admin.audit.index', compact('logs', 'actions', 'actionFilter', 'roleFilter', 'search'));
    }

    public function exportCsv(Request $request, AuditService $audit): StreamedResponse
    {
        $filename = 'security_audit_log_' . now()->format('Y-m-d') . '.csv';
        $audit->log('audit.exported_csv', 'audit_logs', null, [], $request);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Log ID', 'Timestamp', 'Actor', 'Role', 'Action', 'Target Type', 'Target ID', 'Details', 'IP Digest']);

            AuditLog::query()
                ->orderByDesc('id')
                ->chunk(200, function ($rows) use ($out) {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            BallotService::csvSafeCell($row->id),
                            BallotService::csvSafeCell($row->created_at?->format('Y-m-d H:i:s')),
                            BallotService::csvSafeCell($row->actor_label ?? ''),
                            BallotService::csvSafeCell($row->actor_role),
                            BallotService::csvSafeCell($row->action),
                            BallotService::csvSafeCell($row->target_type ?? ''),
                            BallotService::csvSafeCell($row->target_id ?? ''),
                            BallotService::csvSafeCell($row->meta_json ?? ''),
                            BallotService::csvSafeCell($row->ip_hash ? substr($row->ip_hash, 0, 16) : ''),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
