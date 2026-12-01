<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Institute;
use App\Models\PendingRequest;
use App\Models\Student;
use App\Models\Vote;
use App\Models\VoterParticipation;
use App\Services\ApprovalService;
use App\Services\AuditService;
use App\Services\RegistrarSpreadsheetService;
use App\Services\RegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use RuntimeException;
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
        $instituteName = trim($instituteName);
        $programName = trim($programName);
        if (!$this->isValidInstituteProgram($instituteName, $programName)) {
            return back()->withInput()->withErrors(['institute_program' => 'Selected institute and program are not registered in the CPSC catalog.']);
        }
        $data = [
            'student_id' => $validated['student_id'],
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? '',
            'last_name' => $validated['last_name'],
            'institute_name' => $instituteName,
            'program_name' => $programName,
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
        $instituteName = trim($instituteName);
        $programName = trim($programName);
        if (!$this->isValidInstituteProgram($instituteName, $programName)) {
            return back()->withInput()->withErrors(['institute_program' => 'Selected institute and program are not registered in the CPSC catalog.']);
        }
        $data = [
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?? '',
            'last_name' => $validated['last_name'],
            'institute_name' => $instituteName,
            'program_name' => $programName,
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

    public function importCsv(
        Request $request,
        RegistrarSpreadsheetService $spreadsheet,
        AuditService $audit
    ): RedirectResponse {
        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'extensions:xlsx,csv,txt', 'max:10240'],
            'default_school_year' => ['nullable', 'regex:/^\d{4}-\d{4}$/'],
            'default_semester' => ['nullable', 'in:1st,2nd'],
            'default_password' => ['nullable', 'string', 'min:8', 'max:100'],
            'update_existing' => ['nullable', 'boolean'],
        ]);

        @set_time_limit(300);

        $file = $request->file('csv_file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === '') {
            $ext = strtolower((string) $file->extension());
        }

        try {
            $rows = $spreadsheet->parseRows($file->getRealPath(), $ext);
        } catch (RuntimeException $e) {
            return back()->withInput($request->except('csv_file'))->withErrors(['csv_file' => $e->getMessage()]);
        }

        if (empty($rows)) {
            return back()->withInput($request->except('csv_file'))->withErrors(['csv_file' => 'Uploaded spreadsheet is empty.']);
        }

        $header = array_shift($rows);
        $columns = array_map(fn ($h) => $spreadsheet->normalizeHeader((string) $h), $header);

        $defaultSchoolYear = trim((string) ($validated['default_school_year'] ?? ''));
        $defaultSemester = trim((string) ($validated['default_semester'] ?? ''));
        $defaultPassword = (string) ($validated['default_password'] ?? '');
        $updateExisting = $request->boolean('update_existing');

        $required = ['student_id', 'first_name', 'last_name', 'institute_name', 'program_name', 'year_level'];
        if ($defaultSchoolYear === '') {
            $required[] = 'school_year';
        }
        if ($defaultSemester === '') {
            $required[] = 'semester';
        }
        if ($defaultPassword === '') {
            $required[] = 'password';
        }

        $missing = array_diff($required, $columns);
        if (!empty($missing)) {
            return back()->withInput($request->except('csv_file'))->withErrors([
                'csv_file' => 'Spreadsheet missing required column(s): ' . implode(', ', $missing)
                    . '. You can also fill the Default Term / Default Password fields if those columns are omitted from the Registrar file.',
            ]);
        }

        $existingIds = Student::query()->pluck('student_id')->flip()->all();
        $canonicalInstitutes = [];
        foreach (Institute::query()->distinct()->pluck('institute_name') as $instName) {
            $canonicalInstitutes[strtolower(trim((string) $instName))] = (string) $instName;
        }

        $seenInFile = [];
        $toInsert = [];
        $toUpdate = [];
        $hashCache = [];
        $skipped = 0;
        $errors = [];
        $lineNum = 1;

        foreach ($rows as $row) {
            $lineNum++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($columns as $idx => $col) {
                if ($col !== '' && !isset($assoc[$col])) {
                    $assoc[$col] = trim((string) ($row[$idx] ?? ''));
                }
            }

            $sid = $assoc['student_id'] ?? '';
            if (!preg_match('/^\d{2}-\d{4}$/', $sid)) {
                $errors[] = "Row {$lineNum}: invalid Student ID '{$sid}' (expected ##-####).";
                continue;
            }
            if (isset($seenInFile[$sid])) {
                $skipped++;
                continue;
            }
            $seenInFile[$sid] = true;

            $alreadyExists = isset($existingIds[$sid]);
            if ($alreadyExists && !$updateExisting) {
                $skipped++;
                continue;
            }

            $firstName = $assoc['first_name'] ?? '';
            $lastName = $assoc['last_name'] ?? '';
            if ($firstName === '' || $lastName === '') {
                $errors[] = "Row {$lineNum} ({$sid}): missing first or last name.";
                continue;
            }

            $rawInstitute = $assoc['institute_name'] ?? '';
            $programName = $assoc['program_name'] ?? '';
            if ($rawInstitute === '' || $programName === '') {
                $errors[] = "Row {$lineNum} ({$sid}): missing institute or program.";
                continue;
            }
            if (!empty($canonicalInstitutes)) {
                $canonical = $canonicalInstitutes[strtolower($rawInstitute)] ?? null;
                if ($canonical === null) {
                    $errors[] = "Row {$lineNum} ({$sid}): unrecognized institute '{$rawInstitute}'. Must match a registered institute in the Institutes table.";
                    continue;
                }
                $instituteName = $canonical;
            } else {
                $instituteName = $rawInstitute;
            }

            $yearLevel = $spreadsheet->parseYearLevel($assoc['year_level'] ?? '');
            if ($yearLevel < 1 || $yearLevel > 6) {
                $errors[] = "Row {$lineNum} ({$sid}): year_level must be 1–6.";
                continue;
            }

            $schoolYear = ($assoc['school_year'] ?? '') !== '' ? $assoc['school_year'] : $defaultSchoolYear;
            if (!preg_match('/^\d{4}-\d{4}$/', $schoolYear)) {
                $errors[] = "Row {$lineNum} ({$sid}): school_year must match YYYY-YYYY.";
                continue;
            }

            $semesterRaw = ($assoc['semester'] ?? '') !== '' ? $assoc['semester'] : $defaultSemester;
            $semester = $spreadsheet->normalizeSemester($semesterRaw);
            if (!in_array($semester, ['1st', '2nd'], true)) {
                $errors[] = "Row {$lineNum} ({$sid}): semester must be '1st' or '2nd'.";
                continue;
            }

            if ($alreadyExists && $updateExisting) {
                $toUpdate[] = [
                    'student_id' => $sid,
                    'first_name' => $firstName,
                    'middle_name' => $assoc['middle_name'] ?? '',
                    'last_name' => $lastName,
                    'institute_name' => $instituteName,
                    'program_name' => $programName,
                    'year_level' => $yearLevel,
                    'school_year' => $schoolYear,
                    'semester' => $semester,
                    'status' => 'active',
                ];
                continue;
            }

            $rawPassword = ($assoc['password'] ?? '') !== '' ? $assoc['password'] : $defaultPassword;
            if (strlen($rawPassword) < 8) {
                $errors[] = "Row {$lineNum} ({$sid}): initial password must be at least 8 characters.";
                continue;
            }

            if (!isset($hashCache[$rawPassword])) {
                $hashCache[$rawPassword] = Hash::make($rawPassword);
            }

            $existingIds[$sid] = true;
            $toInsert[] = [
                'student_id' => $sid,
                'first_name' => $firstName,
                'middle_name' => $assoc['middle_name'] ?? '',
                'last_name' => $lastName,
                'institute_name' => $instituteName,
                'program_name' => $programName,
                'year_level' => $yearLevel,
                'school_year' => $schoolYear,
                'semester' => $semester,
                'password_hash' => $hashCache[$rawPassword],
                'status' => 'active',
                'created_at' => now(),
            ];
        }

        $imported = 0;
        $updatedCount = 0;
        if (!empty($toInsert) || !empty($toUpdate)) {
            DB::transaction(function () use ($toInsert, $toUpdate, &$imported, &$updatedCount): void {
                foreach (array_chunk($toInsert, 50) as $chunk) {
                    Student::query()->insert($chunk);
                    $imported += count($chunk);
                }
                foreach ($toUpdate as $u) {
                    $sid = $u['student_id'];
                    unset($u['student_id']);
                    $updatedCount += Student::query()->where('student_id', $sid)->update($u);
                }
            });
        }

        $this->clearCountCaches();
        $isExcel = $ext === 'xlsx';
        $audit->log($isExcel ? 'student.excel_imported' : 'student.csv_imported', 'student', null, [
            'format' => $isExcel ? 'xlsx' : 'csv',
            'imported' => $imported,
            'updated_verified' => $updatedCount,
            'skipped_duplicates' => $skipped,
            'error_rows' => count($errors),
        ], $request);

        $label = $isExcel ? 'Excel' : 'CSV';
        $summaryParts = ["{$imported} enrolled student(s) imported as active"];
        if ($updatedCount > 0) {
            $summaryParts[] = "{$updatedCount} existing student(s) re-verified for the semester";
        }
        $summaryParts[] = "{$skipped} duplicate(s) skipped";

        $redirect = redirect()->route('admin.students.index')
            ->with('status', "Registrar {$label} import complete: " . implode(', ', $summaryParts) . '.');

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

    public function importExcelTemplate(RegistrarSpreadsheetService $spreadsheet): Response
    {
        $sy = date('Y') . '-' . (date('Y') + 1);
        $sampleInstitute = Institute::query()->orderBy('institute_name')->first();
        $instName = $sampleInstitute?->institute_name ?? 'Institute of Engineering and Computer Studies';
        $progName = $sampleInstitute?->program_name ?? 'BS Information Technology';

        $binary = $spreadsheet->buildXlsxTemplate(
            ['student_id', 'first_name', 'middle_name', 'last_name', 'institute_name', 'program_name', 'year_level', 'school_year', 'semester', 'password'],
            [
                ['26-0001', 'Maria', 'L', 'Santos', $instName, $progName, '3', $sy, '1st', 'TempPass2026!'],
                ['26-0002', 'Juan', 'D', 'Dela Cruz', $instName, $progName, '2', $sy, '1st', 'TempPass2026!'],
            ]
        );

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="cpsc_registrar_students_template.xlsx"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function destroy(Request $request, Student $student, ApprovalService $approvalService, AuditService $audit): RedirectResponse
    {
        $candidateRows = Candidate::query()
            ->where('student_id', $student->student_id)
            ->get(['candidate_id', 'election_id']);

        $hasProtectedCandidate = $candidateRows->isNotEmpty() && (
            Vote::query()->whereIn('candidate_id', $candidateRows->pluck('candidate_id'))->exists()
            || Ballot::query()->whereIn('election_id', $candidateRows->pluck('election_id')->unique())->exists()
        );

        if (
            VoterParticipation::query()->where('student_id', $student->student_id)->exists()
            || $hasProtectedCandidate
        ) {
            return back()->withErrors([
                'student' => 'Cannot delete a student who has already voted or is a candidate in an election with cast ballots. Set their status to inactive instead.',
            ]);
        }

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

    private function isValidInstituteProgram(string $instituteName, string $programName): bool
    {
        if ($instituteName === '' || $programName === '') {
            return false;
        }
        if (!Institute::query()->exists()) {
            return true;
        }
        return Institute::query()
            ->where('institute_name', $instituteName)
            ->where('program_name', $programName)
            ->exists();
    }

    private function clearCountCaches(): void
    {
        Cache::forget('admin:sidebar_counts');
        Cache::forget('admin:dashboard_stats');
    }
}
