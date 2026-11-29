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
}
