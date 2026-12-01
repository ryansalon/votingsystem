<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PendingRequest;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PendingRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string)$request->query('status', 'pending');
        $type = (string)$request->query('type', '');
        $search = trim((string)$request->query('search', ''));

        $requests = PendingRequest::query()
            ->with(['requester', 'approver'])
            ->when($status === 'pending', fn ($q) => $q->where('status', 'pending'))
            ->when($status === 'processed', fn ($q) => $q->whereIn('status', ['approved', 'rejected']))
            ->when($type !== '', fn ($q) => $q->where('action_type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('target_table', 'like', "%{$search}%")
                        ->orWhere('target_id', 'like', "%{$search}%")
                        ->orWhere('request_data', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $pendingCount = PendingRequest::query()->where('status', 'pending')->count();
        $processedCount = PendingRequest::query()->whereIn('status', ['approved', 'rejected'])->count();

        return view('admin.requests.index', compact('requests', 'status', 'type', 'search', 'pendingCount', 'processedCount'));
    }

    public function approve(Request $request, PendingRequest $pendingRequest, ApprovalService $approvalService, \App\Services\AuditService $audit): RedirectResponse
    {
        $res = $approvalService->approveRequest($pendingRequest->id, (int)Auth::guard('web')->id());
        if ($res['ok']) {
            \Illuminate\Support\Facades\Cache::forget('admin:sidebar_counts');
            \Illuminate\Support\Facades\Cache::forget('admin:dashboard_stats');
            $audit->log('request.approved', 'pending_requests', $pendingRequest->id, ['table' => $pendingRequest->target_table, 'action' => $pendingRequest->action_type], $request);
            return back()->with('status', $res['message']);
        }
        return back()->withErrors(['request' => $res['error']]);
    }

    public function reject(Request $request, PendingRequest $pendingRequest, ApprovalService $approvalService, \App\Services\AuditService $audit): RedirectResponse
    {
        $res = $approvalService->rejectRequest($pendingRequest->id, (int)Auth::guard('web')->id());
        if ($res['ok']) {
            \Illuminate\Support\Facades\Cache::forget('admin:sidebar_counts');
            \Illuminate\Support\Facades\Cache::forget('admin:dashboard_stats');
            $audit->log('request.rejected', 'pending_requests', $pendingRequest->id, ['table' => $pendingRequest->target_table], $request);
            return back()->with('status', $res['message']);
        }
        return back()->withErrors(['request' => $res['error']]);
    }

    public function bulk(Request $request, ApprovalService $approvalService, \App\Services\AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $adminId = (int)Auth::guard('web')->id();
        $ok = 0;
        $processedIds = [];
        $errors = [];

        foreach ($validated['ids'] as $id) {
            $res = $validated['action'] === 'approve'
                ? $approvalService->approveRequest((int)$id, $adminId)
                : $approvalService->rejectRequest((int)$id, $adminId);
            if ($res['ok']) {
                $ok++;
                $processedIds[] = (int)$id;
            } else {
                $errors[] = "#{$id}: {$res['error']}";
            }
        }

        $redirect = back();
        if ($ok > 0) {
            \Illuminate\Support\Facades\Cache::forget('admin:sidebar_counts');
            \Illuminate\Support\Facades\Cache::forget('admin:dashboard_stats');
            $audit->log('request.bulk_' . $validated['action'], 'pending_requests', null, [
                'count' => $ok,
                'ids' => $processedIds,
            ], $request);
            $redirect = $redirect->with('status', "{$ok} request(s) processed.");
        }
        if (!empty($errors)) {
            $redirect = $redirect->withErrors(['request' => implode(' | ', $errors)]);
        }
        return $redirect;
    }
}
