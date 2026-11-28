<?php
declare(strict_types=1);

/**
 * Shared election voter registry snapshot helpers (used by election.php & students.php).
 */

function registryDir(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'registry_docs';
}

function registryPaths(string $school_year, string $semester): array
{
    $safe_sy = preg_replace('/[^0-9\-]/', '', $school_year);
    $safe_sem = preg_replace('/[^A-Za-z0-9]/', '', $semester);
    $dir = registryDir();
    return [
        'dir' => $dir,
        'json' => $dir . DIRECTORY_SEPARATOR . "registry_{$safe_sy}_{$safe_sem}.jsonl",
        'html' => $dir . DIRECTORY_SEPARATOR . "registry_{$safe_sy}_{$safe_sem}.html",
        'title' => "Election Registry — {$school_year} — {$semester}",
    ];
}

function renderRegistryHtml(string $title, array $records): string
{
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        body { font-family: Arial, sans-serif; background:#f7fafc; padding: 24px; color:#1f2937; }
        h1 { margin-bottom: 8px; }
        .meta { color:#4b5563; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; font-size: 14px; text-align: left; }
        th { background: #0f766e; color: white; }
        tr:nth-child(even) { background: #f9fafb; }
        .status-active { color: #16a34a; font-weight: 600; }
        .status-inactive { color: #dc2626; font-weight: 600; }
    </style>
</head>
<body>
    <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
    <div class="meta">Generated at <?= htmlspecialchars(date('Y-m-d H:i:s'), ENT_QUOTES, 'UTF-8') ?> | Locked snapshot</div>
    <table>
        <thead>
            <tr>
                <th>Student ID</th>
                <th>Full Name</th>
                <th>Institute</th>
                <th>Program</th>
                <th>Year Level</th>
                <th>Semester</th>
                <th>School Year</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($records)): ?>
                <tr><td colspan="8">No students registered for this election yet.</td></tr>
            <?php else: ?>
                <?php foreach ($records as $rec): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($rec['student_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['institute'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['program'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['year_level'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['semester'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)($rec['school_year'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="<?= (isset($rec['status']) && strtolower((string)$rec['status']) === 'active') ? 'status-active' : 'status-inactive' ?>">
                            <?= htmlspecialchars((string)($rec['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
<?php
    return (string)ob_get_clean();
}

function snapshotStudentsForElection(PDO $pdo, string $school_year, string $semester): array
{
    $stmt = $pdo->prepare('SELECT student_id, first_name, middle_name, last_name, institute_name, program_name, year_level, semester, school_year, status FROM student WHERE school_year = :sy AND semester = :sem');
    $stmt->execute(['sy' => $school_year, 'sem' => $semester]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $records = [];
    foreach ($rows as $row) {
        $middle_initial = empty($row['middle_name']) ? '' : ' ' . strtoupper(substr((string)$row['middle_name'], 0, 1)) . '.';
        $records[] = [
            'student_id' => $row['student_id'],
            'full_name' => trim(($row['last_name'] ?? '') . ', ' . ($row['first_name'] ?? '') . $middle_initial),
            'institute' => $row['institute_name'],
            'program' => $row['program_name'],
            'year_level' => $row['year_level'],
            'semester' => $row['semester'],
            'school_year' => $row['school_year'],
            'status' => $row['status'],
        ];
    }
    return $records;
}

function ensureRegistryDocument(PDO $pdo, string $school_year, string $semester): void
{
    $paths = registryPaths($school_year, $semester);
    if (!is_dir($paths['dir'])) {
        mkdir($paths['dir'], 0775, true);
    }
    if (file_exists($paths['json']) && file_exists($paths['html'])) {
        return;
    }
    $records = snapshotStudentsForElection($pdo, $school_year, $semester);
    $jsonContent = '';
    foreach ($records as $rec) {
        $jsonContent .= json_encode($rec) . PHP_EOL;
    }
    file_put_contents($paths['json'], $jsonContent, LOCK_EX);
    file_put_contents($paths['html'], renderRegistryHtml($paths['title'], $records), LOCK_EX);
}

function appendStudentToRegistry(array $studentData, string $school_year, string $semester): void
{
    $paths = registryPaths($school_year, $semester);
    if (!is_dir($paths['dir'])) {
        mkdir($paths['dir'], 0775, true);
    }
    if (!file_exists($paths['json'])) {
        file_put_contents($paths['json'], '', LOCK_EX);
    }
    $record = [
        'student_id' => $studentData['student_id'],
        'full_name' => $studentData['full_name'],
        'institute' => $studentData['institute_name'],
        'program' => $studentData['program_name'],
        'year_level' => $studentData['year_level'],
        'semester' => $semester,
        'school_year' => $school_year,
        'status' => $studentData['status'] ?? 'active',
    ];
    file_put_contents($paths['json'], json_encode($record) . PHP_EOL, FILE_APPEND | LOCK_EX);
    $lines = file($paths['json'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $records = [];
    foreach ($lines as $line) {
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $records[] = $decoded;
        }
    }
    file_put_contents($paths['html'], renderRegistryHtml($paths['title'], $records), LOCK_EX);
}

function electionExistsForTerm(PDO $pdo, string $school_year, string $semester): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM election WHERE school_year = :sy AND semester = :sem');
    $stmt->execute(['sy' => $school_year, 'sem' => $semester]);
    return (int)$stmt->fetchColumn() > 0;
}
