<?php

namespace Tests\Feature;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Institute;
use App\Models\Position;
use App\Models\Student;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoterParticipation;
use App\Services\ApprovalService;
use App\Services\BallotService;
use App\Services\TallyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);
    }

    private function createStaff(): User
    {
        return User::query()->create([
            'username' => 'staff',
            'email' => 'staff@cpsc.edu.ph',
            'password_hash' => Hash::make('StaffPass123!'),
            'role' => 'staff',
        ]);
    }

    private function createStudent(string $id, string $institute = 'Institute of Engineering and Computer Studies', string $status = 'active'): Student
    {
        return Student::query()->create([
            'student_id' => $id,
            'first_name' => 'Student',
            'last_name' => $id,
            'institute_name' => $institute,
            'program_name' => 'BSIT',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('VoterPass2026!'),
            'status' => $status,
        ]);
    }

    public function test_custom_positions_appear_on_ballots_and_accept_votes(): void
    {
        $admin = $this->createAdmin();
        $election = Election::query()->create([
            'name' => 'Custom Positions Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posSecretary = Position::query()->create(['position_name' => 'Secretary', 'description' => 'CSG Secretary']);
        $candStudent = $this->createStudent('26-1001', 'Institute of Engineering and Computer Studies');
        $voter = $this->createStudent('26-1002', 'Institute of Agriculture');

        $cand = Candidate::query()->create([
            'student_id' => $candStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posSecretary->position_id,
            'approved' => true,
        ]);

        $ballotService = app(BallotService::class);
        $eligible = $ballotService->eligiblePositionsAndCandidates($election->election_id, $voter->institute_name);
        $posNames = array_column($eligible['positions'], 'position_name');

        $this->assertContains('Secretary', $posNames);

        $cast = $ballotService->castBallot($voter, $election->election_id, [
            $posSecretary->position_id => $cand->candidate_id,
        ]);
        $this->assertTrue($cast['ok'], $cast['error'] ?? '');
        $this->assertSame(1, Vote::query()->where('candidate_id', $cand->candidate_id)->count());
    }

    public function test_registrar_import_rejects_unrecognized_institute_names_when_institutes_are_configured(): void
    {
        $admin = $this->createAdmin();
        Institute::query()->create([
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
        ]);

        $csv = implode("\n", [
            'student_id,first_name,middle_name,last_name,institute_name,program_name,year_level,school_year,semester,password',
            '26-2001,Ana,,Valid,Institute of Engineering and Computer Studies,BS Information Technology,3,2026-2027,1st,StrongPass1!',
            '26-2002,Ben,,Typo,IECS,BS Information Technology,3,2026-2027,1st,StrongPass1!',
        ]);
        $file = UploadedFile::fake()->createWithContent('registrar.csv', $csv);

        $this->actingAs($admin, 'web')
            ->post(route('admin.students.import'), ['csv_file' => $file])
            ->assertRedirect(route('admin.students.index'))
            ->assertSessionHasErrors('csv_file');

        $this->assertDatabaseHas('student', ['student_id' => '26-2001']);
        $this->assertDatabaseMissing('student', ['student_id' => '26-2002']);
    }

    public function test_staff_tally_endpoints_seal_candidate_counts_when_live_tally_is_disabled(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff();
        $election = Election::query()->create([
            'name' => 'Sealed Staff Tally Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'show_live_tally' => false,
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President']);
        $candStudent = $this->createStudent('26-3001');
        $cand = Candidate::query()->create([
            'student_id' => $candStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $ballot = Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'sealed-test'),
            'receipt_code' => 'SEALED000001',
        ]);
        Vote::query()->create([
            'ballot_id' => $ballot->ballot_id,
            'position_id' => $posPres->position_id,
            'candidate_id' => $cand->candidate_id,
            'cast_at' => now(),
        ]);

        // Staff must receive sealed live tally JSON (empty tally array) while polls are active and show_live_tally=false
        $this->actingAs($staff, 'web')
            ->getJson(route('admin.tally.live', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'tallies_sealed' => true,
                'tally' => [],
            ]);

        // Staff HTML tally page must not leak candidate vote counts while sealed
        $this->actingAs($staff, 'web')
            ->get(route('admin.tally.index', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertDontSee('Student 26-3001');

        // Admin retains full live canvass visibility
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.tally.live', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertJsonPath('tallies_sealed', false)
            ->assertJsonCount(1, 'tally');
    }

    public function test_candidate_approval_and_structural_fields_lock_once_ballots_exist(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff();
        $election = Election::query()->create([
            'name' => 'Locked Candidate Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President']);
        $posVp = Position::query()->create(['position_name' => 'Vice President']);
        $s1 = $this->createStudent('26-4001');
        $cand = Candidate::query()->create([
            'student_id' => $s1->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'platform_text' => 'Initial platform',
            'approved' => true,
        ]);

        $ballot = Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'cand-lock'),
            'receipt_code' => 'CANDLOCK0001',
        ]);
        Vote::query()->create([
            'ballot_id' => $ballot->ballot_id,
            'position_id' => $posPres->position_id,
            'candidate_id' => $cand->candidate_id,
            'cast_at' => now(),
        ]);

        // Direct admin toggleApproval must be blocked
        $this->actingAs($admin, 'web')
            ->post(route('admin.candidates.toggle', $cand))
            ->assertSessionHasErrors('candidate');
        $this->assertTrue((bool) $cand->fresh()->approved);

        // Direct admin update trying to un-approve or change position_id must be blocked
        $this->actingAs($admin, 'web')
            ->put(route('admin.candidates.update', $cand), [
                'student_id' => $s1->student_id,
                'position_id' => $posVp->position_id,
                'election_id' => $election->election_id,
                'platform_text' => 'Changed position',
                'approved' => '0',
            ])
            ->assertSessionHasErrors('candidate');
        $this->assertSame($posPres->position_id, (int) $cand->fresh()->position_id);
        $this->assertTrue((bool) $cand->fresh()->approved);

        // Staff-queued toggle_approval must also fail on ApprovalService::approveRequest
        $approval = app(ApprovalService::class);
        $req = $approval->submitRequest('update', 'candidate', $cand->candidate_id, ['toggle_approval' => true], $staff->user_id);
        $this->assertFalse($approval->approveRequest($req->id, $admin->user_id)['ok']);
        $this->assertTrue((bool) $cand->fresh()->approved);
    }

    public function test_voter_turnout_never_exceeds_100_percent_after_deactivating_voters(): void
    {
        $admin = $this->createAdmin();
        $election = Election::query()->create([
            'name' => 'Turnout Integrity Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President']);
        $s1 = $this->createStudent('26-5001');
        $s2 = $this->createStudent('26-5002');
        $cand = Candidate::query()->create([
            'student_id' => $s1->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $ballotService = app(BallotService::class);
        $this->assertTrue($ballotService->castBallot($s1, $election->election_id, [$posPres->position_id => $cand->candidate_id])['ok']);
        $this->assertTrue($ballotService->castBallot($s2, $election->election_id, [$posPres->position_id => $cand->candidate_id])['ok']);

        // Deactivate one voter AFTER they already voted
        $s2->update(['status' => 'inactive']);

        TallyService::forgetCache($election->election_id);
        $tally = app(TallyService::class)->getElectionTally($election->election_id);

        $this->assertSame(2, $tally['total_votes']);
        $this->assertSame(2, $tally['eligible_students']);
        $this->assertLessThanOrEqual(100.0, $tally['voter_turnout']);
        $this->assertSame(100.0, $tally['voter_turnout']);
    }

    public function test_election_term_and_schedule_lock_once_active_or_ballots_exist(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff();
        $election = Election::query()->create([
            'name' => 'Term Locked Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'term-lock'),
            'receipt_code' => 'TERMLOCK0001',
        ]);

        // Direct admin update mutating school_year/semester must be blocked
        $this->actingAs($admin, 'web')
            ->put(route('admin.elections.update', $election), [
                'name' => 'Term Locked Election',
                'description' => 'Updated description',
                'start_at' => $election->start_at->format('Y-m-d H:i:s'),
                'end_at' => $election->end_at->format('Y-m-d H:i:s'),
                'school_year' => '2027-2028',
                'semester' => '2nd',
            ])
            ->assertSessionHasErrors('school_year');

        $this->assertSame('2026-2027', $election->fresh()->school_year);
        $this->assertSame('1st', $election->fresh()->semester);

        // ApprovalService must also reject staff update changing school_year/semester
        $approval = app(ApprovalService::class);
        $req = $approval->submitRequest('update', 'election', $election->election_id, [
            'name' => 'Term Locked Election',
            'start_at' => $election->start_at->format('Y-m-d H:i:s'),
            'end_at' => $election->end_at->format('Y-m-d H:i:s'),
            'school_year' => '2027-2028',
            'semester' => '2nd',
        ], $staff->user_id);
        $this->assertFalse($approval->approveRequest($req->id, $admin->user_id)['ok']);
    }

    public function test_ballot_csv_export_filters_by_receipt_code(): void
    {
        $admin = $this->createAdmin();
        $election = Election::query()->create([
            'name' => 'CSV Export Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $admin->user_id,
        ]);

        Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'b1'),
            'receipt_code' => 'FINDME123456',
        ]);
        Ballot::query()->create([
            'election_id' => $election->election_id,
            'submitted_at' => now(),
            'signature_hash' => hash('sha256', 'b2'),
            'receipt_code' => 'OTHER9999999',
        ]);

        $resp = $this->actingAs($admin, 'web')
            ->get(route('admin.ballots.export', ['search' => 'FINDME123456']))
            ->assertOk();

        $csv = $resp->streamedContent();
        $this->assertStringContainsString('FINDME123456', $csv);
        $this->assertStringNotContainsString('OTHER9999999', $csv);
    }

    public function test_ballot_submission_is_rejected_immediately_after_end_now_even_in_same_second(): void
    {
        $admin = $this->createAdmin();
        $election = Election::query()->create([
            'name' => 'Immediate Close Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'status' => 'active',
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President']);
        $voter = $this->createStudent('26-6001');
        $cand = Candidate::query()->create([
            'student_id' => $voter->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'approved' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.elections.end', $election))
            ->assertRedirect(route('admin.elections.index'));

        $election->refresh();
        $this->assertSame('completed', $election->computedStatus($election->end_at->copy()));

        $res = app(BallotService::class)->castBallot(
            $voter,
            $election->election_id,
            [$posPres->position_id => $cand->candidate_id],
            $election->end_at->copy()
        );

        $this->assertFalse($res['ok']);
        $this->assertSame(0, Ballot::query()->where('election_id', $election->election_id)->count());
    }
}
