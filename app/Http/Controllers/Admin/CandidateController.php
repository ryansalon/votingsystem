<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Party;
use App\Models\Position;
use App\Models\Student;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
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

    public function store(Request $request, ApprovalService $approvalService): RedirectResponse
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
            'party_id' => (int)$validated['party_id'],
            'election_id' => (int)$validated['election_id'],
            'platform_text' => $validated['platform_text'],
            'photo_url' => $photoUrl,
            'approved' => $request->boolean('approved') ? 1 : 0,
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'candidate', null, $data, $user->user_id);
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate promotion request submitted for administrator approval.');
        }

        Candidate::query()->create($data);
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

    public function update(Request $request, Candidate $candidate, ApprovalService $approvalService): RedirectResponse
    {
        $validated = $this->validateCandidate($request);
        if ($err = $this->checkBusinessRules($validated, $candidate->candidate_id)) {
            return back()->withInput()->withErrors(['student_id' => $err]);
        }

        $photoUrl = $request->hasFile('photo')
            ? $this->storePhoto($request->file('photo'))
            : ($candidate->photo_url ?: 'uploads/default.png');

        $data = [
            'student_id' => $validated['student_id'],
            'position_id' => (int)$validated['position_id'],
            'party_id' => (int)$validated['party_id'],
            'election_id' => (int)$validated['election_id'],
            'platform_text' => $validated['platform_text'],
            'photo_url' => $photoUrl,
            'approved' => $request->boolean('approved') ? 1 : 0,
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'candidate', $candidate->candidate_id, $data, $user->user_id);
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate update request submitted for administrator approval.');
        }

        $candidate->update($data);
        return redirect()->route('admin.candidates.index')->with('status', 'Candidate updated successfully.');
    }

    public function toggleApproval(Candidate $candidate, ApprovalService $approvalService): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'candidate', $candidate->candidate_id, ['toggle_approval' => true], $user->user_id);
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate approval toggle submitted for administrator approval.');
        }

        $candidate->update(['approved' => !$candidate->approved]);
        return redirect()->route('admin.candidates.index')->with('status', 'Candidate approval status updated.');
    }

    public function destroy(Candidate $candidate, ApprovalService $approvalService): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'candidate', $candidate->candidate_id, [], $user->user_id);
            return redirect()->route('admin.candidates.index')->with('status', 'Candidate deletion request submitted for administrator approval.');
        }

        $candidate->delete();
        return redirect()->route('admin.candidates.index')->with('status', 'Candidate deleted.');
    }

    private function validateCandidate(Request $request): array
    {
        return $request->validate([
            'student_id' => ['required', 'exists:student,student_id'],
            'position_id' => ['required', 'exists:positions,position_id'],
            'party_id' => ['required', 'exists:party,party_id'],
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

        $studentSy = (string)Student::query()->where('student_id', $validated['student_id'])->value('school_year');
        $electionSy = (string)Election::query()->where('election_id', $validated['election_id'])->value('school_year');
        if ($studentSy !== $electionSy) {
            return "School year mismatch: student is in {$studentSy} while the election is for {$electionSy}.";
        }

        $dupParty = Candidate::query()
            ->where('party_id', $validated['party_id'])
            ->where('position_id', $validated['position_id'])
            ->where('election_id', $validated['election_id'])
            ->when($excludeCandidateId, fn ($q) => $q->where('candidate_id', '!=', $excludeCandidateId))
            ->exists();
        if ($dupParty) {
            return 'This party already has a candidate for that position in the selected election.';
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
}
