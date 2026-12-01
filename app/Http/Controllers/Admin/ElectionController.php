<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Vote;
use App\Models\VoterParticipation;
use App\Services\ApprovalService;
use App\Services\AuditService;
use App\Services\BallotService;
use App\Services\RegistryService;
use App\Services\TallyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ElectionController extends Controller
{
    public function index(): View
    {
        $elections = Election::query()
            ->with('creator')
            ->withCount(['candidates', 'ballots'])
            ->orderByDesc('start_at')
            ->get();

        $schoolYears = $this->schoolYearOptions();
        return view('admin.elections.index', compact('elections', 'schoolYears'));
    }

    public function store(Request $request, ApprovalService $approvalService, RegistryService $registry, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string'],
            'start_at' => ['required', 'date', 'after:now'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', 'in:1st,2nd'],
        ]);
        $validated['show_live_tally'] = $request->boolean('show_live_tally');

        if ($approvalService->hasOverlappingElection($validated['start_at'], $validated['end_at'])) {
            return back()->withInput()->withErrors(['start_at' => 'Another election already overlaps with the selected dates.']);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'election', null, array_merge($validated, ['status' => 'inactive']), $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.elections.index')->with('status', 'Election creation request submitted for administrator approval.');
        }

        $election = Election::query()->create(array_merge($validated, [
            'status' => 'inactive',
            'user_id' => $user->user_id,
        ]));
        $registry->ensureSnapshot($validated['school_year'], $validated['semester']);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.created', 'election', $election->election_id, ['name' => $election->name], $request);

        return redirect()->route('admin.elections.index')->with('status', 'Election created successfully.');
    }

    public function edit(Election $election): View
    {
        $schoolYears = $this->schoolYearOptions();
        return view('admin.elections.edit', compact('election', 'schoolYears'));
    }

    public function update(Request $request, Election $election, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', 'in:1st,2nd'],
        ]);
        $validated['show_live_tally'] = $request->boolean('show_live_tally');

        $hasBallots = Ballot::query()->where('election_id', $election->election_id)->exists();
        $statusNow = $election->computedStatus();
        if ($hasBallots || in_array($statusNow, ['active', 'completed'], true)) {
            if (
                $validated['school_year'] !== $election->school_year
                || $validated['semester'] !== $election->semester
            ) {
                return back()->withInput()->withErrors([
                    'school_year' => 'Cannot change school year or semester once an election is active, completed, or has cast ballots.',
                ]);
            }
            if ($statusNow === 'completed') {
                $newStart = \Illuminate\Support\Carbon::parse($validated['start_at']);
                $newEnd = \Illuminate\Support\Carbon::parse($validated['end_at']);
                if (!$newStart->equalTo($election->start_at) || !$newEnd->equalTo($election->end_at)) {
                    return back()->withInput()->withErrors([
                        'start_at' => 'Cannot modify the polling schedule of a completed election.',
                    ]);
                }
            }
        }

        if ($approvalService->hasOverlappingElection($validated['start_at'], $validated['end_at'], $election->election_id)) {
            return back()->withInput()->withErrors(['start_at' => 'Another election already overlaps with the selected dates.']);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'election', $election->election_id, $validated, $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.elections.index')->with('status', 'Election update request submitted for administrator approval.');
        }

        $election->update($validated);
        BallotService::forgetBallotCache($election->election_id);
        TallyService::forgetCache($election->election_id);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.updated', 'election', $election->election_id, ['name' => $election->name], $request);

        return redirect()->route('admin.elections.index')->with('status', 'Election updated successfully.');
    }

    public function destroy(Request $request, Election $election, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'election', $election->election_id, ['name' => $election->name], $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.elections.index')->with('status', 'Election deletion request submitted for administrator approval.');
        }

        $candCount = Candidate::query()->where('election_id', $election->election_id)->count();
        $ballotCount = Ballot::query()->where('election_id', $election->election_id)->count();

        if ($candCount > 0 || $ballotCount > 0) {
            return redirect()->route('admin.elections.index')
                ->with('force_delete_election', [
                    'id' => $election->election_id,
                    'name' => $election->name,
                    'candidates' => $candCount,
                    'ballots' => $ballotCount,
                ]);
        }

        $eid = $election->election_id;
        $ename = $election->name;
        $election->delete();
        BallotService::forgetBallotCache($eid);
        TallyService::forgetCache($eid);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.deleted', 'election', $eid, ['name' => $ename], $request);

        return redirect()->route('admin.elections.index')->with('status', 'Election deleted.');
    }

    public function forceDestroy(Request $request, Election $election, AuditService $audit): RedirectResponse
    {
        $eid = $election->election_id;
        $ename = $election->name;

        DB::transaction(function () use ($election, $eid): void {
            $ballotIds = Ballot::query()->where('election_id', $eid)->pluck('ballot_id');
            foreach ($ballotIds->chunk(500) as $chunk) {
                Vote::query()->whereIn('ballot_id', $chunk)->delete();
            }
            Ballot::query()->where('election_id', $eid)->delete();
            VoterParticipation::query()->where('election_id', $eid)->delete();
            Candidate::query()->where('election_id', $eid)->delete();
            $election->delete();
        });

        BallotService::forgetBallotCache($eid);
        TallyService::forgetCache($eid);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.force_deleted', 'election', $eid, ['name' => $ename], $request);

        return redirect()->route('admin.elections.index')->with('status', 'Election and all related ballots, votes, and candidates were permanently deleted.');
    }

    public function startNow(Request $request, Election $election, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $now = now();
        if ($now->gte($election->end_at)) {
            return back()->withErrors(['election' => 'Cannot start an election that has already ended.']);
        }
        if ($approvalService->hasOverlappingElection($now->format('Y-m-d H:i:s'), $election->end_at->format('Y-m-d H:i:s'), $election->election_id)) {
            return back()->withErrors(['election' => 'Starting now would overlap another election.']);
        }
        $election->update(['start_at' => $now, 'status' => 'active']);
        BallotService::forgetBallotCache($election->election_id);
        TallyService::forgetCache($election->election_id);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.started_early', 'election', $election->election_id, ['name' => $election->name], $request);

        return redirect()->route('admin.elections.index')->with('status', "Election '{$election->name}' is now active.");
    }

    public function endNow(Request $request, Election $election, AuditService $audit): RedirectResponse
    {
        $now = now();
        if ($now->lt($election->start_at)) {
            return back()->withErrors(['election' => 'Cannot end an election that has not started yet.']);
        }
        $election->update(['end_at' => $now, 'status' => 'completed']);
        BallotService::forgetBallotCache($election->election_id);
        TallyService::forgetCache($election->election_id);
        Cache::forget('admin:dashboard_stats');
        $audit->log('election.ended_early', 'election', $election->election_id, ['name' => $election->name], $request);

        return redirect()->route('admin.elections.index')->with('status', "Election '{$election->name}' has been closed.");
    }

    private function schoolYearOptions(): array
    {
        $year = (int)date('Y');
        $list = [];
        for ($i = -1; $i <= 3; $i++) {
            $y = $year + $i;
            $list[] = ($y - 1) . '-' . $y;
        }
        return $list;
    }
}
