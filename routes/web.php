<?php

use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BallotRecordController;
use App\Http\Controllers\Admin\CandidateController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ElectionController;
use App\Http\Controllers\Admin\InstituteController;
use App\Http\Controllers\Admin\PartyController;
use App\Http\Controllers\Admin\PendingRequestController;
use App\Http\Controllers\Admin\PositionController;
use App\Http\Controllers\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\Admin\TallyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\StaffAdminAuthController;
use App\Http\Controllers\Auth\StudentAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ReceiptVerificationController;
use App\Http\Controllers\Student\BallotController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use Illuminate\Support\Facades\Route;

// Public & Auth (protected against automated HTTP floods via web-public limiter)
Route::middleware('throttle:web-public')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::get('/forgot-password', [HomeController::class, 'forgotPassword'])->name('password.help');
    Route::get('/student/login', [StudentAuthController::class, 'showLogin'])->name('student.login');
    Route::get('/student/signup', [StudentAuthController::class, 'showSignup'])->name('student.signup');
    Route::get('/staff/login', [StaffAdminAuthController::class, 'showLogin'])->name('staff.login');
});

Route::get('/verify-receipt', [ReceiptVerificationController::class, 'show'])
    ->middleware('throttle:receipt-verify')
    ->name('receipt.verify');
Route::post('/verify-receipt', [ReceiptVerificationController::class, 'check'])
    ->middleware('throttle:receipt-verify')
    ->name('receipt.verify.check');
Route::post('/student/login', [StudentAuthController::class, 'login'])
    ->middleware('throttle:student-login')
    ->name('student.login.post');
Route::post('/student/signup', [StudentAuthController::class, 'signup'])
    ->middleware('throttle:student-signup')
    ->name('student.signup.post');
Route::post('/student/logout', [StudentAuthController::class, 'logout'])->name('student.logout');

Route::post('/staff/login', [StaffAdminAuthController::class, 'login'])
    ->middleware('throttle:staff-login')
    ->name('staff.login.post');
Route::post('/staff/logout', [StaffAdminAuthController::class, 'logout'])->name('staff.logout');

// Student Portal
Route::middleware('student.auth')->prefix('student')->name('student.')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
    Route::get('/candidates', [StudentDashboardController::class, 'candidates'])->name('candidates');
    Route::get('/results', [StudentDashboardController::class, 'results'])->name('results');
    Route::get('/tally', [StudentDashboardController::class, 'tally'])->name('tally');

    Route::get('/ballot', [BallotController::class, 'show'])->name('ballot');
    Route::post('/ballot', [BallotController::class, 'cast'])
        ->middleware('throttle:ballot-cast')
        ->name('ballot.cast');

    Route::get('/account/password', [AccountPasswordController::class, 'showStudent'])->name('password.edit');
    Route::put('/account/password', [AccountPasswordController::class, 'updateStudent'])
        ->middleware('throttle:password-update')
        ->name('password.update');
});

// Admin & Staff Portal
Route::middleware(['role:admin,staff', 'throttle:admin-console'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/account/password', [AccountPasswordController::class, 'showOfficial'])->name('password.edit');
    Route::put('/account/password', [AccountPasswordController::class, 'updateOfficial'])
        ->middleware('throttle:password-update')
        ->name('password.update');

    // Students
    Route::get('/students', [AdminStudentController::class, 'index'])->name('students.index');
    Route::post('/students', [AdminStudentController::class, 'store'])->name('students.store');
    Route::post('/students/bulk-approve', [AdminStudentController::class, 'bulkApprove'])
        ->middleware('role:admin')
        ->name('students.bulk-approve');
    Route::post('/students/import', [AdminStudentController::class, 'importCsv'])
        ->middleware(['role:admin', 'throttle:admin-exports'])
        ->name('students.import');
    Route::get('/students/import-template', [AdminStudentController::class, 'importTemplate'])
        ->middleware('role:admin')
        ->name('students.import-template');
    Route::get('/students/import-excel-template', [AdminStudentController::class, 'importExcelTemplate'])
        ->middleware('role:admin')
        ->name('students.import-excel-template');
    Route::get('/students/{student}/edit', [AdminStudentController::class, 'edit'])->name('students.edit');
    Route::put('/students/{student}', [AdminStudentController::class, 'update'])->name('students.update');
    Route::post('/students/{student}/approve', [AdminStudentController::class, 'approve'])
        ->middleware('role:admin')
        ->name('students.approve');
    Route::delete('/students/{student}', [AdminStudentController::class, 'destroy'])->name('students.destroy');

    // Elections
    Route::get('/elections', [ElectionController::class, 'index'])->name('elections.index');
    Route::post('/elections', [ElectionController::class, 'store'])->name('elections.store');
    Route::get('/elections/{election}/edit', [ElectionController::class, 'edit'])->name('elections.edit');
    Route::put('/elections/{election}', [ElectionController::class, 'update'])->name('elections.update');
    Route::delete('/elections/{election}', [ElectionController::class, 'destroy'])->name('elections.destroy');
    Route::post('/elections/{election}/start', [ElectionController::class, 'startNow'])
        ->middleware('role:admin')
        ->name('elections.start');
    Route::post('/elections/{election}/end', [ElectionController::class, 'endNow'])
        ->middleware('role:admin')
        ->name('elections.end');
    Route::delete('/elections/{election}/force', [ElectionController::class, 'forceDestroy'])
        ->middleware('role:admin')
        ->name('elections.force');

    // Candidates
    Route::get('/candidates', [CandidateController::class, 'index'])->name('candidates.index');
    Route::post('/candidates', [CandidateController::class, 'store'])->name('candidates.store');
    Route::get('/candidates/{candidate}/edit', [CandidateController::class, 'edit'])->name('candidates.edit');
    Route::put('/candidates/{candidate}', [CandidateController::class, 'update'])->name('candidates.update');
    Route::post('/candidates/{candidate}/toggle-approval', [CandidateController::class, 'toggleApproval'])
        ->name('candidates.toggle');
    Route::delete('/candidates/{candidate}', [CandidateController::class, 'destroy'])->name('candidates.destroy');

    // Parties
    Route::get('/parties', [PartyController::class, 'index'])->name('parties.index');
    Route::post('/parties', [PartyController::class, 'store'])->name('parties.store');
    Route::get('/parties/{party}/edit', [PartyController::class, 'edit'])->name('parties.edit');
    Route::put('/parties/{party}', [PartyController::class, 'update'])->name('parties.update');
    Route::delete('/parties/{party}', [PartyController::class, 'destroy'])->name('parties.destroy');

    // Positions & Institutes
    Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
    Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
    Route::get('/positions/{position}/edit', [PositionController::class, 'edit'])->name('positions.edit');
    Route::put('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
    Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
    Route::get('/institutes', [InstituteController::class, 'index'])->name('institutes.index');

    // Ballots (anonymized) & Tally
    Route::get('/ballots', [BallotRecordController::class, 'index'])->name('ballots.index');
    Route::get('/ballots/export', [BallotRecordController::class, 'exportCsv'])
        ->middleware('throttle:admin-exports')
        ->name('ballots.export');
    Route::get('/tally', [TallyController::class, 'index'])->name('tally.index');
    Route::get('/tally/live', [TallyController::class, 'live'])
        ->middleware('throttle:tally-live')
        ->name('tally.live');

    // Admin-only: User Accounts, Pending Approvals & Audit Log
    Route::middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        Route::get('/requests', [PendingRequestController::class, 'index'])->name('requests.index');
        Route::post('/requests/{pendingRequest}/approve', [PendingRequestController::class, 'approve'])->name('requests.approve');
        Route::post('/requests/{pendingRequest}/reject', [PendingRequestController::class, 'reject'])->name('requests.reject');
        Route::post('/requests/bulk', [PendingRequestController::class, 'bulk'])->name('requests.bulk');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/audit-logs/export', [AuditLogController::class, 'exportCsv'])
            ->middleware('throttle:admin-exports')
            ->name('audit.export');
    });
});
