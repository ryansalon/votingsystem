<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Party;
use App\Models\Position;
use App\Models\Student;
use App\Models\Vote;
use App\Services\ApprovalService;
use App\Services\AuditService;
use App\Services\BallotService;
use App\Services\TallyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class CandidateController extends Controller
{
    public function index(): View
    {
        $candidates = Candidate::query()
            ->with(['student', 'position', 'party', 'election'])
            ->orderByDesc('candidate_id')
            ->get();

        $students = Student::query()->orderBy('last_name')->orderBy('first_name')->get();
        $positions = Position::query()->orderBy('sort_order')->orderBy('position_name')->get();
        $parties = Party::query()->orderBy('party_name')->get();
        $elections = Election::query()->orderByDesc('start_at')->get();

        return view('admin.candidates.index', compact('candidates', 'students', 'positions', 'parties', 'elections'));
    }

    public function store(Request $request, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $validated = $this->validateCandidate($request);
        if ($err = $this->checkBusinessRules($validated)) {
            return back()->withInput()->withErrors(['student_id' => $err]);
        }

        $photoUrl = $request->hasFile('photo')
            ? $this->storePhoto($request->file('photo'))
            : 'uploads/default.png';

        $data = [
            'student_id' => $validated['student_id'],
            'position_id' => (int)$validated['position_id'],
            'party_id' => !empty($validated['party_id']) ? (int)$validated['party_id'] : null,
            'election_id' => (int)$validated['election_id'],
            'platform_text' => $validated['platform_text'],
            'photo_url' => $photoUrl,
            'approved' => $request->boolean('approved') ? 1 : 0,
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'candidate', null, $data, $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate promotion request submitted for administrator approval.');
        }

        $cand = Candidate::query()->create($data);
        BallotService::forgetBallotCache($cand->election_id);
        TallyService::forgetCache($cand->election_id);
        Cache::forget('admin:dashboard_stats');
        $audit->log('candidate.created', 'candidate', $cand->candidate_id, ['student_id' => $cand->student_id, 'election_id' => $cand->election_id], $request);

        return redirect()->route('admin.candidates.index')->with('status', 'Candidate added successfully.');
    }

    public function edit(Candidate $candidate): View
    {
        $students = Student::query()->orderBy('last_name')->orderBy('first_name')->get();
        $positions = Position::query()->orderBy('sort_order')->orderBy('position_name')->get();
        $parties = Party::query()->orderBy('party_name')->get();
        $elections = Election::query()->orderByDesc('start_at')->get();

        return view('admin.candidates.edit', compact('candidate', 'students', 'positions', 'parties', 'elections'));
    }

    public function update(Request $request, Candidate $candidate, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $validated = $this->validateCandidate($request);

        $hasVotesOrBallots = Vote::query()->where('candidate_id', $candidate->candidate_id)->exists()
            || Ballot::query()->where('election_id', $candidate->election_id)->exists();
        if ($hasVotesOrBallots) {
            $structuralChanged = $validated['student_id'] !== $candidate->student_id
                || (int) $validated['position_id'] !== (int) $candidate->position_id
                || (int) $validated['election_id'] !== (int) $candidate->election_id
                || ((bool) $candidate->approved && !$request->boolean('approved'));
            if ($structuralChanged) {
                return back()->withInput()->withErrors([
                    'candidate' => 'Cannot change candidate student, position, election, or revoke approval once ballots have been cast.',
                ]);
            }
        }

        if ($err = $this->checkBusinessRules($validated, $candidate->candidate_id)) {
            return back()->withInput()->withErrors(['student_id' => $err]);
        }

        $oldPhoto = $candidate->photo_url;
        $photoUrl = $request->hasFile('photo')
            ? $this->storePhoto($request->file('photo'))
            : ($oldPhoto ?: 'uploads/default.png');

        $data = [
            'student_id' => $validated['student_id'],
            'position_id' => (int)$validated['position_id'],
            'party_id' => !empty($validated['party_id']) ? (int)$validated['party_id'] : null,
            'election_id' => (int)$validated['election_id'],
            'platform_text' => $validated['platform_text'],
            'photo_url' => $photoUrl,
            'approved' => $request->boolean('approved') ? 1 : 0,
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'candidate', $candidate->candidate_id, $data, $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate update request submitted for administrator approval.');
        }

        $oldElectionId = $candidate->election_id;
        $candidate->update($data);
        if ($request->hasFile('photo') && $oldPhoto && $oldPhoto !== $photoUrl) {
            $this->deletePhotoFile($oldPhoto);
        }
        BallotService::forgetBallotCache($oldElectionId);
        BallotService::forgetBallotCache($candidate->election_id);
        TallyService::forgetCache($oldElectionId);
        TallyService::forgetCache($candidate->election_id);
        $audit->log('candidate.updated', 'candidate', $candidate->candidate_id, ['election_id' => $candidate->election_id], $request);

        return redirect()->route('admin.candidates.index')->with('status', 'Candidate updated successfully.');
    }

    public function toggleApproval(Request $request, Candidate $candidate, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        if (
            Vote::query()->where('candidate_id', $candidate->candidate_id)->exists()
            || Ballot::query()->where('election_id', $candidate->election_id)->exists()
        ) {
            return back()->withErrors([
                'candidate' => 'Cannot change candidate approval once ballots have been cast in this election.',
            ]);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'candidate', $candidate->candidate_id, ['toggle_approval' => true], $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate approval toggle submitted for administrator approval.');
        }

        $candidate->update(['approved' => !$candidate->approved]);
        BallotService::forgetBallotCache($candidate->election_id);
        TallyService::forgetCache($candidate->election_id);
        $audit->log('candidate.approval_toggled', 'candidate', $candidate->candidate_id, ['approved' => (bool)$candidate->approved], $request);

        return redirect()->route('admin.candidates.index')->with('status', 'Candidate approval status updated.');
    }

    public function destroy(Request $request, Candidate $candidate, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        if (
            Vote::query()->where('candidate_id', $candidate->candidate_id)->exists()
            || Ballot::query()->where('election_id', $candidate->election_id)->exists()
        ) {
            return back()->withErrors([
                'candidate' => 'Cannot delete a candidate once ballots have been cast in this election.',
            ]);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'candidate', $candidate->candidate_id, [], $user->user_id);
            Cache::forget('admin:sidebar_counts');
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate deletion request submitted for administrator approval.');
        }

        $cid = $candidate->candidate_id;
        $eid = $candidate->election_id;
        $photo = $candidate->photo_url;
        $candidate->delete();
        if ($photo) {
            $this->deletePhotoFile($photo);
        }
        BallotService::forgetBallotCache($eid);
        TallyService::forgetCache($eid);
        Cache::forget('admin:dashboard_stats');
        $audit->log('candidate.deleted', 'candidate', $cid, ['election_id' => $eid], $request);

        return redirect()->route('admin.candidates.index')->with('status', 'Candidate deleted.');
    }

    private function validateCandidate(Request $request): array
    {
        return $request->validate([
            'student_id' => ['required', 'exists:student,student_id'],
            'position_id' => ['required', 'exists:positions,position_id'],
            'party_id' => ['nullable', 'exists:party,party_id'],
            'election_id' => ['required', 'exists:election,election_id'],
            'platform_text' => ['required', 'string'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);
    }

    private function checkBusinessRules(array $validated, ?int $excludeCandidateId = null): ?string
    {
        $dupStudent = Candidate::query()
            ->where('student_id', $validated['student_id'])
            ->where('election_id', $validated['election_id'])
            ->when($excludeCandidateId, fn ($q) => $q->where('candidate_id', '!=', $excludeCandidateId))
            ->exists();
        if ($dupStudent) {
            return 'This student is already a candidate in the selected election.';
        }

        $student = Student::query()->where('student_id', $validated['student_id'])->first(['school_year', 'semester', 'status', 'institute_name']);
        $election = Election::query()->where('election_id', $validated['election_id'])->first(['school_year', 'semester']);
        if (!$student || !$election || $student->school_year !== $election->school_year || $student->semester !== $election->semester) {
            return 'Term mismatch: student school year and semester must match the selected election.';
        }
        if ($student->status !== 'active') {
            return 'Only active students may be promoted as candidates.';
        }

        if (!empty($validated['party_id'])) {
            $position = Position::query()->find($validated['position_id']);
            $isInstitutePos = $position && in_array(
                strtolower(trim((string) $position->position_name)),
                BallotService::INSTITUTE_POSITIONS,
                true
            );

            $dupParty = Candidate::query()
                ->where('candidate.party_id', $validated['party_id'])
                ->where('candidate.position_id', $validated['position_id'])
                ->where('candidate.election_id', $validated['election_id'])
                ->when($excludeCandidateId, fn ($q) => $q->where('candidate.candidate_id', '!=', $excludeCandidateId))
                ->when($isInstitutePos, function ($q) use ($student) {
                    $q->join('student', 'candidate.student_id', '=', 'student.student_id')
                        ->where('student.institute_name', $student->institute_name);
                })
                ->exists();
            if ($dupParty) {
                return $isInstitutePos
                    ? "This party already has a candidate for {$position->position_name} in {$student->institute_name} for the selected election."
                    : 'This party already has a candidate for that position in the selected election.';
            }
        }

        return null;
    }

    private function storePhoto(UploadedFile $file): string
    {
        $ext = strtolower($file->guessExtension() ?: 'png');
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = in_array($ext, $allowed, true) ? $ext : 'png';
        $filename = 'cand_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dir = public_path('uploads');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file->move($dir, $filename);
        return 'uploads/' . $filename;
    }

    private function deletePhotoFile(string $photoUrl): void
    {
        $clean = ltrim(str_replace('\\', '/', $photoUrl), '/');
        if ($clean === '' || $clean === 'uploads/default.png' || !str_starts_with($clean, 'uploads/cand_')) {
            return;
        }
        $full = public_path($clean);
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
