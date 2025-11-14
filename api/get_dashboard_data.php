<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../include/db_connect.php';

// --------------------------------------------
// Optional department filter
// --------------------------------------------
$department = isset($_GET['department']) ? trim($_GET['department']) : '';

// --------------------------------------------
// 1. Totals summary
// --------------------------------------------
$totals = [];

// use mysqli for simple counts
$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM blocks");
$totals['blocks'] = mysqli_fetch_assoc($q)['c'] ?? 0;

$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM zones");
$totals['zones'] = mysqli_fetch_assoc($q)['c'] ?? 0;

$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM cells");
$totals['cells'] = mysqli_fetch_assoc($q)['c'] ?? 0;

$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM audits");
$totals['audits'] = mysqli_fetch_assoc($q)['c'] ?? 0;

$q = mysqli_query($conn, "SELECT COUNT(*) AS c FROM audits WHERE status='completed'");
$totals['completed_audits'] = mysqli_fetch_assoc($q)['c'] ?? 0;

// overall average score
$q = mysqli_query($conn, "SELECT IFNULL(AVG(score),0) AS avg_score FROM audits");
$totals['avg_score'] = round(mysqli_fetch_assoc($q)['avg_score'] ?? 0, 2);

// --------------------------------------------
// 2. Scores grouped by department (Bar Chart)
// --------------------------------------------
$dept_names = [];
$dept_scores = [];

$dept_query = "
    SELECT b.department, AVG(a.score) AS avg_score
    FROM audits a
    JOIN blocks b ON a.block_id = b.id
    GROUP BY b.department
";

$q = mysqli_query($conn, $dept_query);
while ($r = mysqli_fetch_assoc($q)) {
    $dept_names[] = $r['department'] ?? 'Unknown';
    $dept_scores[] = round($r['avg_score'], 2);
}

// --------------------------------------------
// 3. Audits completion pie data
// --------------------------------------------
$pie = ['labels' => [], 'data' => []];
$q = mysqli_query($conn, "SELECT status, COUNT(*) AS c FROM audits GROUP BY status");
while ($r = mysqli_fetch_assoc($q)) {
    $pie['labels'][] = $r['status'];
    $pie['data'][] = (int)$r['c'];
}

// --------------------------------------------
// 4. Latest badges list
// --------------------------------------------
$badges = [];
$q = mysqli_query($conn, "
    SELECT b.id AS badge_id, bl.name AS block_name, b.badge_type, b.reason, b.awarded_date
    FROM badges b
    JOIN blocks bl ON b.block_id = bl.id
    ORDER BY b.awarded_date DESC
    LIMIT 50
");
while ($r = mysqli_fetch_assoc($q)) {
    $badges[] = $r;
}

// --------------------------------------------
// 5. Department Summary (PDO) — optional filter
// --------------------------------------------
$where = $department ? "WHERE b.department = :dept" : "";
$sql = "
    SELECT 
        COUNT(*) AS total_audits,
        SUM(a.status='pending') AS pending,
        SUM(a.status='completed') AS completed,
        ROUND(AVG(a.score),1) AS average_score
    FROM audits a
    JOIN blocks b ON a.block_id = b.id
    $where
";

$stmt = $pdo->prepare($sql);
if ($department) $stmt->bindValue(':dept', $department);
$stmt->execute();
$data = $stmt->fetch(PDO::FETCH_ASSOC);

// Chart data by block
$chartSql = "
    SELECT bl.name AS block_name, ROUND(AVG(a.score),1) AS avg_score 
    FROM audits a
    JOIN blocks bl ON a.block_id = bl.id
    " . ($department ? "WHERE bl.department = :dept" : "") . "
    GROUP BY bl.name
    ORDER BY bl.name
";
$chartStmt = $pdo->prepare($chartSql);
if ($department) $chartStmt->bindValue(':dept', $department);
$chartStmt->execute();
$chartData = $chartStmt->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------
// Final JSON Response
// --------------------------------------------
echo json_encode([
    'totals' => $totals,
    'departments' => [
        'labels' => $dept_names,
        'scores' => $dept_scores
    ],
    'pie' => $pie,
    'badges' => $badges,
    'summary' => [
        'total_audits' => $data['total_audits'] ?? 0,
        'pending' => $data['pending'] ?? 0,
        'completed' => $data['completed'] ?? 0,
        'average_score' => $data['average_score'] ?? 0,
        'chart_labels' => array_column($chartData, 'block_name'),
        'chart_values' => array_map('floatval', array_column($chartData, 'avg_score'))
    ]
]);
?>
