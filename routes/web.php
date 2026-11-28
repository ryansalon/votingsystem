<?php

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
use App\Http\Controllers\Student\BallotController;
use App\Http\Controllers\Student\DashboardController as StudentDashboardController;
use Illuminate\Support\Facades\Route;

// Public & Auth
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/forgot-password', [HomeController::class, 'forgotPassword'])->name('password.help');

Route::get('/student/login', [StudentAuthController::class, 'showLogin'])->name('student.login');
Route::post('/student/login', [StudentAuthController::class, 'login'])->name('student.login.post');
Route::get('/student/signup', [StudentAuthController::class, 'showSignup'])->name('student.signup');
Route::post('/student/signup', [StudentAuthController::class, 'signup'])->name('student.signup.post');
Route::post('/student/logout', [StudentAuthController::class, 'logout'])->name('student.logout');

Route::get('/staff/login', [StaffAdminAuthController::class, 'showLogin'])->name('staff.login');
Route::post('/staff/login', [StaffAdminAuthController::class, 'login'])->name('staff.login.post');
Route::post('/staff/logout', [StaffAdminAuthController::class, 'logout'])->name('staff.logout');

// Student Portal
Route::middleware('student.auth')->prefix('student')->name('student.')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');
    Route::get('/candidates', [StudentDashboardController::class, 'candidates'])->name('candidates');
    Route::get('/results', [StudentDashboardController::class, 'results'])->name('results');
    Route::get('/tally', [StudentDashboardController::class, 'tally'])->name('tally');

    Route::get('/ballot', [BallotController::class, 'show'])->name('ballot');
    Route::post('/ballot', [BallotController::class, 'cast'])->name('ballot.cast');
});

// Admin & Staff Portal
Route::middleware('role:admin,staff')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Students
    Route::get('/students', [AdminStudentController::class, 'index'])->name('students.index');
    Route::post('/students', [AdminStudentController::class, 'store'])->name('students.store');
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
    Route::get('/institutes', [InstituteController::class, 'index'])->name('institutes.index');

    // Ballots (anonymized) & Tally
    Route::get('/ballots', [BallotRecordController::class, 'index'])->name('ballots.index');
    Route::get('/ballots/export', [BallotRecordController::class, 'exportCsv'])->name('ballots.export');
    Route::get('/tally', [TallyController::class, 'index'])->name('tally.index');
    Route::get('/tally/live', [TallyController::class, 'live'])->name('tally.live');

    // Admin-only: User Accounts & Pending Approvals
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
    });
});
