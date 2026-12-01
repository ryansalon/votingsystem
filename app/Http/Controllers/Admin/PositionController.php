<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Position;
use App\Models\Vote;
use App\Services\ApprovalService;
use App\Services\AuditService;
use App\Services\BallotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PositionController extends Controller
{
    public function index(): View
    {
        $positions = Position::query()
            ->with(['candidates.student', 'candidates.party', 'candidates.election'])
            ->orderBy('sort_order')
            ->orderBy('position_name')
            ->get();

        $nextSortOrder = ((int) Position::query()->max('sort_order')) + 1;

        return view('admin.positions.index', compact('positions', 'nextSortOrder'));
    }

    public function store(Request $request, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'position_name' => ['required', 'string', 'min:2', 'max:100', 'unique:positions,position_name'],
            'description' => ['nullable', 'string', 'max:500'],
            'seats' => ['required', 'integer', 'between:1,20'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
        ]);

        $data = [
            'position_name' => trim($validated['position_name']),
            'description' => trim((string) ($validated['description'] ?? '')),
            'seats' => (int) $validated['seats'],
            'sort_order' => (int) $validated['sort_order'],
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'positions', null, $data, $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.positions.index')->with('status', 'Position creation request submitted for administrator approval.');
        }

        $pos = Position::query()->create($data);
        BallotService::forgetBallotCache();
        Cache::forget('admin:dashboard_stats');
        $audit->log('position.created', 'positions', $pos->position_id, ['name' => $pos->position_name], $request);

        return redirect()->route('admin.positions.index')->with('status', "Position '{$pos->position_name}' added successfully.");
    }

    public function edit(Position $position): View
    {
        return view('admin.positions.edit', compact('position'));
    }

    public function update(Request $request, Position $position, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'position_name' => ['required', 'string', 'min:2', 'max:100', 'unique:positions,position_name,' . $position->position_id . ',position_id'],
            'description' => ['nullable', 'string', 'max:500'],
            'seats' => ['required', 'integer', 'between:1,20'],
            'sort_order' => ['required', 'integer', 'between:0,999'],
        ]);

        $data = [
            'position_name' => trim($validated['position_name']),
            'description' => trim((string) ($validated['description'] ?? '')),
            'seats' => (int) $validated['seats'],
            'sort_order' => (int) $validated['sort_order'],
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'positions', $position->position_id, $data, $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.positions.index')->with('status', 'Position update request submitted for administrator approval.');
        }

        $position->update($data);
        BallotService::forgetBallotCache();
        Cache::forget('admin:dashboard_stats');
        $audit->log('position.updated', 'positions', $position->position_id, ['name' => $position->position_name], $request);

        return redirect()->route('admin.positions.index')->with('status', "Position '{$position->position_name}' updated successfully.");
    }

    public function destroy(Request $request, Position $position, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        if (
            Candidate::query()->where('position_id', $position->position_id)->exists()
            || Vote::query()->where('position_id', $position->position_id)->exists()
        ) {
            return back()->withErrors([
                'position' => "Cannot delete '{$position->position_name}' while candidates or cast votes are linked to it.",
            ]);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'positions', $position->position_id, ['position_name' => $position->position_name], $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.positions.index')->with('status', 'Position deletion request submitted for administrator approval.');
        }

        $pid = $position->position_id;
        $pname = $position->position_name;
        $position->delete();
        BallotService::forgetBallotCache();
        Cache::forget('admin:dashboard_stats');
        $audit->log('position.deleted', 'positions', $pid, ['name' => $pname], $request);

        return redirect()->route('admin.positions.index')->with('status', "Position '{$pname}' deleted.");
    }
}
