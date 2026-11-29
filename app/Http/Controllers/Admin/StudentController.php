<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Institute;
use App\Models\PendingRequest;
use App\Models\Student;
use App\Services\ApprovalService;
use App\Services\AuditService;
use App\Services\RegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function store(Request $request, ApprovalService $approvalService, RegistryService $registry, AuditService $audit): RedirectResponse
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
            $this->clearCountCaches();
            return redirect()->route('admin.students.index')->with('status', 'Student addition request submitted for administrator approval.');
        }

        $student = Student::query()->create($data);
        if ($registry->electionExistsForTerm($student->school_year, $student->semester)) {
            $registry->appendStudent($student);
        }
        $this->clearCountCaches();
        $audit->log('student.created', 'student', $student->student_id, ['term' => "{$student->school_year} {$student->semester}"], $request);

        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} added.");
    }

    public function edit(Student $student): View
    {
        $institutes = Institute::query()->orderBy('institute_name')->orderBy('program_name')->get();
        return view('admin.students.edit', compact('student', 'institutes'));
    }

    public function update(Request $request, Student $student, ApprovalService $approvalService, AuditService $audit): RedirectResponse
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
            $this->clearCountCaches();
            return redirect()->route('admin.students.index')->with('status', 'Student update request submitted for administrator approval.');
        }

        $student->update($data);
        $this->clearCountCaches();
        $audit->log('student.updated', 'student', $student->student_id, ['status' => $data['status']], $request);

        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} updated.");
    }

    public function approve(Request $request, Student $student, AuditService $audit): RedirectResponse
    {
        $student->update(['status' => 'active']);
        $this->clearCountCaches();
        $audit->log('student.approved', 'student', $student->student_id, [], $request);

        return redirect()->route('admin.students.index')->with('status', "Student {$student->full_name} ({$student->student_id}) approved and activated.");
    }

    public function bulkApprove(Request $request, AuditService $audit): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['string', 'max:20'],
        ]);

        $count = Student::query()
            ->whereIn('student_id', $validated['student_ids'])
            ->where('status', 'pending')
            ->update(['status' => 'active']);

        $this->clearCountCaches();
        $audit->log('student.bulk_approved', 'student', null, ['count' => $count], $request);

        return redirect()->route('admin.students.index')
            ->with('status', "{$count} pending student account(s) approved and activated.");
    }

    public function importCsv(Request $request, AuditService $audit): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $path = $request->file('csv_file')->getRealPath();
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return back()->withErrors(['csv_file' => 'Unable to read the uploaded CSV file.']);
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'CSV file is empty.']);
        }

        // Normalize headers & strip UTF-8 BOM if present
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $columns = array_map(fn ($h) => strtolower(trim((string)$h)), $header);
        $required = ['student_id', 'first_name', 'last_name', 'institute_name', 'program_name', 'year_level', 'school_year', 'semester', 'password'];
        $missing = array_diff($required, $columns);
        if (!empty($missing)) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'CSV missing required column(s): ' . implode(', ', $missing)]);
        }

        $existingIds = Student::query()->pluck('student_id')->flip()->all();
        $toInsert = [];
        $skipped = 0;
        $errors = [];
        $lineNum = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $lineNum++;
            if (count(array_filter($row, fn ($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($columns as $idx => $col) {
                $assoc[$col] = trim((string)($row[$idx] ?? ''));
            }

            $sid = $assoc['student_id'] ?? '';
            if (!preg_match('/^\d{2}-\d{4}$/', $sid)) {
                $errors[] = "Line {$lineNum}: invalid Student ID '{$sid}' (expected ##-####).";
                continue;
            }
            if (isset($existingIds[$sid])) {
                $skipped++;
                continue;
            }
            if (($assoc['first_name'] ?? '') === '' || ($assoc['last_name'] ?? '') === '') {
                $errors[] = "Line {$lineNum} ({$sid}): missing first or last name.";
                continue;
            }
            if (($assoc['institute_name'] ?? '') === '' || ($assoc['program_name'] ?? '') === '') {
                $errors[] = "Line {$lineNum} ({$sid}): missing institute or program.";
                continue;
            }
            $yearLevel = (int)($assoc['year_level'] ?? 0);
            if ($yearLevel < 1 || $yearLevel > 6) {
                $errors[] = "Line {$lineNum} ({$sid}): year_level must be 1–6.";
                continue;
            }
            if (!preg_match('/^\d{4}-\d{4}$/', $assoc['school_year'] ?? '')) {
                $errors[] = "Line {$lineNum} ({$sid}): school_year must match YYYY-YYYY.";
                continue;
            }
            if (!in_array($assoc['semester'] ?? '', ['1st', '2nd'], true)) {
                $errors[] = "Line {$lineNum} ({$sid}): semester must be '1st' or '2nd'.";
                continue;
            }
            if (strlen($assoc['password'] ?? '') < 8) {
                $errors[] = "Line {$lineNum} ({$sid}): initial password must be at least 8 characters.";
                continue;
            }

            $existingIds[$sid] = true;
            $toInsert[] = [
                'student_id' => $sid,
                'first_name' => $assoc['first_name'],
                'middle_name' => $assoc['middle_name'] ?? '',
                'last_name' => $assoc['last_name'],
                'institute_name' => $assoc['institute_name'],
                'program_name' => $assoc['program_name'],
                'year_level' => $yearLevel,
                'school_year' => $assoc['school_year'],
                'semester' => $assoc['semester'],
                'password_hash' => Hash::make($assoc['password']),
                'status' => 'active',
                'created_at' => now(),
            ];
        }
        fclose($handle);

        $imported = 0;
        if (!empty($toInsert)) {
            DB::transaction(function () use ($toInsert, &$imported): void {
                foreach (array_chunk($toInsert, 100) as $chunk) {
                    Student::query()->insert($chunk);
                    $imported += count($chunk);
                }
            });
        }

        $this->clearCountCaches();
        $audit->log('student.csv_imported', 'student', null, [
            'imported' => $imported,
            'skipped_duplicates' => $skipped,
            'error_rows' => count($errors),
        ], $request);

        $redirect = redirect()->route('admin.students.index')
            ->with('status', "CSV import complete: {$imported} student(s) imported, {$skipped} duplicate(s) skipped.");

        if (!empty($errors)) {
            $preview = array_slice($errors, 0, 5);
            if (count($errors) > 5) {
                $preview[] = '...and ' . (count($errors) - 5) . ' more row error(s).';
            }
            $redirect = $redirect->withErrors(['csv_file' => implode(' ', $preview)]);
        }

        return $redirect;
    }

    public function importTemplate(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student_id', 'first_name', 'middle_name', 'last_name', 'institute_name', 'program_name', 'year_level', 'school_year', 'semester', 'password']);
            fputcsv($out, ['26-0001', 'Maria', 'L', 'Santos', 'Institute of Engineering and Computer Studies', 'BS Information Technology', '3', date('Y') . '-' . (date('Y') + 1), '1st', 'TempPass2026!']);
            fclose($out);
        }, 'cpsc_students_import_template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Request $request, Student $student, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        if ($user->isStaff()) {
            $approvalService->submitRequest('delete', 'student', $student->student_id, [
                'student_id' => $student->student_id,
                'full_name' => $student->full_name,
            ], $user->user_id);
            $this->clearCountCaches();
            return redirect()->route('admin.students.index')->with('status', 'Student deletion request submitted for administrator approval.');
        }

        $name = $student->full_name;
        $sid = $student->student_id;
        $student->delete();
        $this->clearCountCaches();
        $audit->log('student.deleted', 'student', $sid, ['name' => $name], $request);

        return redirect()->route('admin.students.index')->with('status', "Student {$name} deleted.");
    }

    private function clearCountCaches(): void
    {
        Cache::forget('admin:sidebar_counts');
        Cache::forget('admin:dashboard_stats');
    }
}
