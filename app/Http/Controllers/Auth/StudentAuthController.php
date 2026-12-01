<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Models\Institute;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class StudentAuthController extends Controller
{
    private const DUMMY_BCRYPT_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('student')->check()) {
            return redirect()->route('student.dashboard');
        }

        $activeElections = Election::query()
            ->where('status', '!=', 'completed')
            ->where('start_at', '<=', now())
            ->where('end_at', '>=', now())
            ->orderBy('end_at')
            ->get();

        return view('auth.student-login', compact('activeElections'));
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ]);

        $studentId = trim($validated['student_id']);
        $key = 'student-login:' . strtolower($studentId) . '|' . $request->ip();
        $acctKey = 'student-login-acct:' . strtolower($studentId);
        $ipTripped = RateLimiter::tooManyAttempts($key, 5);
        $acctTripped = RateLimiter::tooManyAttempts($acctKey, 20);
        if ($ipTripped || $acctTripped) {
            $waitSec = max(
                $ipTripped ? RateLimiter::availableIn($key) : 0,
                $acctTripped ? RateLimiter::availableIn($acctKey) : 0
            );
            $mins = max(1, (int)ceil($waitSec / 60));
            return back()
                ->withInput(['student_id' => $studentId])
                ->with('auth_error_kind', 'throttle')
                ->withErrors(['student_id' => "Too many failed login attempts. Try again in {$mins} minute(s)."]);
        }

        $student = Student::query()->find($studentId);
        $passwordMatches = $student
            ? Hash::check($validated['password'], $student->password_hash)
            : Hash::check($validated['password'], self::DUMMY_BCRYPT_HASH) && false;

        if (!$student || !$passwordMatches) {
            RateLimiter::hit($key, 600);
            RateLimiter::hit($acctKey, 900);
            return back()
                ->withInput(['student_id' => $studentId])
                ->with('auth_error_kind', 'credentials')
                ->withErrors(['student_id' => 'Invalid Student ID or password.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($acctKey);

        if ($student->status === 'pending') {
            return back()
                ->withInput(['student_id' => $studentId])
                ->with('auth_error_kind', 'status')
                ->withErrors(['student_id' => 'Your registration is pending administrator approval. Please check back later.']);
        }

        if ($student->status !== 'active') {
            return back()
                ->withInput(['student_id' => $studentId])
                ->with('auth_error_kind', 'status')
                ->withErrors(['student_id' => 'Your student account is inactive. Contact the CPSC CSG office for assistance.']);
        }

        // Clear any leftover official session on shared campus PCs before logging student in
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }
        Auth::guard('student')->login($student);
        $request->session()->regenerate();

        return redirect()->route('student.dashboard');
    }

    public function showSignup(): View|RedirectResponse
    {
        if (Auth::guard('student')->check()) {
            return redirect()->route('student.dashboard');
        }
        if (!config('voting.allow_student_signup', true)) {
            return redirect()->route('student.login')
                ->with('auth_error_kind', 'closed')
                ->withErrors(['student_id' => 'Student self-registration is currently closed by the CPSC CSG administrator.']);
        }

        $institutes = Institute::query()
            ->orderBy('institute_name')
            ->orderBy('program_name')
            ->get();

        $latestElection = Election::query()->orderByDesc('start_at')->first();
        $defaultSchoolYear = $latestElection?->school_year ?? (date('Y') . '-' . (date('Y') + 1));
        $defaultSemester = $latestElection?->semester ?? '1st';

        return view('auth.student-signup', compact('institutes', 'defaultSchoolYear', 'defaultSemester'));
    }

    public function signup(Request $request): RedirectResponse
    {
        if (!config('voting.allow_student_signup', true)) {
            return redirect()->route('student.login')
                ->with('auth_error_kind', 'closed')
                ->withErrors(['student_id' => 'Student self-registration is currently closed by the CPSC CSG administrator.']);
        }
        $validated = $request->validate([
            'student_id' => ['required', 'regex:/^\d{2}-\d{4}$/', 'unique:student,student_id'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'institute_program' => ['required', 'string'],
            'year_level' => ['required', 'integer', 'between:1,6'],
            'school_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', 'in:1st,2nd'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'student_id.regex' => 'Student ID must match the format ##-#### (for example, 25-0001).',
            'student_id.unique' => 'That Student ID is already registered.',
            'school_year.regex' => 'School year must match YYYY-YYYY (for example, 2026-2027).',
        ]);

        $parts = explode('|', $validated['institute_program'], 2);
        $instituteName = trim($parts[0] ?? '');
        $programName = trim($parts[1] ?? '');

        if ($instituteName === '' || $programName === '') {
            return back()->withInput()->withErrors(['institute_program' => 'Please select a valid institute and program.']);
        }

        if (
            Institute::query()->exists()
            && !Institute::query()
                ->where('institute_name', $instituteName)
                ->where('program_name', $programName)
                ->exists()
        ) {
            return back()->withInput()->withErrors(['institute_program' => 'Selected institute and program are not registered in the CPSC catalog.']);
        }

        Student::query()->create([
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
            'status' => 'pending',
        ]);

        return redirect()->route('student.login')
            ->with('status', 'Registration submitted. Your account is pending administrator approval before you can log in and vote.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('student')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('student.login')->with('status', 'You have been signed out.');
    }
}
