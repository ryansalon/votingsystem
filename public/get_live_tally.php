<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_role(['admin', 'staff']);

header('Content-Type: application/json');

$election_id = isset($_GET['election_id']) ? intval($_GET['election_id']) : 0;

if ($election_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid election ID']);
    exit;
}

try {
    // 1. Get total votes cast
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT ballot_id) as total FROM ballot WHERE election_id = ?");
    $stmt->execute([$election_id]);
    $total_votes = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // 2. Get total number of students
    $total_students = $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
    $voter_turnout = $total_students > 0 ? round(($total_votes / $total_students) * 100, 2) : 0;
    
    // 3. Get detailed vote tally
    $stmt = $pdo->prepare("
        SELECT 
            p.position_id,
            p.position_name,
            c.candidate_id,
            CONCAT(s.first_name, ' ', COALESCE(s.middle_name, ''), ' ', s.last_name) AS candidate_name,
            s.year_level,
            s.program_name,
            pt.party_name,
            pt.acronym,
            c.photo_url,
            COUNT(v.vote_id) AS vote_count
        FROM positions p
        LEFT JOIN candidate c ON p.position_id = c.position_id AND c.election_id = ? AND c.approved = 1
        LEFT JOIN student s ON c.student_id = s.student_id
        LEFT JOIN party pt ON c.party_id = pt.party_id
        LEFT JOIN vote v ON c.candidate_id = v.candidate_id 
            AND v.ballot_id IN (SELECT ballot_id FROM ballot WHERE election_id = ?)
        WHERE p.position_id IN (SELECT DISTINCT position_id FROM candidate WHERE election_id = ?)
        GROUP BY p.position_id, c.candidate_id
        ORDER BY 
            CASE 
                WHEN LOWER(p.position_name) = 'president' THEN 1
                WHEN LOWER(p.position_name) = 'vice president' THEN 2
                WHEN LOWER(p.position_name) = 'senator' THEN 3
                ELSE 99
            END,
            p.position_name,
            vote_count DESC
    ");
    $stmt->execute([$election_id, $election_id, $election_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $vote_tally = [];
    
    // Organize data
    foreach ($results as $row) {
        $position_id = $row['position_id'];
        if (!isset($vote_tally[$position_id])) {
            $vote_tally[$position_id] = [
                'position_name' => $row['position_name'],
                'total_votes' => 0,
                'candidates' => []
            ];
        }
        
        if ($row['candidate_id']) {
            $vote_tally[$position_id]['candidates'][] = [
                'candidate_id' => $row['candidate_id'],
                'candidate_name' => $row['candidate_name'] ?? 'Unknown Candidate',
                'year_level' => $row['year_level'],
                'program_name' => $row['program_name'],
                'party_name' => $row['party_name'],
                'acronym' => $row['acronym'],
                'photo_url' => $row['photo_url'],
                'vote_count' => $row['vote_count'],
                'percentage' => 0
            ];
            
            $vote_tally[$position_id]['total_votes'] += $row['vote_count'];
        }
    }
    
    // Calculate percentages and check for draws
    foreach ($vote_tally as $position_id => $position_data) {
        $position_total = $position_data['total_votes'];
        
        // Find highest vote count
        $max_votes = 0;
        foreach ($position_data['candidates'] as $c) {
            if ($c['vote_count'] > $max_votes) {
                $max_votes = $c['vote_count'];
            }
        }
        
        $leaders_count = 0;
        foreach ($vote_tally[$position_id]['candidates'] as $index => $candidate) {
            $percentage = $position_total > 0 ? round(($candidate['vote_count'] / $position_total) * 100, 2) : 0;
            $vote_tally[$position_id]['candidates'][$index]['percentage'] = $percentage;
            
            if ($max_votes > 0 && $candidate['vote_count'] == $max_votes) {
                $leaders_count++;
            }
        }
        
        $vote_tally[$position_id]['is_draw'] = ($leaders_count > 1);
    }
    
    // Convert associative array to indexed array for JSON
    $formatted_tally = array_values($vote_tally);

    // 4. Get recent votes
    // Vote secrecy: return only ballot timestamps - no voter names or student IDs.
    $stmt = $pdo->prepare("
        SELECT 
            b.submitted_at
        FROM ballot b
        WHERE b.election_id = ?
        ORDER BY b.submitted_at DESC
        LIMIT 10
    ");
    $stmt->execute([$election_id]);
    $recent_votes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'total_votes' => $total_votes,
        'voter_turnout' => $voter_turnout,
        'tally' => $formatted_tally,
        'recent_votes' => $recent_votes
    ]);

} catch (PDOException $e) {
    error_log("Live tally query error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'An error occurred']);
}
