<?php
declare(strict_types=1);

/**
 * Zero-dependency PHP CLI test suite for CPSC Voting System.
 * Runs against in-memory SQLite PDO + static contract checks on public pages.
 */

define('VOTING_TEST_MODE', true);

$root = dirname(__DIR__);
require_once $root . '/config/bootstrap.php';

$passed = 0;
$failed = 0;
$failures = [];

function test(string $name, callable $fn): void
{
    global $passed, $failed, $failures;
    try {
        $fn();
        $passed++;
        echo "  [PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        $failures[] = "{$name}: {$e->getMessage()}";
        echo "  [FAIL] {$name} -> {$e->getMessage()}\n";
    }
}

function assert_true($cond, string $msg = 'Expected true'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assert_equals($expected, $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        $e = var_export($expected, true);
        $a = var_export($actual, true);
        throw new RuntimeException(($msg ? $msg . ': ' : '') . "expected {$e}, got {$a}");
    }
}

function create_test_pdo(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("
        CREATE TABLE user (
            user_id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL
        );
        CREATE TABLE institute (
            institute_id INTEGER PRIMARY KEY AUTOINCREMENT,
            institute_name TEXT NOT NULL,
            program_name TEXT NOT NULL
        );
        CREATE TABLE student (
            student_id TEXT PRIMARY KEY,
            first_name TEXT NOT NULL,
            middle_name TEXT DEFAULT '',
            last_name TEXT NOT NULL,
            institute_name TEXT NOT NULL,
            program_name TEXT NOT NULL,
            year_level INTEGER NOT NULL,
            school_year TEXT NOT NULL,
            semester TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending'
        );
        CREATE TABLE election (
            election_id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            description TEXT DEFAULT NULL,
            start_at TEXT NOT NULL,
            end_at TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'inactive',
            user_id INTEGER,
            school_year TEXT NOT NULL,
            semester TEXT NOT NULL
        );
        CREATE TABLE positions (
            position_id INTEGER PRIMARY KEY AUTOINCREMENT,
            position_name TEXT NOT NULL UNIQUE,
            seats INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 99
        );
        CREATE TABLE party (
            party_id INTEGER PRIMARY KEY AUTOINCREMENT,
            party_name TEXT NOT NULL UNIQUE,
            acronym TEXT NOT NULL UNIQUE,
            platform_text TEXT
        );
        CREATE TABLE candidate (
            candidate_id INTEGER PRIMARY KEY AUTOINCREMENT,
            student_id TEXT NOT NULL,
            position_id INTEGER NOT NULL,
            party_id INTEGER,
            election_id INTEGER NOT NULL,
            platform_text TEXT,
            photo_url TEXT DEFAULT 'uploads/default.png',
            approved INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE ballot (
            ballot_id INTEGER PRIMARY KEY AUTOINCREMENT,
            election_id INTEGER NOT NULL,
            student_id TEXT NOT NULL,
            submitted_at TEXT NOT NULL,
            signature_hash TEXT NOT NULL,
            UNIQUE(election_id, student_id)
        );
        CREATE TABLE vote (
            vote_id INTEGER PRIMARY KEY AUTOINCREMENT,
            ballot_id INTEGER NOT NULL,
            position_id INTEGER NOT NULL,
            candidate_id INTEGER NOT NULL,
            cast_at TEXT NOT NULL,
            UNIQUE(ballot_id, position_id)
        );
        CREATE TABLE pending_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action_type TEXT NOT NULL,
            target_table TEXT NOT NULL,
            target_id TEXT,
            request_data TEXT NOT NULL,
            requested_by INTEGER NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            approved_by INTEGER,
            approved_at TEXT,
            created_at TEXT NOT NULL
        );
        CREATE TABLE notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            user_type TEXT NOT NULL,
            title TEXT NOT NULL,
            message TEXT NOT NULL,
            type TEXT NOT NULL DEFAULT 'info',
            related_id INTEGER,
            related_type TEXT,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Seed baseline data
    $pdo->exec("
        INSERT INTO user (username, email, password_hash, role) VALUES
          ('admin1', 'admin1@cpsc.edu', 'hash', 'admin'),
          ('staff1', 'staff1@cpsc.edu', 'hash', 'staff');

        INSERT INTO positions (position_name, seats, sort_order) VALUES
          ('President', 1, 1),
          ('Vice President', 1, 2),
          ('Senator', 1, 3),
          ('Governor', 1, 4),
          ('Vice Governor', 1, 5);

        INSERT INTO party (party_name, acronym, platform_text) VALUES
          ('Unity Party', 'UP', 'Unity platform'),
          ('Progress Party', 'PP', 'Progress platform');

        INSERT INTO student (student_id, first_name, middle_name, last_name, institute_name, program_name, year_level, school_year, semester, password_hash, status) VALUES
          ('25-0001', 'Alice', 'A', 'Cruz', 'Institute of Computing', 'BSIT', 3, '2026-2027', '1st', 'hash', 'active'),
          ('25-0002', 'Bob', 'B', 'Reyes', 'Institute of Engineering', 'BSCE', 3, '2026-2027', '1st', 'hash', 'active'),
          ('25-0003', 'Cara', 'C', 'Santos', 'Institute of Computing', 'BSCS', 2, '2026-2027', '1st', 'hash', 'inactive'),
          ('24-0001', 'Dan', 'D', 'Luna', 'Institute of Computing', 'BSIT', 4, '2024-2025', '2nd', 'hash', 'active');

        INSERT INTO election (name, start_at, end_at, status, user_id, school_year, semester) VALUES
          ('CSG Election 2026', '2026-11-01 08:00:00', '2026-12-01 17:00:00', 'inactive', 1, '2026-2027', '1st'),
          ('Past Election 2024', '2024-10-01 08:00:00', '2024-10-02 17:00:00', 'inactive', 1, '2024-2025', '2nd');

        INSERT INTO candidate (student_id, position_id, party_id, election_id, platform_text, photo_url, approved) VALUES
          ('25-0001', 1, 1, 1, 'For all students', 'uploads/default.png', 1),
          ('25-0001', 4, 1, 1, 'Computing Gov', 'uploads/default.png', 1),
          ('25-0002', 4, 2, 1, 'Engineering Gov', 'uploads/default.png', 1);
    ");

    return $pdo;
}

echo "Running CPSC Voting System Test Suite...\n\n";

// --- 1. Bootstrap & Security Helpers ---
test('app_url and asset_url normalize subdirectory and admin paths', function () {
    assert_true(function_exists('app_url'), 'app_url() must exist');
    assert_true(function_exists('asset_url'), 'asset_url() must exist');
    $_SERVER['SCRIPT_NAME'] = '/votingsystem/public/admin/admin_index.php';
    assert_equals('/votingsystem/public/index.php', app_url('index.php'));
    assert_equals('/votingsystem/public/uploads/cand_1.jpg', asset_url('/uploads/cand_1.jpg'));
    assert_equals('/votingsystem/public/uploads/default.png', asset_url(''));
    assert_equals('/votingsystem/public/cpsc-csg.png', asset_url('../cpsc-csg.png'));
    assert_equals('https://example.com/a.png', asset_url('https://example.com/a.png'));
});

test('csv_safe_cell neutralizes spreadsheet formula injection', function () {
    assert_true(function_exists('csv_safe_cell'), 'csv_safe_cell() must exist');
    assert_equals("'=CMD|' /C calc'!A0", csv_safe_cell("=CMD|' /C calc'!A0"));
    assert_equals("'+1+2", csv_safe_cell('+1+2'));
    assert_equals("'-10", csv_safe_cell('-10'));
    assert_equals("'@SUM(A1:A2)", csv_safe_cell('@SUM(A1:A2)'));
    assert_equals('CSG Election 2026', csv_safe_cell('CSG Election 2026'));
});

test('ballot_signature_hash uses HMAC + nonce and is not predictable sha256(id.time)', function () {
    assert_true(function_exists('ballot_signature_hash'), 'ballot_signature_hash() must exist');
    $h1 = ballot_signature_hash('25-0001', 1);
    $h2 = ballot_signature_hash('25-0001', 1);
    assert_equals(64, strlen($h1), 'Expected 64-char hex HMAC');
    assert_true($h1 !== $h2, 'Consecutive hashes must differ via nonce');
    assert_true($h1 !== hash('sha256', '25-0001' . time()), 'Must not equal naive sha256(student_id . time())');
});

test('login rate limiter blocks after 5 failed attempts and clears on success', function () {
    assert_true(function_exists('login_rate_limit_check'), 'login_rate_limit_check() must exist');
    assert_true(function_exists('login_rate_limit_record'), 'login_rate_limit_record() must exist');
    $key = 'test_user_' . bin2hex(random_bytes(4));
    assert_equals(null, login_rate_limit_check($key, 5, 600));
    for ($i = 0; $i < 5; $i++) {
        login_rate_limit_record($key, false);
    }
    $wait = login_rate_limit_check($key, 5, 600);
    assert_true($wait !== null && $wait > 0, 'Expected lockout after 5 failures');
    login_rate_limit_record($key, true);
    assert_equals(null, login_rate_limit_check($key, 5, 600), 'Expected lockout cleared after success');
});

// --- 2. Ballot Validation & Casting (lib/voting.php) ---
test('lib/voting.php exists and rejects cross-institute governor vote', function () use ($root) {
    assert_true(file_exists($root . '/lib/voting.php'), 'lib/voting.php must exist');
    require_once $root . '/lib/voting.php';
    $pdo = create_test_pdo();
    // Alice is in Institute of Computing; candidate 3 is Engineering Governor
    $res = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, [4 => 3], '2026-11-15 10:00:00');
    assert_equals(false, $res['ok'], 'Cross-institute vote must be rejected');
    assert_equals(0, (int)$pdo->query('SELECT COUNT(*) FROM ballot')->fetchColumn(), 'No ballot row should be persisted');
});

test('ballot allows school-wide President + own-institute Governor and blocks double voting', function () use ($root) {
    require_once $root . '/lib/voting.php';
    $pdo = create_test_pdo();
    $res = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, [1 => 1, 4 => 2], '2026-11-15 10:00:00');
    assert_equals(true, $res['ok'], 'Valid ballot should succeed: ' . ($res['error'] ?? ''));
    assert_equals(1, (int)$pdo->query('SELECT COUNT(*) FROM ballot')->fetchColumn());
    assert_equals(2, (int)$pdo->query('SELECT COUNT(*) FROM vote')->fetchColumn());

    // Second submission must fail
    $res2 = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, [1 => 1], '2026-11-15 10:05:00');
    assert_equals(false, $res2['ok'], 'Double vote must be blocked');
});

test('ballot handles missing/non-array vote input and closed election window', function () use ($root) {
    require_once $root . '/lib/voting.php';
    $pdo = create_test_pdo();
    $resEmpty = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, null, '2026-11-15 10:00:00');
    assert_equals(false, $resEmpty['ok'], 'Null votes must fail gracefully');

    $resClosed = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, [1 => 1], '2026-12-05 10:00:00');
    assert_equals(false, $resClosed['ok'], 'Closed election must be rejected');
});

// --- 3. Staff Pending Requests Engine (lib/requests.php) ---
test('lib/requests.php prevents double approval, handles toggle_approval, and rejects unsupported actions', function () use ($root) {
    assert_true(file_exists($root . '/lib/requests.php'), 'lib/requests.php must exist');
    require_once $root . '/lib/requests.php';
    $pdo = create_test_pdo();

    // Queue party create
    $reqId = submit_pending_request($pdo, 'create', 'party', null, [
        'party_name' => 'Reform Party',
        'acronym' => 'RP',
        'platform_text' => 'Clean governance'
    ], 2);

    $first = approve_pending_request($pdo, $reqId, 1);
    assert_equals(true, $first['ok'], 'First approval should succeed: ' . ($first['error'] ?? ''));
    $second = approve_pending_request($pdo, $reqId, 1);
    assert_equals(false, $second['ok'], 'Second approval on same request must be rejected');
    assert_equals(1, (int)$pdo->query("SELECT COUNT(*) FROM party WHERE acronym = 'RP'")->fetchColumn());
    assert_equals(1, (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = 2 AND user_type = 'staff'")->fetchColumn(), 'Staff notification must be created via user table');

    // Queue candidate toggle_approval
    $toggleReqId = submit_pending_request($pdo, 'update', 'candidate', 1, ['toggle_approval' => true], 2);
    $toggleRes = approve_pending_request($pdo, $toggleReqId, 1);
    assert_equals(true, $toggleRes['ok'], 'toggle_approval must succeed: ' . ($toggleRes['error'] ?? ''));
    assert_equals(0, (int)$pdo->query('SELECT approved FROM candidate WHERE candidate_id = 1')->fetchColumn());

    // Unsupported action_type must fail and NOT mark approved
    $pdo->exec("INSERT INTO pending_requests (action_type, target_table, target_id, request_data, requested_by, status, created_at) VALUES ('force_delete', 'election', '1', '{}', 2, 'pending', '2026-11-15 00:00:00')");
    $badId = (int)$pdo->lastInsertId();
    $badRes = approve_pending_request($pdo, $badId, 1);
    assert_equals(false, $badRes['ok'], 'Unsupported action_type must fail');
    assert_equals('pending', $pdo->query("SELECT status FROM pending_requests WHERE id = {$badId}")->fetchColumn());
});

test('lib/requests.php rejects overlapping election on approval', function () use ($root) {
    require_once $root . '/lib/requests.php';
    $pdo = create_test_pdo();
    $reqId = submit_pending_request($pdo, 'create', 'election', null, [
        'name' => 'Overlapping Election',
        'start_at' => '2026-11-10 08:00:00',
        'end_at' => '2026-11-20 17:00:00',
        'status' => 'inactive',
        'school_year' => '2026-2027',
        'semester' => '1st',
    ], 2);
    $res = approve_pending_request($pdo, $reqId, 1);
    assert_equals(false, $res['ok'], 'Overlapping election approval must be rejected');
});

// --- 4. Tally, Turnout & Winner Logic (lib/tally.php) ---
test('lib/tally.php computes term-eligible turnout and declares no winners on 0 votes', function () use ($root) {
    assert_true(file_exists($root . '/lib/tally.php'), 'lib/tally.php must exist');
    require_once $root . '/lib/tally.php';
    $pdo = create_test_pdo();

    // 0 votes cast in election 1; eligible active students for 2026-2027 1st = 2 (Alice, Bob; Cara is inactive, Dan is 2024-2025)
    $tally0 = get_election_tally($pdo, 1);
    assert_equals(0, $tally0['total_votes']);
    assert_equals(2, $tally0['eligible_students'], 'Only active students in election term count toward turnout');
    assert_equals([], $tally0['winners'], '0-vote election must not declare winners');

    // Cast 1 ballot (Alice votes for candidate 1 and candidate 2) -> 50% turnout
    require_once $root . '/lib/voting.php';
    $cast = validate_and_cast_ballot($pdo, '25-0001', 'Institute of Computing', '2026-2027', '1st', 1, [1 => 1, 4 => 2], '2026-11-15 10:00:00');
    assert_equals(true, $cast['ok']);

    $tally1 = get_election_tally($pdo, 1);
    assert_equals(1, $tally1['total_votes']);
    assert_equals(50.0, (float)$tally1['voter_turnout']);
    assert_true(!empty($tally1['winners']), 'Election with votes should compute winners/leaders');
});

// --- 5. Static Security & Bug Contract Checks ---
test('static checks: SQL typos, routing, secrecy, signup status, dead files, GET CSRF', function () use ($root) {
    $editUser = file_get_contents($root . '/public/edit_user.php');
    assert_true(strpos($editUser, 'UPDATE users') === false, 'edit_user.php still references UPDATE users');

    $party = file_get_contents($root . '/public/party.php');
    assert_true(strpos($party, 'INSERT INTO party (name,') === false, 'party.php still inserts into party.name');

    $editParty = file_get_contents($root . '/public/edit_party.php');
    assert_true(strpos($editParty, 'SET name =') === false, 'edit_party.php still updates party.name');
    assert_true(strpos($editParty, 'SELECT party_id, name,') === false, 'edit_party.php still selects party.name');

    $adminIndex = file_get_contents($root . '/public/admin/admin_index.php');
    assert_true(strpos($adminIndex, 'case "edit_student":') !== false, 'admin_index.php must route edit_student');
    assert_true(strpos($adminIndex, "=== 'party'") === false, 'admin_index.php still has party nav-active typo');

    $election = file_get_contents($root . '/public/election.php');
    assert_true(strpos($election, 'csrf_token=<?=') === false, 'election.php still has literal <?= csrf_token() ?>');

    $signup = file_get_contents($root . '/public/student_signup.php');
    assert_true(strpos($signup, "'pending'") !== false, 'student_signup.php must create pending accounts');

    $dashboard = file_get_contents($root . '/public/student_dashboard.php');
    assert_true(strpos($dashboard, 'UPDATE student SET semester') === false, 'student_dashboard.php must not allow self-service term edits');

    $ballot = file_get_contents($root . '/public/ballot.php');
    assert_true(strpos($ballot, "['student_id']") === false, 'ballot.php must not expose student_id');

    $studentResults = file_get_contents($root . '/public/student_results.php');
    assert_true(strpos($studentResults, 'href="vote_tally.php') === false, 'student_results.php must link to student_tally.php');

    foreach ([
        'dashboard.html',
        'public/edit_election.php',
        'public/staff_login.php',
        'public/admin/admin_login.php',
        'public/admin/admin_signup.php',
    ] as $dead) {
        assert_true(!file_exists($root . '/' . $dead), "Dead file still exists: {$dead}");
    }

    // Ensure no GET csrf_token links remain across public PHP files
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/public'));
    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $code = file_get_contents($file->getPathname());
            assert_true(
                strpos($code, '&csrf_token=') === false && strpos($code, '?csrf_token=') === false,
                'Found GET csrf_token link in ' . $file->getFilename()
            );
        }
    }
});

echo "\nResults: {$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    exit(1);
}
