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
use App\Models\VoterParticipation;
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

    public function test_multi_institute_tally_splits_winners_per_institute_and_party_slates_scope_by_institute(): void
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

        $election = Election::query()->create([
            'name' => 'CSG General Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posGov = Position::query()->create(['position_name' => 'Governor', 'description' => 'Institute Chief']);
        $party = Party::query()->create([
            'party_name' => 'Lakas Campus',
            'acronym' => 'LAKAS',
            'platform_text' => 'Unified campus representation.',
        ]);

        $iecs1 = Student::query()->create([
            'student_id' => '26-1001', 'first_name' => 'Ana', 'last_name' => 'IecsA',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $iecs2 = Student::query()->create([
            'student_id' => '26-1002', 'first_name' => 'Ben', 'last_name' => 'IecsB',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $iag1 = Student::query()->create([
            'student_id' => '26-2001', 'first_name' => 'Cara', 'last_name' => 'IagA',
            'institute_name' => 'IAG', 'program_name' => 'BSA', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);

        // BUG-01: Same party CAN register a Governor in IECS AND a Governor in IAG
        $this->actingAs($admin, 'web')
            ->post(route('admin.candidates.store'), [
                'student_id' => $iecs1->student_id,
                'position_id' => $posGov->position_id,
                'party_id' => $party->party_id,
                'election_id' => $election->election_id,
                'platform_text' => 'IECS platform',
                'approved' => '1',
            ])
            ->assertRedirect(route('admin.candidates.index'));

        $this->actingAs($admin, 'web')
            ->post(route('admin.candidates.store'), [
                'student_id' => $iag1->student_id,
                'position_id' => $posGov->position_id,
                'party_id' => $party->party_id,
                'election_id' => $election->election_id,
                'platform_text' => 'IAG platform',
                'approved' => '1',
            ])
            ->assertRedirect(route('admin.candidates.index'));

        // Same party CANNOT register a second Governor in IECS
        $this->actingAs($admin, 'web')
            ->post(route('admin.candidates.store'), [
                'student_id' => $iecs2->student_id,
                'position_id' => $posGov->position_id,
                'party_id' => $party->party_id,
                'election_id' => $election->election_id,
                'platform_text' => 'Duplicate IECS platform',
                'approved' => '1',
            ])
            ->assertSessionHasErrors('student_id');

        // ApprovalService also blocks duplicate same-institute party slate
        $approval = app(ApprovalService::class);
        $dupReq = $approval->submitRequest('create', 'candidate', null, [
            'student_id' => $iecs2->student_id,
            'position_id' => $posGov->position_id,
            'party_id' => $party->party_id,
            'election_id' => $election->election_id,
            'platform_text' => 'Staff duplicate IECS',
            'approved' => 1,
        ], $staff->user_id);
        $this->assertFalse($approval->approveRequest($dupReq->id, $admin->user_id)['ok']);

        // Cast 3 votes for IECS Gov and 1 vote for IAG Gov
        $candIecs = Candidate::query()->where('student_id', $iecs1->student_id)->firstOrFail();
        $candIag = Candidate::query()->where('student_id', $iag1->student_id)->firstOrFail();

        for ($i = 1; $i <= 3; $i++) {
            $b = Ballot::query()->create([
                'election_id' => $election->election_id,
                'submitted_at' => now(),
                'signature_hash' => hash('sha256', "iecs-{$i}"),
                'receipt_code' => "IECSCODE000{$i}",
            ]);
            Vote::query()->create([
                'ballot_id' => $b->ballot_id,
                'position_id' => $posGov->position_id,
                'candidate_id' => $candIecs->candidate_id,
                'cast_at' => now(),
            ]);
        }
        $bIag = Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'iag-1'),
            'receipt_code' => 'IAGCODE00001',
        ]);
        Vote::query()->create([
            'ballot_id' => $bIag->ballot_id,
            'position_id' => $posGov->position_id,
            'candidate_id' => $candIag->candidate_id,
            'cast_at' => now(),
        ]);

        // BUG-14: TallyService must produce TWO independent Governor races & TWO winners (not collapse IAG under IECS)
        TallyService::forgetCache($election->election_id);
        $tally = app(TallyService::class)->getElectionTally($election->election_id);

        $iecsKey = $posGov->position_id . '::iecs';
        $iagKey = $posGov->position_id . '::iag';

        $this->assertArrayHasKey($iecsKey, $tally['vote_tally']);
        $this->assertArrayHasKey($iagKey, $tally['vote_tally']);
        $this->assertSame('Governor — IECS', $tally['vote_tally'][$iecsKey]['position_name']);
        $this->assertSame('Governor — IAG', $tally['vote_tally'][$iagKey]['position_name']);
        $this->assertSame(100.0, $tally['vote_tally'][$iecsKey]['candidates'][0]['percentage']);
        $this->assertSame(100.0, $tally['vote_tally'][$iagKey]['candidates'][0]['percentage']);

        $this->assertArrayHasKey($iecsKey, $tally['winners']);
        $this->assertArrayHasKey($iagKey, $tally['winners']);
        $this->assertSame($candIecs->candidate_id, $tally['winners'][$iecsKey]['winners'][0]['candidate_id']);
        $this->assertSame($candIag->candidate_id, $tally['winners'][$iagKey]['winners'][0]['candidate_id']);
    }

    public function test_shared_campus_lab_nat_ip_allows_many_students_to_login_and_cast_ballots(): void
    {
        $admin = User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        $election = Election::query()->create([
            'name' => 'Campus Lab Stress Test',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President', 'description' => 'Chief']);
        $candStudent = Student::query()->create([
            'student_id' => '26-0001', 'first_name' => 'Cand', 'last_name' => 'Pres',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('VoterPass2026!'), 'status' => 'active',
        ]);
        $cand = Candidate::query()->create([
            'student_id' => $candStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $labIp = '192.168.10.50';
        $passwordHash = Hash::make('VoterPass2026!');

        // BUG-05 & BUG-06: 25 distinct students from one shared lab IP log in AND 15 cast ballots with zero 429s
        for ($i = 1; $i <= 25; $i++) {
            $sid = sprintf('26-%04d', 3000 + $i);
            $student = Student::query()->create([
                'student_id' => $sid, 'first_name' => 'Lab', 'last_name' => "Voter{$i}",
                'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 2,
                'school_year' => '2026-2027', 'semester' => '1st',
                'password_hash' => $passwordHash, 'status' => 'active',
            ]);

            $loginRes = $this->withServerVariables(['REMOTE_ADDR' => $labIp])
                ->post(route('student.login.post'), [
                    'student_id' => $sid,
                    'password' => 'VoterPass2026!',
                ]);
            $this->assertNotSame(429, $loginRes->getStatusCode(), "Lab login #{$i} should not hit HTTP 429.");

            if ($i <= 15) {
                $castRes = $this->actingAs($student, 'student')
                    ->withServerVariables(['REMOTE_ADDR' => $labIp])
                    ->post(route('student.ballot.cast'), [
                        'election_id' => $election->election_id,
                        'vote' => [$posPres->position_id => $cand->candidate_id],
                    ]);
                $this->assertNotSame(429, $castRes->getStatusCode(), "Lab ballot cast #{$i} should not hit HTTP 429.");
                $castRes->assertRedirect(route('student.ballot', ['election_id' => $election->election_id]));
                $castRes->assertSessionHas('ballot_receipt');
            }

            $this->post(route('student.logout'));
        }

        $this->assertSame(15, Ballot::query()->where('election_id', $election->election_id)->count());

        // Single student spamming >10 ballot POSTs still hits per-student HTTP 429
        $spammer = Student::query()->find('26-3001');
        $hit429 = false;
        for ($attempt = 1; $attempt <= 12; $attempt++) {
            $res = $this->actingAs($spammer, 'student')
                ->withServerVariables(['REMOTE_ADDR' => $labIp])
                ->post(route('student.ballot.cast'), [
                    'election_id' => $election->election_id,
                    'vote' => [$posPres->position_id => $cand->candidate_id],
                ]);
            if ($res->getStatusCode() === 429) {
                $hit429 = true;
                break;
            }
        }
        $this->assertTrue($hit429, 'Single student spamming >10 ballot submissions per minute must still hit HTTP 429.');
    }

    public function test_candidate_and_student_deletion_are_blocked_when_votes_or_participation_exist(): void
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

        $election = Election::query()->create([
            'name' => 'Protected Tally Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHours(3),
            'end_at' => now()->subHour(),
            'status' => 'completed',
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President', 'description' => 'Chief']);
        $candStudent = Student::query()->create([
            'student_id' => '26-4001', 'first_name' => 'Cand', 'last_name' => 'Protected',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $voterStudent = Student::query()->create([
            'student_id' => '26-4002', 'first_name' => 'Voter', 'last_name' => 'Protected',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 2,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $cand = Candidate::query()->create([
            'student_id' => $candStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $ballot = Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now()->subHours(2),
            'signature_hash' => hash('sha256', 'protected-ballot'),
            'receipt_code' => 'PROTCODE0001',
        ]);
        Vote::query()->create([
            'ballot_id' => $ballot->ballot_id,
            'position_id' => $posPres->position_id,
            'candidate_id' => $cand->candidate_id,
            'cast_at' => now()->subHours(2),
        ]);
        VoterParticipation::query()->create([
            'election_id' => $election->election_id,
            'student_id' => $voterStudent->student_id,
            'voted_at' => now()->subHours(2),
        ]);

        // BUG-15: Direct admin delete of candidate with votes must be blocked
        $this->actingAs($admin, 'web')
            ->delete(route('admin.candidates.destroy', $cand))
            ->assertSessionHasErrors('candidate');
        $this->assertDatabaseHas('candidate', ['candidate_id' => $cand->candidate_id]);
        $this->assertSame(1, Vote::query()->where('candidate_id', $cand->candidate_id)->count());

        // Direct admin delete of student who is a candidate with votes must be blocked
        $this->actingAs($admin, 'web')
            ->delete(route('admin.students.destroy', $candStudent))
            ->assertSessionHasErrors('student');
        $this->assertDatabaseHas('student', ['student_id' => $candStudent->student_id]);

        // Direct admin delete of student who participated in voting must be blocked
        $this->actingAs($admin, 'web')
            ->delete(route('admin.students.destroy', $voterStudent))
            ->assertSessionHasErrors('student');
        $this->assertDatabaseHas('student', ['student_id' => $voterStudent->student_id]);

        // Pre-queued staff deletion requests must also be rejected atomically upon approval
        $approval = app(ApprovalService::class);
        $candDelReq = $approval->submitRequest('delete', 'candidate', $cand->candidate_id, [], $staff->user_id);
        $this->assertFalse($approval->approveRequest($candDelReq->id, $admin->user_id)['ok']);

        $studDelReq = $approval->submitRequest('delete', 'student', $candStudent->student_id, [], $staff->user_id);
        $this->assertFalse($approval->approveRequest($studDelReq->id, $admin->user_id)['ok']);

        $this->assertSame(1, Vote::query()->where('candidate_id', $cand->candidate_id)->count());
    }
}
