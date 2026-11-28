<?php
declare(strict_types=1);

/**
 * Shared vote tally, term-eligible turnout, and winner calculation.
 * Prevents 0-vote bogus winners and uses active students matching the election term.
 */

function get_election_tally(PDO $pdo, int $electionId): array
{
    $empty = [
        'election' => null,
        'total_votes' => 0,
        'eligible_students' => 0,
        'voter_turnout' => 0.0,
        'vote_tally' => [],
        'winners' => [],
        'recent_votes' => [],
    ];

    if ($electionId <= 0) {
        return $empty;
    }

    $elStmt = $pdo->prepare('SELECT * FROM election WHERE election_id = ?');
    $elStmt->execute([$electionId]);
    $election = $elStmt->fetch(PDO::FETCH_ASSOC);
    if (!$election) {
        return $empty;
    }

    // 1. Total ballots submitted for this election
    $bStmt = $pdo->prepare('SELECT COUNT(DISTINCT ballot_id) FROM ballot WHERE election_id = ?');
    $bStmt->execute([$electionId]);
    $totalVotes = (int)$bStmt->fetchColumn();

    // 2. Eligible active students matching this election's school year & semester
    $sStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM student
        WHERE status = 'active'
          AND school_year = ?
          AND semester = ?
    ");
    $sStmt->execute([$election['school_year'], $election['semester']]);
    $eligibleStudents = (int)$sStmt->fetchColumn();
    $voterTurnout = $eligibleStudents > 0 ? round(($totalVotes / $eligibleStudents) * 100, 2) : 0.0;

    // 3. Votes per approved candidate grouped by position
    $tStmt = $pdo->prepare("
        SELECT
            p.position_id,
            p.position_name,
            c.candidate_id,
            s.first_name,
            s.middle_name,
            s.last_name,
            s.year_level,
            s.program_name,
            pt.party_name,
            pt.acronym,
            c.photo_url,
            COUNT(v.vote_id) AS vote_count
        FROM positions p
        JOIN candidate c ON p.position_id = c.position_id AND c.election_id = ? AND c.approved = 1
        LEFT JOIN student s ON c.student_id = s.student_id
        LEFT JOIN party pt ON c.party_id = pt.party_id
        LEFT JOIN vote v ON c.candidate_id = v.candidate_id
            AND v.ballot_id IN (SELECT ballot_id FROM ballot WHERE election_id = ?)
        GROUP BY p.position_id, p.position_name, c.candidate_id, s.first_name, s.middle_name, s.last_name, s.year_level, s.program_name, pt.party_name, pt.acronym, c.photo_url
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
            vote_count DESC,
            s.last_name ASC
    ");
    $tStmt->execute([$electionId, $electionId]);
    $rows = $tStmt->fetchAll(PDO::FETCH_ASSOC);

    $voteTally = [];
    foreach ($rows as $row) {
        $pid = (int)$row['position_id'];
        if (!isset($voteTally[$pid])) {
            $voteTally[$pid] = [
                'position_id' => $pid,
                'position_name' => $row['position_name'],
                'total_votes' => 0,
                'is_draw' => false,
                'candidates' => [],
            ];
        }
        $candName = trim(($row['first_name'] ?? '') . ' ' . (!empty($row['middle_name']) ? $row['middle_name'] . ' ' : '') . ($row['last_name'] ?? ''));
        $vc = (int)$row['vote_count'];
        $voteTally[$pid]['candidates'][] = [
            'candidate_id' => (int)$row['candidate_id'],
            'candidate_name' => $candName !== '' ? $candName : 'Unknown Candidate',
            'year_level' => $row['year_level'],
            'program_name' => $row['program_name'],
            'party_name' => $row['party_name'],
            'acronym' => $row['acronym'],
            'photo_url' => $row['photo_url'],
            'vote_count' => $vc,
            'percentage' => 0.0,
        ];
        $voteTally[$pid]['total_votes'] += $vc;
    }

    $winners = [];
    foreach ($voteTally as $pid => $pdata) {
        $posTotal = $pdata['total_votes'];
        $maxVotes = 0;
        foreach ($pdata['candidates'] as $idx => $c) {
            $pct = $posTotal > 0 ? round(($c['vote_count'] / $posTotal) * 100, 2) : 0.0;
            $voteTally[$pid]['candidates'][$idx]['percentage'] = $pct;
            if ($c['vote_count'] > $maxVotes) {
                $maxVotes = $c['vote_count'];
            }
        }
        if ($maxVotes > 0) {
            $top = array_values(array_filter(
                $voteTally[$pid]['candidates'],
                static fn(array $c): bool => $c['vote_count'] === $maxVotes
            ));
            $voteTally[$pid]['is_draw'] = count($top) > 1;
            $winners[$pid] = [
                'position_name' => $pdata['position_name'],
                'winners' => $top,
            ];
        }
    }

    // 4. Recent anonymized ballot timestamps only
    $rStmt = $pdo->prepare('SELECT submitted_at FROM ballot WHERE election_id = ? ORDER BY submitted_at DESC LIMIT 10');
    $rStmt->execute([$electionId]);
    $recentVotes = $rStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'election' => $election,
        'total_votes' => $totalVotes,
        'eligible_students' => $eligibleStudents,
        'voter_turnout' => $voterTurnout,
        'vote_tally' => $voteTally,
        'winners' => $winners,
        'recent_votes' => $recentVotes,
    ];
}
