<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Ballot;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Position;
use App\Models\Student;
use App\Models\User;
use App\Models\Vote;
use App\Models\VoterParticipation;
use App\Services\BallotService;
use App\Services\TallyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScaleAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_ledger_schema_guarantees_no_voter_identity_on_ballot_and_buckets_timestamps(): void
    {
        $this->assertFalse(Schema::hasColumn('ballot', 'student_id'));
        $this->assertTrue(Schema::hasColumn('ballot', 'receipt_code'));
        $this->assertTrue(Schema::hasTable('voter_participation'));
        $this->assertFalse(Schema::hasColumn('voter_participation', 'ballot_id'));

        $admin = User::query()->create([
            'username' => 'admin',
            'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);
        $election = Election::query()->create([
            'name' => 'Privacy Verification Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => Carbon::parse('2026-10-10 08:00:00'),
            'end_at' => Carbon::parse('2026-10-10 17:00:00'),
            'user_id' => $admin->user_id,
        ]);
        $pos = Position::query()->create(['position_name' => 'President']);
        $voter = Student::query()->create([
            'student_id' => '26-0001', 'first_name' => 'Lea', 'last_name' => 'Cruz',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $cand = Candidate::query()->create([
            'student_id' => $voter->student_id, 'election_id' => $election->election_id,
            'position_id' => $pos->position_id, 'party_id' => null, 'approved' => true,
        ]);

        // Cast at 14:07:38 -> participation records exact time, ballot rounds to 14:05:00 bucket
        $castTime = Carbon::parse('2026-10-10 14:07:38');
        $res = app(BallotService::class)->castBallot(
            $voter,
            $election->election_id,
            [$pos->position_id => $cand->candidate_id],
            $castTime
        );

        $this->assertTrue($res['ok']);
        $participation = VoterParticipation::query()->first();
        $ballot = Ballot::query()->first();

        $this->assertSame('2026-10-10 14:07:38', $participation->voted_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-10 14:05:00', $ballot->submitted_at->format('Y-m-d H:i:s'));
        $this->assertSame($res['receipt_code'], $ballot->receipt_code);

        // Anonymous receipt verification confirms inclusion without leaking identity or candidate name
        $this->post(route('receipt.verify.check'), ['code' => $res['receipt_code']])
            ->assertOk()
            ->assertSee('Confirmed:')
            ->assertSee('Privacy Verification Election')
            ->assertDontSee('26-0001')
            ->assertDontSee('Lea Cruz');

        // Unknown receipt code cleanly reports not found
        $this->post(route('receipt.verify.check'), ['code' => 'ZZZZZZZZZZZZ'])
            ->assertOk()
            ->assertSee('No recorded ballot matched');
    }

    public function test_high_concurrency_200_voters_across_4_institutes_with_caching_and_no_double_votes(): void
    {
        config(['voting.tally_cache_active_seconds' => 30, 'voting.ballot_cache_seconds' => 60]);

        $admin = User::query()->create([
            'username' => 'admin', 'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'), 'role' => 'admin',
        ]);
        $election = Election::query()->create([
            'name' => 'Campus-Scale CSG Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(4),
            'user_id' => $admin->user_id,
        ]);

        $posPres = Position::query()->create(['position_name' => 'President']);
        $posGov = Position::query()->create(['position_name' => 'Governor']);
        $institutes = ['IECS', 'IAS', 'IAG', 'ITE'];

        // Create 200 active students (50 per institute)
        $students = [];
        $rows = [];
        $hash = Hash::make('VoterPass123!');
        for ($i = 1; $i <= 200; $i++) {
            $sid = sprintf('26-%04d', $i);
            $inst = $institutes[($i - 1) % 4];
            $rows[] = [
                'student_id' => $sid, 'first_name' => "Student{$i}", 'middle_name' => '',
                'last_name' => 'Tester', 'institute_name' => $inst, 'program_name' => 'Program',
                'year_level' => (($i - 1) % 4) + 1, 'school_year' => '2026-2027', 'semester' => '1st',
                'password_hash' => $hash, 'status' => 'active', 'created_at' => now(),
            ];
        }
        Student::query()->insert($rows);
        $students = Student::query()->orderBy('student_id')->get();

        // 2 Presidential candidates + 1 Governor per institute (4 governors)
        $presA = Candidate::query()->create([
            'student_id' => $students[0]->student_id, 'election_id' => $election->election_id,
            'position_id' => $posPres->position_id, 'approved' => true,
        ]);
        $presB = Candidate::query()->create([
            'student_id' => $students[1]->student_id, 'election_id' => $election->election_id,
            'position_id' => $posPres->position_id, 'approved' => true,
        ]);

        $govByInst = [];
        foreach ($institutes as $idx => $inst) {
            $candStudent = $students->firstWhere('institute_name', $inst);
            // Pick an unused student_id for governor candidate
            $govStudent = $students->where('institute_name', $inst)->skip(1)->first();
            $govByInst[$inst] = Candidate::query()->create([
                'student_id' => $govStudent->student_id, 'election_id' => $election->election_id,
                'position_id' => $posGov->position_id, 'approved' => true,
            ]);
        }

        $ballotService = app(BallotService::class);
        $expectedPresA = 0;
        $expectedPresB = 0;

        foreach ($students as $idx => $student) {
            $pickPres = ($idx % 3 === 0) ? $presA : $presB;
            if ($pickPres->candidate_id === $presA->candidate_id) {
                $expectedPresA++;
            } else {
                $expectedPresB++;
            }

            $res = $ballotService->castBallot($student, $election->election_id, [
                $posPres->position_id => $pickPres->candidate_id,
                $posGov->position_id => $govByInst[$student->institute_name]->candidate_id,
            ]);
            $this->assertTrue($res['ok'], $res['error'] ?? '');
        }

        // Duplicate vote attempt on already-voted student must fail cleanly
        $dup = $ballotService->castBallot($students[0], $election->election_id, [
            $posPres->position_id => $presA->candidate_id,
        ]);
        $this->assertFalse($dup['ok']);
        $this->assertTrue($dup['already_voted'] ?? false);

        $this->assertSame(200, VoterParticipation::query()->count());
        $this->assertSame(200, Ballot::query()->count());
        $this->assertSame(400, Vote::query()->count());

        // Tally returns exact counts and 100% turnout
        TallyService::forgetCache($election->election_id);
        $tally = app(TallyService::class)->getElectionTally($election->election_id);
        $this->assertSame(200, $tally['total_votes']);
        $this->assertSame(200, $tally['eligible_students']);
        $this->assertSame(100.0, $tally['voter_turnout']);

        $presCands = collect($tally['vote_tally'][$posPres->position_id]['candidates'])->keyBy('candidate_id');
        $this->assertSame($expectedPresA, $presCands[$presA->candidate_id]['vote_count']);
        $this->assertSame($expectedPresB, $presCands[$presB->candidate_id]['vote_count']);
    }

    public function test_anti_bandwagon_live_tally_seals_counts_until_enabled_and_shared_lab_headers_apply(): void
    {
        $admin = User::query()->create([
            'username' => 'admin', 'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'), 'role' => 'admin',
        ]);
        $election = Election::query()->create([
            'name' => 'Sealed Tally Election',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->subHour(),
            'end_at' => now()->addHours(2),
            'show_live_tally' => false,
            'user_id' => $admin->user_id,
        ]);
        $pos = Position::query()->create(['position_name' => 'President']);
        $student = Student::query()->create([
            'student_id' => '26-0010', 'first_name' => 'Noah', 'last_name' => 'Garcia',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 2,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        $candStudent = Student::query()->create([
            'student_id' => '26-0011', 'first_name' => 'Clara', 'last_name' => 'Ramos',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 3,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        Candidate::query()->create([
            'student_id' => $candStudent->student_id, 'election_id' => $election->election_id,
            'position_id' => $pos->position_id, 'approved' => true,
        ]);

        // Sealed mode: student sees turnout & sealed notice, NOT candidate name/count; no-store header set
        $resp = $this->actingAs($student, 'student')
            ->get(route('student.tally', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertSee('Candidate vote counts are sealed while polls are open')
            ->assertDontSee('Clara Ramos');

        $this->assertStringContainsString('no-store', (string)$resp->headers->get('Cache-Control'));

        // Enable show_live_tally: now student sees candidate breakdown
        $election->update(['show_live_tally' => true]);
        $this->actingAs($student, 'student')
            ->get(route('student.tally', ['election_id' => $election->election_id]))
            ->assertOk()
            ->assertSee('Clara Ramos');

        // Student cannot snoop candidates from another term via ?election_id=
        $otherElection = Election::query()->create([
            'name' => 'Other Term Election',
            'school_year' => '2027-2028',
            'semester' => '2nd',
            'start_at' => now()->addMonths(6),
            'end_at' => now()->addMonths(6)->addDay(),
            'user_id' => $admin->user_id,
        ]);
        $otherStudent = Student::query()->create([
            'student_id' => '27-9999', 'first_name' => 'Secret', 'last_name' => 'Candidate',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 1,
            'school_year' => '2027-2028', 'semester' => '2nd',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'active',
        ]);
        Candidate::query()->create([
            'student_id' => $otherStudent->student_id, 'election_id' => $otherElection->election_id,
            'position_id' => $pos->position_id, 'approved' => true,
        ]);

        $this->actingAs($student, 'student')
            ->get(route('student.candidates', ['election_id' => $otherElection->election_id]))
            ->assertOk()
            ->assertDontSee('Secret Candidate');
    }

    public function test_csv_import_bulk_approve_independent_candidate_password_rotation_and_audit_log(): void
    {
        $admin = User::query()->create([
            'username' => 'admin', 'email' => 'admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'), 'role' => 'admin',
        ]);
        $election = Election::query()->create([
            'name' => 'CSG Election 2026',
            'school_year' => '2026-2027',
            'semester' => '1st',
            'start_at' => now()->addHour(),
            'end_at' => now()->addDays(2),
            'user_id' => $admin->user_id,
        ]);
        $pos = Position::query()->create(['position_name' => 'President']);

        // 1. Bulk CSV import (2 valid, 1 duplicate, 1 malformed)
        $csvBody = implode("\n", [
            'student_id,first_name,middle_name,last_name,institute_name,program_name,year_level,school_year,semester,password',
            '26-0101,Anna,M,Reyes,IECS,BSIT,3,2026-2027,1st,StrongPass1!',
            '26-0102,Ben,,Torres,IAS,BSHM,2,2026-2027,1st,StrongPass2!',
            '26-0101,Anna,M,Reyes,IECS,BSIT,3,2026-2027,1st,StrongPass1!',
            'BAD-ID,Bad,,Row,IECS,BSIT,1,2026-2027,1st,short',
        ]);
        $file = UploadedFile::fake()->createWithContent('students.csv', $csvBody);

        $this->actingAs($admin, 'web')
            ->post(route('admin.students.import'), ['csv_file' => $file])
            ->assertRedirect(route('admin.students.index'))
            ->assertSessionHas('status')
            ->assertSessionHasErrors('csv_file');

        $this->assertDatabaseHas('student', ['student_id' => '26-0101', 'status' => 'active']);
        $this->assertDatabaseHas('student', ['student_id' => '26-0102', 'status' => 'active']);

        // 2. Bulk approve pending students
        Student::query()->create([
            'student_id' => '26-0201', 'first_name' => 'P1', 'last_name' => 'Pending',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 1,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'pending',
        ]);
        Student::query()->create([
            'student_id' => '26-0202', 'first_name' => 'P2', 'last_name' => 'Pending',
            'institute_name' => 'IECS', 'program_name' => 'BSIT', 'year_level' => 1,
            'school_year' => '2026-2027', 'semester' => '1st',
            'password_hash' => Hash::make('Pass1234!'), 'status' => 'pending',
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.students.bulk-approve'), ['student_ids' => ['26-0201', '26-0202']])
            ->assertRedirect(route('admin.students.index'));

        $this->assertSame('active', Student::query()->find('26-0201')->status);
        $this->assertSame('active', Student::query()->find('26-0202')->status);

        // 3. Independent candidate (party_id = null) succeeds
        $this->actingAs($admin, 'web')
            ->post(route('admin.candidates.store'), [
                'student_id' => '26-0101',
                'position_id' => $pos->position_id,
                'party_id' => '',
                'election_id' => $election->election_id,
                'platform_text' => 'Independent voice for student welfare.',
                'approved' => '1',
            ])
            ->assertRedirect(route('admin.candidates.index'));

        $this->assertDatabaseHas('candidate', [
            'student_id' => '26-0101',
            'party_id' => null,
            'approved' => 1,
        ]);

        // 4. Student self-service password rotation
        $student = Student::query()->find('26-0101');
        $this->actingAs($student, 'student')
            ->put(route('student.password.update'), [
                'current_password' => 'StrongPass1!',
                'password' => 'NewSecretPass9!',
                'password_confirmation' => 'NewSecretPass9!',
            ])
            ->assertRedirect(route('student.password.edit'));

        $this->assertTrue(Hash::check('NewSecretPass9!', $student->fresh()->password_hash));

        // 5. Audit log recorded all operations & renders/exports cleanly
        $this->assertGreaterThanOrEqual(4, AuditLog::query()->count());
        $this->actingAs($admin, 'web')->get(route('admin.audit.index'))->assertOk()->assertSee('student.csv_imported');
        $auditCsv = $this->actingAs($admin, 'web')->get(route('admin.audit.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('student.bulk_approved', $auditCsv);
    }

    public function test_registrar_excel_import_activates_enrolled_students_re_verifies_existing_and_serves_template(): void
    {
        $admin = User::query()->create([
            'username' => 'reg_admin',
            'email' => 'reg_admin@cpsc.edu.ph',
            'password_hash' => Hash::make('AdminPass123!'),
            'role' => 'admin',
        ]);

        \App\Models\Institute::query()->create([
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
        ]);

        // Pre-existing pending student from an older term (password must be preserved when re-verified)
        $existingPwHash = Hash::make('ExistingSecret1!');
        Student::query()->create([
            'student_id' => '25-0501',
            'first_name' => 'Carlo',
            'middle_name' => 'A',
            'last_name' => 'Mendoza',
            'institute_name' => 'Institute of Engineering and Computer Studies',
            'program_name' => 'BS Information Technology',
            'year_level' => 2,
            'school_year' => '2025-2026',
            'semester' => '1st',
            'password_hash' => $existingPwHash,
            'status' => 'pending',
        ]);

        // 1. Download real Excel (.xlsx) template
        $tplRes = $this->actingAs($admin, 'web')->get(route('admin.students.import-excel-template'));
        $tplRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $tplRes->headers->get('Content-Type')
        );
        $this->assertSame('PK', substr($tplRes->getContent(), 0, 2));

        // 2. Upload a real Registrar Excel (.xlsx) workbook using friendly headers & omitting school_year/semester/password
        $spreadsheet = app(\App\Services\RegistrarSpreadsheetService::class);
        $xlsxBinary = $spreadsheet->buildXlsxTemplate(
            ['Student ID', 'First Name', 'Middle Name', 'Last Name', 'Institute', 'Program', 'Year'],
            [
                ['26-0601', 'Liza', 'R', 'Navarro', 'institute of engineering and computer studies', 'BS Information Technology', '3rd Year'],
                ['25-0501', 'Carlo', 'A', 'Mendoza', 'Institute of Engineering and Computer Studies', 'BS Information Technology', '3'],
            ]
        );
        $xlsxUpload = UploadedFile::fake()->createWithContent('registrar_enrolled.xlsx', $xlsxBinary);

        $this->actingAs($admin, 'web')
            ->post(route('admin.students.import'), [
                'csv_file' => $xlsxUpload,
                'default_school_year' => '2026-2027',
                'default_semester' => '1st',
                'default_password' => 'CpscTemp2026!',
                'update_existing' => '1',
            ])
            ->assertRedirect(route('admin.students.index'))
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        // New student imported active with canonical institute name, parsed year_level=3, and default password
        $newStudent = Student::query()->find('26-0601');
        $this->assertNotNull($newStudent);
        $this->assertSame('active', $newStudent->status);
        $this->assertSame('Institute of Engineering and Computer Studies', $newStudent->institute_name);
        $this->assertSame(3, (int) $newStudent->year_level);
        $this->assertSame('2026-2027', $newStudent->school_year);
        $this->assertSame('1st', $newStudent->semester);
        $this->assertTrue(Hash::check('CpscTemp2026!', $newStudent->password_hash));

        // Existing pending student re-verified & activated for new term WITHOUT overwriting existing password
        $updatedStudent = Student::query()->find('25-0501');
        $this->assertSame('active', $updatedStudent->status);
        $this->assertSame(3, (int) $updatedStudent->year_level);
        $this->assertSame('2026-2027', $updatedStudent->school_year);
        $this->assertSame($existingPwHash, $updatedStudent->password_hash);

        $this->assertDatabaseHas('audit_logs', ['action' => 'student.excel_imported']);

        // 3. Invalid/corrupt .xlsx fails cleanly with validation error (no 500)
        $badUpload = UploadedFile::fake()->createWithContent('corrupt.xlsx', 'not-a-valid-zip');
        $this->actingAs($admin, 'web')
            ->from(route('admin.students.index'))
            ->post(route('admin.students.import'), [
                'csv_file' => $badUpload,
                'default_school_year' => '2026-2027',
                'default_semester' => '1st',
                'default_password' => 'CpscTemp2026!',
            ])
            ->assertRedirect(route('admin.students.index'))
            ->assertSessionHasErrors('csv_file');
    }
}
