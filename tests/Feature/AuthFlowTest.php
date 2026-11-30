<?php

namespace Tests\Feature;

use App\Models\Election;
use App\Models\Institute;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render_and_include_security_headers(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy'));

        $this->get('/student/login')->assertOk();
        $this->get('/student/signup')->assertOk();
        $this->get('/staff/login')->assertOk();
        $this->get('/forgot-password')->assertOk();
        $this->get('/forgot-password?role=staff')->assertOk();
    }

    public function test_student_signup_creates_pending_account_and_blocks_login_until_approved(): void
    {
        Institute::query()->create([
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
        ]);

        // Reject weak password (<8 chars)
        $this->post('/student/signup', [
            'student_id' => '25-0001',
            'first_name' => 'Ana',
            'middle_name' => 'M',
            'last_name' => 'Santos',
            'institute_program' => 'Institute of Engineering and Computer Studies|BS Information Technology',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        // Valid signup creates pending student
        $this->post('/student/signup', [
            'student_id' => '25-0001',
            'first_name' => 'Ana',
            'middle_name' => 'M',
            'last_name' => 'Santos',
            'institute_program' => 'Institute of Engineering and Computer Studies|BS Information Technology',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertRedirect(route('student.login'));

        $student = Student::query()->find('25-0001');
        $this->assertNotNull($student);
        $this->assertSame('pending', $student->status);

        // Pending student cannot log in
        $this->post('/student/login', [
            'student_id' => '25-0001',
            'password' => 'StrongPass123!',
        ])->assertSessionHasErrors('student_id');
        $this->assertGuest('student');

        // Admin approves student
        $admin = User::query()->create([
            'username' => 'admin1',
            'email' => 'admin1@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.students.approve', $student))
            ->assertRedirect(route('admin.students.index'));

        $this->assertSame('active', $student->fresh()->status);

        // Now student can log in and open dashboard
        $this->post('/student/login', [
            'student_id' => '25-0001',
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student->fresh(), 'student');
        $this->get(route('student.dashboard'))->assertOk();
    }

    public function test_student_and_staff_login_enforce_rate_limiting(): void
    {
        Student::query()->create([
            'student_id' => '25-0100',
            'first_name' => 'Luis',
            'last_name' => 'Reyes',
            'institute_name' => 'IECS',
            'program_name' => 'BSIT',
            'year_level' => 2,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('ValidPass123!'),
            'status' => 'active',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/student/login', [
                'student_id' => '25-0100',
                'password' => 'WrongPass!',
            ])->assertSessionHasErrors('student_id');
        }

        // 6th attempt is throttled even with correct password
        $this->post('/student/login', [
            'student_id' => '25-0100',
            'password' => 'ValidPass123!',
        ])->assertSessionHasErrors(['student_id' => 'Too many failed login attempts. Try again in 10 minute(s).']);
        $this->assertGuest('student');

        // Staff login rate limiting
        User::query()->create([
            'username' => 'staff_user',
            'email' => 'staff@cpsc.edu.ph',
            'password_hash' => Hash::make('StaffPass123!'),
            'role' => 'staff',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/staff/login', [
                'username' => 'staff_user',
                'password' => 'WrongPass!',
                'role' => 'staff',
            ])->assertSessionHasErrors('username');
        }

        $this->post('/staff/login', [
            'username' => 'staff_user',
            'password' => 'StaffPass123!',
            'role' => 'staff',
        ])->assertSessionHasErrors(['username' => 'Too many failed login attempts. Try again in 10 minute(s).']);
        $this->assertGuest('web');
    }

    public function test_role_based_access_control_enforces_boundaries(): void
    {
        $admin = User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);
        $staff = User::query()->create([
            'username' => 'staff',
            'email' => 'staff@cpsc.edu.ph',
            'password_hash' => Hash::make('StaffPass123!'),
            'role' => 'staff',
        ]);
        $student = Student::query()->create([
            'student_id' => '25-0200',
            'first_name' => 'Mina',
            'last_name' => 'Cruz',
            'institute_name' => 'IECS',
            'program_name' => 'BSIT',
            'year_level' => 1,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('StudentPass123!'),
            'status' => 'active',
        ]);
        $election = Election::query()->create([
            'name' => 'CSG Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDays(2),
            'user_id' => $admin->user_id,
        ]);

        // Unauthenticated JSON tally endpoint returns 401 JSON
        $this->getJson(route('admin.tally.live', ['election_id' => $election->election_id]))
            ->assertStatus(401)
            ->assertJson(['success' => false]);

        // Unauthenticated admin redirect
        $this->get(route('admin.dashboard'))->assertRedirect(route('staff.login'));

        // Student cannot access admin routes
        $this->actingAs($student, 'student')
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('staff.login'));

        // Staff can view admin dashboard & tally, but is forbidden from admin-only endpoints
        $this->actingAs($staff, 'web')->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($staff, 'web')->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($staff, 'web')->get(route('admin.requests.index'))->assertForbidden();
        $this->actingAs($staff, 'web')->post(route('admin.students.approve', $student))->assertForbidden();
        $this->actingAs($staff, 'web')->post(route('admin.elections.start', $election))->assertForbidden();
        $this->actingAs($staff, 'web')->post(route('admin.elections.end', $election))->assertForbidden();
        $this->actingAs($staff, 'web')->delete(route('admin.elections.force', $election))->assertForbidden();

        // Admin can access admin-only pages
        $this->actingAs($admin, 'web')->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.requests.index'))->assertOk();
    }

    public function test_student_login_ui_handles_poll_states_closed_signup_and_inline_error_scope(): void
    {
        // Closed polls state: explicit status, portal CTA, always-visible receipt check, retina seals, external auth.js
        $closedResponse = $this->get('/student/login');
        $closedResponse->assertOk();
        $closedResponse->assertSee('No Polls Currently Open');
        $closedResponse->assertSee('Sign In to Portal');
        $closedResponse->assertSee('Verify your receipt code');
        $closedResponse->assertDontSee('>Register<', false);
        $closedResponse->assertSee('images/seal-cpsc.png', false);
        $closedResponse->assertSee('images/seal-csg.png', false);
        $closedResponse->assertSee('js/auth.js', false);
        $closedResponse->assertSee('Register your voter account');

        // Officials login marks Election Officials active in footer and keeps header minimal
        $staffLoginResponse = $this->get('/staff/login');
        $staffLoginResponse->assertOk();
        $staffLoginResponse->assertSee('guest-nav-link', false);
        $staffLoginResponse->assertSee('guest-footer-link is-active', false);
        $staffLoginResponse->assertSee('aria-current="page"', false);
        $staffLoginResponse->assertDontSee('>Student Sign In<', false);
        $staffLoginResponse->assertDontSee('>Register<', false);

        // Active polls state: open status, vote CTA, AND receipt link stays visible
        $admin = User::query()->create([
            'username' => 'admin_polls',
            'email' => 'admin_polls@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);
        Election::query()->create([
            'name' => 'CSG General Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(4),
            'user_id' => $admin->user_id,
        ]);

        $openResponse = $this->get('/student/login');
        $openResponse->assertOk();
        $openResponse->assertSee('Polls Currently Open');
        $openResponse->assertSee('CSG General Election 2026');
        $openResponse->assertSee('Sign In to Vote');
        $openResponse->assertSee('Verify your receipt code');

        // Closed self-registration hides BOTH header Register button and footer signup link
        config(['voting.allow_student_signup' => false]);
        $noSignupResponse = $this->get('/student/login');
        $noSignupResponse->assertOk();
        $noSignupResponse->assertDontSee(route('student.signup'));
        $noSignupResponse->assertDontSee('Register your voter account');
        config(['voting.allow_student_signup' => true]);

        // Failed credentials flash auth_error_kind and render inline #authAlert without falsely marking student_id aria-invalid
        $failedPost = $this->from('/student/login')->post('/student/login', [
            'student_id' => ' 25-9999 ',
            'password' => 'WrongPass!',
        ]);
        $failedPost->assertRedirect('/student/login');
        $failedPost->assertSessionHas('auth_error_kind', 'credentials');
        $failedPost->assertSessionHasErrors('student_id');

        $afterFailed = $this->followingRedirects()->from('/student/login')->post('/student/login', [
            'student_id' => '25-9999',
            'password' => 'WrongPass!',
        ]);
        $afterFailed->assertOk();
        $afterFailed->assertSee('id="authAlert"', false);
        $afterFailed->assertSee('Invalid Student ID or password.');
        $afterFailed->assertDontSee('aria-invalid="true"', false);
    }

    public function test_public_and_student_ui_overhaul_renders_wizard_receipt_copy_and_filters(): void
    {
        // Home uses retina seals, keeps header clean (no duplicate Sign In / Register), and hides hero Register CTA when signup is closed
        $homeOpen = $this->get('/');
        $homeOpen->assertOk();
        $homeOpen->assertSee('images/seal-cpsc.png', false);
        $homeOpen->assertSee('images/seal-csg.png', false);
        $homeOpen->assertSee('Register Student Account');
        $homeOpen->assertDontSee('>Student Sign In<', false);
        $homeOpen->assertDontSee('>Register<', false);

        config(['voting.allow_student_signup' => false]);
        $homeClosed = $this->get('/');
        $homeClosed->assertOk();
        $homeClosed->assertDontSee('Register Student Account');
        config(['voting.allow_student_signup' => true]);

        // Signup renders Registrar note, live password checks, and external auth.js
        $signupRes = $this->get('/student/signup');
        $signupRes->assertOk();
        $signupRes->assertSee('Already imported by the Registrar?');
        $signupRes->assertSee('data-pw-strength="password"', false);
        $signupRes->assertSee('data-pw-match="password|password_confirmation"', false);
        $signupRes->assertSee('js/auth.js', false);

        // Seed active election + candidates + active student
        $admin = User::query()->create([
            'username' => 'ui_admin',
            'email' => 'ui_admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);
        $student = Student::query()->create([
            'student_id' => '26-5001',
            'first_name' => 'Elena',
            'last_name' => 'Ramos',
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('StudentPass123!'),
            'status' => 'active',
        ]);
        $candStudent = Student::query()->create([
            'student_id' => '26-5002',
            'first_name' => 'Marco',
            'last_name' => 'Diaz',
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('StudentPass123!'),
            'status' => 'active',
        ]);
        $election = Election::query()->create([
            'name' => 'CSG General Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(4),
            'user_id' => $admin->user_id,
        ]);
        $pos = \App\Models\Position::query()->create([
            'position_name' => 'President',
            'seats' => 1,
            'sort_order' => 1,
        ]);
        $cand = \App\Models\Candidate::query()->create([
            'student_id' => $candStudent->student_id,
            'position_id' => $pos->position_id,
            'election_id' => $election->election_id,
            'platform_text' => 'Student-centered governance.',
            'approved' => true,
        ]);

        // Dashboard renders mobile bottom nav, retina seal, external student-portal.js, and omits duplicate Active Elections card
        $dashRes = $this->actingAs($student, 'student')->get('/student/dashboard');
        $dashRes->assertOk();
        $dashRes->assertSee('mobile-bottom-nav', false);
        $dashRes->assertSee('images/seal-csg.png', false);
        $dashRes->assertSee('js/student-portal.js', false);
        $dashRes->assertDontSee('<h2>Active Elections</h2>', false);

        // Candidates renders My Eligible Races default filter tab
        $candRes = $this->actingAs($student, 'student')->get('/student/candidates');
        $candRes->assertOk();
        $candRes->assertSee('My Eligible Races');
        $candRes->assertSee('All Campus Candidates');
        $candRes->assertSee('On Your Ballot');

        // Ballot renders step-by-step wizard without required radio lock
        $ballotRes = $this->actingAs($student, 'student')->get('/student/ballot');
        $ballotRes->assertOk();
        $ballotRes->assertSee('data-ballot-wizard', false);
        $ballotRes->assertSee('Skip / Abstain');
        $ballotRes->assertSee('Review &amp; Confirm Your Ballot', false);

        // Casting ballot renders copyable receipt confirmation and shared-PC sign out
        $castRes = $this->actingAs($student, 'student')
            ->followingRedirects()
            ->post('/student/ballot', [
                'election_id' => $election->election_id,
                'vote' => [$pos->position_id => $cand->candidate_id],
            ]);
        $castRes->assertOk();
        $castRes->assertSee('data-copy-code=', false);
        $castRes->assertSee('Finish &amp; Sign Out (Shared PC)', false);
    }
}
