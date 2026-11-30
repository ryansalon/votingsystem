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
}
