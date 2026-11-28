<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Institute;
use App\Models\PendingRequest;
use App\Models\Student;
use App\Services\ApprovalService;
use App\Services\RegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string)$request->query('search', ''));
        $statusFilter = trim((string)$request->query('status', ''));
        $instituteFilter = trim((string)$request->query('institute', ''));
        $schoolYearFilter = trim((string)$request->query('school_year', ''));

        $students = Student::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('student_id', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('program_name', 'like', "%{$search}%");
                });
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($instituteFilter !== '', fn ($q) => $q->where('institute_name', $instituteFilter))
            ->when($schoolYearFilter !== '', fn ($q) => $q->where('school_year', $schoolYearFilter))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(20)
            ->withQueryString();

        $institutes = Institute::query()->orderBy('institute_name')->orderBy('program_name')->get();
        $uniqueInstitutes = $institutes->pluck('institute_name')->unique()->values();
        $schoolYears = Student::query()->distinct()->orderByDesc('school_year')->pluck('school_year');
        $pendingCount = Student::query()->where('status', 'pending')->count();
        $defaultSchoolYear = date('Y') . '-' . (date('Y') + 1);

        $user = Auth::guard('web')->user();
        $staffPendingIds = $user->isStaff()
            ? PendingRequest::query()
                ->where('target_table', 'student')
                ->where('status', 'pending')
                ->where('requested_by', $user->user_id)
                ->pluck('target_id')
                ->all()
            : [];

        return view('admin.students.index', compact(
            'students',
            'institutes',
            'uniqueInstitutes',
            'schoolYears',
            'pendingCount',
            'defaultSchoolYear',
            'staffPendingIds',
            'search',
            'statusFilter',
            'instituteFilter',
            'schoolYearFilter'
        ));
    }

    public function store(Request $request, ApprovalService $approvalService, RegistryService $registry): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'regex:/^\d{2}-\d{4}$/', 'unique:student,student_id'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'institute_program' => ['required', 'string'],
            'year_level' => ['required', 'integer', 'between:1,6'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', 'in:1st,2nd'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        [$instituteName, $programName] = array_pad(explode('|', $validated['institute_program'], 2), 2, '');
        $data = [
            'student_id' => $validated['student_id'],
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? '',
            'last_name' => $validated['last_name'],
            'institute_name' => trim($instituteName),
            'program_name' => trim($programName),
            'year_level' => $validated['year_level'],
            'school_year' => $validated['school_year'],
            'semester' => $validated['semester'],
            'password_hash' => Hash::make($validated['password']),
            'status' => 'active',
        ];

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('create', 'student', $data['student_id'], $data, $user->user_id);
            return redirect()->route('admin.students.index')->with('status', 'Student addition request submitted for administrator approval.');
        }

        $student = Student::query()->create($data);
        if ($registry->electionExistsForTerm($student->school_year, $student->semester)) {
            $registry->appendStudent($student);
        }

        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} added.");
    }

    public function edit(Student $student): View
    {
        $institutes = Institute::query()->orderBy('institute_name')->orderBy('program_name')->get();
        return view('admin.students.edit', compact('student', 'institutes'));
    }

    public function update(Request $request, Student $student, ApprovalService $approvalService): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'institute_program' => ['required', 'string'],
            'year_level' => ['required', 'integer', 'between:1,6'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', 'in:1st,2nd'],
            'status' => ['required', 'in:active,pending,inactive'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        [$instituteName, $programName] = array_pad(explode('|', $validated['institute_program'], 2), 2, '');
        $data = [
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? '',
            'last_name' => $validated['last_name'],
            'institute_name' => trim($instituteName),
            'program_name' => trim($programName),
            'year_level' => $validated['year_level'],
            'school_year' => $validated['school_year'],
            'semester' => $validated['semester'],
            'status' => $validated['status'],
        ];
        if (!empty($validated['password'])) {
            $data['password_hash'] = Hash::make($validated['password']);
        }

        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('update', 'student', $student->student_id, $data, $user->user_id);
            return redirect()->route('admin.students.index')->with('status', 'Student update request submitted for administrator approval.');
        }

        $student->update($data);
        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} updated.");
    }

    public function approve(Student $student): RedirectResponse
    {
        $student->update(['status' => 'active']);
        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} ({$student->student_id}) approved and activated.");
    }

    public function destroy(Student $student, ApprovalService $approvalService): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'student', $student->student_id, [
                'student_id' => $student->student_id,
                'full_name' => $student->full_name,
            ], $user->user_id);
            return redirect()->route('admin.students.index')->with('status', 'Student deletion request submitted for administrator approval.');
        }

        $name = $student->full_name;
        $student->delete();
        return redirect()->route('admin.students.index')->with('status', "Student {$name} deleted.");
    }
}
