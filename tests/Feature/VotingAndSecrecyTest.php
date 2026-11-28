<?php

namespace Tests\Feature;

use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Party;
use App\Models\Position;
use App\Models\Student;
use App\Models\User;
use App\Models\Vote;
use App\Services\BallotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VotingAndSecrecyTest extends TestCase
{
    use RefreshDatabase;

    private function seedElectionFixture(string $electionName = 'CSG General Election 2026'): array
    {
        $admin = User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        $election = Election::query()->create([
            'name' => $electionName,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(4),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President', 'description' => 'Campus-wide']);
        $posGov = Position::query()->create(['position_name' => 'Governor', 'description' => 'Institute-only']);

        $party = Party::query()->create([
            'party_name' => 'Unity Slate',
            'acronym' => 'UNI',
            'platform_text' => 'Student-first transparent governance.',
        ]);

        $voter = Student::query()->create([
            'student_id' => '25-0001',
            'first_name' => 'Elena',
            'last_name' => 'Mendoza',
            'institute_name' => 'IECS',
            'program_name' => 'BSIT',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('VoterPass123!'),
            'status' => 'active',
        ]);

        $candPresStudent = Student::query()->create([
            'student_id' => '25-0002',
            'first_name' => 'Carlos',
            'last_name' => 'Diaz',
            'institute_name' => 'IAG',
            'program_name' => 'BS Agriculture',
            'year_level' => 4,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'),
            'status' => 'active',
        ]);

        $candOwnGovStudent = Student::query()->create([
            'student_id' => '25-0003',
            'first_name' => 'Bea',
            'last_name' => 'Lim',
            'institute_name' => 'IECS',
            'program_name' => 'BSIT',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'),
            'status' => 'active',
        ]);

        $candOtherGovStudent = Student::query()->create([
            'student_id' => '25-0004',
            'first_name' => 'Mark',
            'last_name' => 'Tan',
            'institute_name' => 'IAG',
            'program_name' => 'BS Agriculture',
            'year_level' => 3,
            'school_year' => '2026-2027',
            'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'),
            'status' => 'active',
        ]);

        $candPres = Candidate::query()->create([
            'student_id' => $candPresStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posPres->position_id,
            'party_id' => $party->party_id,
            'approved' => true,
        ]);

        $candOwnGov = Candidate::query()->create([
            'student_id' => $candOwnGovStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posGov->position_id,
            'party_id' => $party->party_id,
            'approved' => true,
        ]);

        $candOtherGov = Candidate::query()->create([
            'student_id' => $candOtherGovStudent->student_id,
            'election_id' => $election->election_id,
            'position_id' => $posGov->position_id,
            'party_id' => null,
            'approved' => true,
        ]);

        return compact(
            'admin',
            'election',
            'posPres',
            'posGov',
            'voter',
            'candPres',
            'candOwnGov',
            'candOtherGov'
        );
    }

    public function test_ballot_enforces_institute_eligibility_and_blocks_cross_institute_vote(): void
    {
        $f = $this->seedElectionFixture();

        // Ballot page shows campus-wide President & own-institute Governor, hides other-institute Governor
        $this->actingAs($f['voter'], 'student')
            ->get(route('student.ballot', ['election_id' => $f['election']->election_id]))
            ->assertOk()
            ->assertSee('Carlos Diaz')
            ->assertSee('Bea Lim')
            ->assertDontSee('Mark Tan');

        // Tampered POST attempting cross-institute Governor vote is rejected atomically
        $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $f['election']->election_id,
                'vote' => [
                    $f['posPres']->position_id => $f['candPres']->candidate_id,
                    $f['posGov']->position_id => $f['candOtherGov']->candidate_id,
                ],
            ])
            ->assertRedirect(route('student.ballot', ['election_id' => $f['election']->election_id]))
            ->assertSessionHasErrors('ballot');

        $this->assertSame(0, Ballot::query()->count());
        $this->assertSame(0, Vote::query()->count());
    }

    public function test_valid_ballot_cast_is_recorded_anonymized_and_prevents_double_voting(): void
    {
        $f = $this->seedElectionFixture();

        // Non-deterministic HMAC signature check
        $sig1 = BallotService::signatureHash($f['voter']->student_id, $f['election']->election_id);
        $sig2 = BallotService::signatureHash($f['voter']->student_id, $f['election']->election_id);
        $this->assertNotSame($sig1, $sig2);
        $this->assertSame(64, strlen($sig1));

        // Cast valid ballot
        $res = $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $f['election']->election_id,
                'vote' => [
                    $f['posPres']->position_id => $f['candPres']->candidate_id,
                    $f['posGov']->position_id => $f['candOwnGov']->candidate_id,
                ],
            ]);

        $res->assertRedirect(route('student.ballot', ['election_id' => $f['election']->election_id]))
            ->assertSessionHas('ballot_receipt');

        $this->assertSame(1, Ballot::query()->count());
        $this->assertSame(2, Vote::query()->count());

        // Following receipt page shows participation confirmation without revealing secret picks
        $receiptPage = $this->actingAs($f['voter'], 'student')
            ->get(route('student.ballot', ['election_id' => $f['election']->election_id]))
            ->assertOk()
            ->assertSee('Ballot Recorded');
        $receiptPage->assertDontSee('Carlos Diaz');
        $receiptPage->assertDontSee('Bea Lim');

        // Second vote attempt in same election is blocked
        $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $f['election']->election_id,
                'vote' => [
                    $f['posPres']->position_id => $f['candPres']->candidate_id,
                ],
            ])
            ->assertSessionHasErrors('ballot');

        $this->assertSame(1, Ballot::query()->count());
    }

    public function test_closed_election_and_wrong_term_ballots_are_rejected(): void
    {
        $f = $this->seedElectionFixture();

        // Closed election
        $f['election']->update([
            'start_at' => now()->subDays(2),
            'end_at' => now()->subHour(),
        ]);

        $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $f['election']->election_id,
                'vote' => [$f['posPres']->position_id => $f['candPres']->candidate_id],
            ])
            ->assertSessionHasErrors('ballot');

        // Wrong term election
        $otherTermElection = Election::query()->create([
            'name' => 'Next Term Election',
            'school_year' => '2027-2028',
            'semester' => '2nd',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'user_id' => $f['admin']->user_id,
        ]);

        $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $otherTermElection->election_id,
                'vote' => [$f['posPres']->position_id => $f['candPres']->candidate_id],
            ])
            ->assertSessionHasErrors('ballot');

        $this->assertSame(0, Ballot::query()->count());
    }

    public function test_admin_ballot_records_and_csv_hide_student_id_and_neutralize_csv_injection(): void
    {
        $f = $this->seedElectionFixture('=SUM(A1:A10) CSG Election');

        $this->actingAs($f['voter'], 'student')
            ->post(route('student.ballot.cast'), [
                'election_id' => $f['election']->election_id,
                'vote' => [$f['posPres']->position_id => $f['candPres']->candidate_id],
            ]);

        // Admin ballot ledger never leaks student_id
        $this->actingAs($f['admin'], 'web')
            ->get(route('admin.ballots.index'))
            ->assertOk()
            ->assertDontSee($f['voter']->student_id)
            ->assertDontSee('Elena Mendoza');

        // CSV export never leaks student_id and escapes formula-prefixed cells
        $csvResponse = $this->actingAs($f['admin'], 'web')
            ->get(route('admin.ballots.export'))
            ->assertOk();

        $csvContent = $csvResponse->streamedContent();
        $this->assertStringNotContainsString($f['voter']->student_id, $csvContent);
        $this->assertStringNotContainsString('Student ID', $csvContent);
        $this->assertStringContainsString("'=SUM(A1:A10) CSG Election", $csvContent);
    }
}
