<?php

namespace Tests\Feature;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Notification;
use App\Models\Party;
use App\Models\PendingRequest;
use App\Models\Position;
use App\Models\Student;
use App\Models\User;
use App\Models\Vote;
use App\Services\ApprovalService;
use App\Services\TallyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApprovalAndTallyTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_changes_queue_for_approval_and_admin_approval_applies_atomically(): void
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

        // Staff submits party creation -> queued in pending_requests, NOT directly in party table
        $this->actingAs($staff, 'web')
            ->post(route('admin.parties.store'), [
                'party_name' => 'Progressive Students Coalition',
                'acronym' => 'psc',
                'platform_text' => 'Better campus labs and transparent budgets.',
            ])
            ->assertRedirect(route('admin.parties.index'));

        $this->assertSame(0, Party::query()->count());
        $req = PendingRequest::query()->first();
        $this->assertNotNull($req);
        $this->assertSame('pending', $req->status);
        $this->assertSame('party', $req->target_table);

        // Admin approves request -> party inserted, request marked approved, staff notified
        $this->actingAs($admin, 'web')
            ->from(route('admin.requests.index'))
            ->post(route('admin.requests.approve', $req))
            ->assertRedirect(route('admin.requests.index'));

        $this->assertSame(1, Party::query()->count());
        $this->assertSame('PSC', Party::query()->first()->acronym);
        $this->assertSame('approved', $req->fresh()->status);
        $this->assertSame(1, Notification::query()->where('user_id', $staff->user_id)->count());

        // Double approval is rejected cleanly without duplicating party
        $second = app(ApprovalService::class)->approveRequest($req->id, $admin->user_id);
        $this->assertFalse($second['ok']);
        $this->assertSame(1, Party::query()->count());
    }

    public function test_overlapping_election_request_is_rejected_on_approval(): void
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

        Election::query()->create([
            'name' => 'Existing Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => '2026-10-10 08:00:00',
            'end_at' => '2026-10-12 17:00:00',
            'user_id' => $admin->user_id,
        ]);

        $approval = app(ApprovalService::class);
        $req = $approval->submitRequest('create', 'election', null, [
            'name' => 'Overlapping Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => '2026-10-11 08:00:00',
            'end_at' => '2026-10-13 17:00:00',
        ], $staff->user_id);

        $res = $approval->approveRequest($req->id, $admin->user_id);
        $this->assertFalse($res['ok']);
        $this->assertSame(1, Election::query()->count());
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_admin_cannot_delete_self_or_demote_last_admin(): void
    {
        $admin = User::query()->create([
            'username' => 'sole_admin',
            'email' => 'sole@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin, 'web')
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');
        $this->assertDatabaseHas('user', ['user_id' => $admin->user_id]);

        $this->actingAs($admin, 'web')
            ->put(route('admin.users.update', $admin), [
                'username' => 'sole_admin',
                'email' => 'sole@cpsc.edu.ph',
                'role' => 'staff',
            ])
            ->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_tally_computes_term_eligible_turnout_and_suppresses_zero_vote_winners(): void
    {
        $admin = User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        $election = Election::query()->create([
            'name' => 'CSG Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President', 'description' => 'Chief']);

        // 2 eligible active students in term, 1 pending (excluded), 1 other-term (excluded)
        $s1 = Student::query()->create([
            'student_id' => '25-0001', 'first_name' => 'A', 'last_name' => 'One',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $s2 = Student::query()->create([
            'student_id' => '25-0002', 'first_name' => 'B', 'last_name' => 'Two',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        Student::query()->create([
            'student_id' => '25-0003', 'first_name' => 'C', 'last_name' => 'Pending',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 1,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'pending',
        ]);
        Student::query()->create([
            'student_id' => '24-0004', 'first_name' => 'D', 'last_name' => 'OldTerm',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 4,
            'school_year' => '2025-2026', 'semester' => '2nd',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);

        $c1 = Candidate::query()->create([
            'student_id' => $s1->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);
        $c2 = Candidate::query()->create([
            'student_id' => $s2->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $tallyService = app(TallyService::class);

        // Before any votes: 2 eligible students, 0% turnout, NO winners declared
        $before = $tallyService->getElectionTally($election->election_id);
        $this->assertSame(2, $before['eligible_students']);
        $this->assertSame(0, $before['total_votes']);
        $this->assertSame(0.0, $before['voter_turnout']);
        $this->assertEmpty($before['winners']);

        // Cast 1 vote for c1 -> 50% turnout and c1 declared sole winner (split-ledger: no student_id on ballot)
        $b1 = Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'test-sig-1'),
            'receipt_code' => 'TESTCODE0001',
        ]);
        Vote::query()->create([
            'ballot_id' => $b1->ballot_id,
            'position_id' => $posPres->position_id,
            'candidate_id' => $c1->candidate_id,
            'cast_at' => now(),
        ]);

        $after = $tallyService->getElectionTally($election->election_id);
        $this->assertSame(1, $after['total_votes']);
        $this->assertSame(50.0, $after['voter_turnout']);
        $this->assertCount(1, $after['winners'][$posPres->position_id]['winners']);
        $this->assertSame($c1->candidate_id, $after['winners'][$posPres->position_id]['winners'][0]['candidate_id']);

        // Live JSON endpoint and admin/student pages render cleanly
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.tally.live', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'total_votes' => 1,
                'eligible_students' => 2,
                'voter_turnout' => 50,
            ]);

        $this->actingAs($admin, 'web')->get(route('admin.elections.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.students.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.candidates.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.parties.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.positions.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.institutes.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.tally.index'))->assertOk();

        $this->actingAs($s1, 'student')->get(route('student.candidates'))->assertOk();
        $this->actingAs($s1, 'student')->get(route('student.tally'))->assertOk();
        $this->actingAs($s1, 'student')->get(route('student.results'))->assertOk();
    }
}
