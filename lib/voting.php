<?php
declare(strict_types=1);

/**
 * Shared voting domain logic: election status, eligible ballot loading (single query),
 * and transactional server-side ballot validation + casting.
 */

function election_status(array $election, ?string $now = null): string
{
    $now = $now ?? date('Y-m-d H:i:s');
    $start = (string)($election['start_at'] ?? '');
    $end = (string)($election['end_at'] ?? '');

    if ($now >= $start && $now <= $end) {
        return 'active';
    }
    if ($now < $start) {
        return 'upcoming';
    }
    return 'completed';
}

function position_priority(string $name): int
{
    $n = strtolower(trim($name));
    if (strpos($n, 'president') === 0) return 1;
    if (strpos($n, 'vice president') === 0) return 2;
    if (strpos($n, 'senator') === 0) return 3;
    if (strpos($n, 'governor') === 0) return 4;
    if (strpos($n, 'vice governor') === 0) return 5;
    return 99;
}

/**
 * Fetch all eligible positions and candidates for a student in ONE query (no N+1).
 *
 * @return array{positions: array<int, array<string, mixed>>, candidates_by_position: array<int, array<int, array<string, mixed>>>}
 */
function get_eligible_positions_and_candidates(PDO $pdo, int $electionId, string $studentInstitute): array
{
    if ($electionId <= 0) {
        return ['positions' => [], 'candidates_by_position' => []];
    }

    $stmt = $pdo->prepare("
        SELECT
            p.position_id,
            p.position_name,
            c.candidate_id,
            s.first_name,
            s.middle_name,
            s.last_name,
            c.platform_text,
            pa.party_name,
            c.photo_url,
            s.institute_name
        FROM candidate c
        JOIN positions p ON c.position_id = p.position_id
        JOIN student s ON c.student_id = s.student_id
        LEFT JOIN party pa ON c.party_id = pa.party_id
        WHERE c.election_id = :election_id
          AND c.approved = 1
          AND (
                LOWER(p.position_name) IN ('president', 'vice president')
             OR (LOWER(p.position_name) IN ('senator', 'governor', 'vice governor') AND s.institute_name = :institute_name)
          )
        ORDER BY
            CASE
                WHEN LOWER(p.position_name) = 'president' THEN 1
                WHEN LOWER(p.position_name) = 'vice president' THEN 2
                WHEN LOWER(p.position_name) = 'senator' THEN 3
                WHEN LOWER(p.position_name) = 'governor' THEN 4
                WHEN LOWER(p.position_name) = 'vice governor' THEN 5
                ELSE 99
            END,
            p.position_name,
            s.last_name,
            s.first_name
    ");
    $stmt->execute([
        'election_id' => $electionId,
        'institute_name' => $studentInstitute,
    ]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $positions = [];
    $candidatesByPosition = [];

    foreach ($rows as $row) {
        $pid = (int)$row['position_id'];
        if (!isset($positions[$pid])) {
            $positions[$pid] = [
                'position_id' => $pid,
                'position_name' => $row['position_name'],
            ];
            $candidatesByPosition[$pid] = [];
        }
        $fullName = trim($row['first_name'] . ' ' . (!empty($row['middle_name']) ? $row['middle_name'] . ' ' : '') . $row['last_name']);
        $candidatesByPosition[$pid][] = [
            'candidate_id' => (int)$row['candidate_id'],
            'full_name' => $fullName,
            'platform_text' => $row['platform_text'],
            'party_name' => $row['party_name'],
            'photo_url' => $row['photo_url'],
            'institute_name' => $row['institute_name'],
        ];
    }

    return [
        'positions' => array_values($positions),
        'candidates_by_position' => $candidatesByPosition,
    ];
}

/**
 * Validate and atomically cast a student's ballot, enforcing:
 *  - active student & matching election term (school_year + semester)
 *  - active election window
 *  - one ballot per student per election (row lock + unique constraint)
 *  - candidate approved, matches election & position, AND matches institute eligibility
 *  - one vote per position
 */
function validate_and_cast_ballot(
    PDO $pdo,
    string $studentId,
    string $studentInstitute,
    string $studentSchoolYear,
    string $studentSemester,
    int $electionId,
    $votesInput,
    ?string $now = null
): array {
    if ($electionId <= 0) {
        return ['ok' => false, 'error' => 'Invalid election selected.'];
    }
    if (!is_array($votesInput) || empty($votesInput)) {
        return ['ok' => false, 'error' => 'No valid votes were submitted. Please select at least one candidate.'];
    }

    $now = $now ?? date('Y-m-d H:i:s');
    $isMySql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql');

    try {
        $pdo->beginTransaction();

        // Lock student row on MySQL to serialize concurrent submissions
        $lockSql = 'SELECT student_id, status, school_year, semester, institute_name FROM student WHERE student_id = ?' . ($isMySql ? ' FOR UPDATE' : '');
        $lockStmt = $pdo->prepare($lockSql);
        $lockStmt->execute([$studentId]);
        $studentRow = $lockStmt->fetch(PDO::FETCH_ASSOC);

        if (!$studentRow || ($studentRow['status'] ?? '') !== 'active') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Your student account is not active.'];
        }

        // Verify election belongs to student's term and is active right now
        $elStmt = $pdo->prepare('SELECT election_id, name, start_at, end_at, school_year, semester FROM election WHERE election_id = ?');
        $elStmt->execute([$electionId]);
        $election = $elStmt->fetch(PDO::FETCH_ASSOC);

        if (!$election || $election['school_year'] !== $studentSchoolYear || $election['semester'] !== $studentSemester) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'You cannot submit a ballot for an election outside your school year/semester.'];
        }

        if ($now < $election['start_at'] || $now > $election['end_at']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This election is not currently active. Voting is only allowed during the election period.'];
        }

        // Re-check double vote inside transaction
        $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM ballot WHERE election_id = ? AND student_id = ?');
        $checkStmt->execute([$electionId, $studentId]);
        if ((int)$checkStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'already_voted' => true, 'error' => 'You have already voted in this election.'];
        }

        // Validate every vote BEFORE inserting ballot
        $validateStmt = $pdo->prepare("
            SELECT
                c.candidate_id,
                p.position_name,
                s.first_name,
                s.middle_name,
                s.last_name,
                pa.party_name
            FROM candidate c
            JOIN positions p ON c.position_id = p.position_id
            JOIN student s ON c.student_id = s.student_id
            LEFT JOIN party pa ON c.party_id = pa.party_id
            WHERE c.candidate_id = ?
              AND c.position_id = ?
              AND c.election_id = ?
              AND c.approved = 1
              AND (
                    LOWER(p.position_name) IN ('president', 'vice president')
                 OR (LOWER(p.position_name) IN ('senator', 'governor', 'vice governor') AND s.institute_name = ?)
              )
            LIMIT 1
        ");

        $validatedVotes = [];
        $selections = [];
        $seenPositions = [];

        foreach ($votesInput as $positionIdRaw => $candidateIdRaw) {
            $positionId = (int)$positionIdRaw;
            $candidateId = (int)$candidateIdRaw;
            if ($candidateId <= 0) {
                continue;
            }
            if (isset($seenPositions[$positionId])) {
                continue;
            }
            $validateStmt->execute([$candidateId, $positionId, $electionId, $studentInstitute]);
            $cand = $validateStmt->fetch(PDO::FETCH_ASSOC);
            if (!$cand) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Invalid or ineligible vote detected. Your ballot was not submitted.'];
            }
            $seenPositions[$positionId] = true;
            $validatedVotes[] = ['position_id' => $positionId, 'candidate_id' => $candidateId];
            $selections[] = [
                'candidate_id' => (int)$cand['candidate_id'],
                'position_name' => $cand['position_name'],
                'candidate_name' => trim($cand['first_name'] . ' ' . (!empty($cand['middle_name']) ? $cand['middle_name'] . ' ' : '') . $cand['last_name']),
                'party_name' => $cand['party_name'],
            ];
        }

        if (empty($validatedVotes)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No valid votes were submitted. Please select at least one candidate.'];
        }

        $signatureHash = ballot_signature_hash($studentId, $electionId);
        $insBallot = $pdo->prepare('INSERT INTO ballot (election_id, student_id, submitted_at, signature_hash) VALUES (?, ?, ?, ?)');
        $insBallot->execute([$electionId, $studentId, $now, $signatureHash]);
        $ballotId = (int)$pdo->lastInsertId();

        $insVote = $pdo->prepare('INSERT INTO vote (ballot_id, position_id, candidate_id, cast_at) VALUES (?, ?, ?, ?)');
        foreach ($validatedVotes as $v) {
            $insVote->execute([$ballotId, $v['position_id'], $v['candidate_id'], $now]);
        }

        $pdo->commit();

        usort($selections, static function (array $a, array $b): int {
            $pa = position_priority($a['position_name']);
            $pb = position_priority($b['position_name']);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            return strcasecmp($a['candidate_name'], $b['candidate_name']);
        });

        return [
            'ok' => true,
            'ballot_id' => $ballotId,
            'election_name' => $election['name'] ?? '',
            'submitted_at' => $now,
            'selections' => $selections,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('validate_and_cast_ballot error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'An error occurred while submitting your ballot. Please try again.'];
    }
}
