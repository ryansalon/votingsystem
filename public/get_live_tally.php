<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../lib/tally.php';
require_role(['admin', 'staff'], true);

header('Content-Type: application/json');

$election_id = isset($_GET['election_id']) ? (int)$_GET['election_id'] : 0;

if ($election_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid election ID']);
    exit;
}

try {
    $tallyData = get_election_tally($pdo, $election_id);
    if (!$tallyData['election']) {
        echo json_encode(['success' => false, 'message' => 'Election not found']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'total_votes' => $tallyData['total_votes'],
        'eligible_students' => $tallyData['eligible_students'],
        'voter_turnout' => $tallyData['voter_turnout'],
        'tally' => array_values($tallyData['vote_tally']),
        'recent_votes' => $tallyData['recent_votes'],
    ]);
} catch (PDOException $e) {
    error_log('Live tally query error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'An error occurred']);
}
