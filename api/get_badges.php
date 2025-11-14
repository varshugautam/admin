<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../include/db_connect.php';

// --------------------------------------------
// 1. Fetch existing badges from database (MySQLi)
// --------------------------------------------
$db_badges = [];
$q = mysqli_query($conn, "
    SELECT 
        b.id AS badge_id,
        bl.name AS block_name,
        b.badge_type,
        b.reason,
        b.awarded_date
    FROM badges b
    JOIN blocks bl ON b.block_id = bl.id
    ORDER BY b.awarded_date DESC
");
while ($r = mysqli_fetch_assoc($q)) {
    $db_badges[] = $r;
}

// --------------------------------------------
// 2. Auto-generated badges based on performance (PDO)
// --------------------------------------------
$auto_badges = [];

$total_audits = $pdo->query("SELECT COUNT(*) FROM audits")->fetchColumn();
$avg_score = $pdo->query("SELECT ROUND(AVG(score),1) FROM audits")->fetchColumn();

if ($total_audits >= 1) {
    $auto_badges[] = [
        "name" => "First Audit Completed",
        "icon" => "fa-medal",
        "criteria" => "At least 1 audit completed"
    ];
}
if ($avg_score >= 80) {
    $auto_badges[] = [
        "name" => "Excellence Badge",
        "icon" => "fa-trophy",
        "criteria" => "Average score ≥ 80"
    ];
}
if ($total_audits >= 10) {
    $auto_badges[] = [
        "name" => "Consistency Award",
        "icon" => "fa-award",
        "criteria" => "10 or more audits completed"
    ];
}

// --------------------------------------------
// 3. Combine both sets of badges
// --------------------------------------------
$response = [
    "db_badges" => $db_badges,
    "auto_badges" => $auto_badges,
    "summary" => [
        "total_audits" => (int)$total_audits,
        "average_score" => (float)$avg_score
    ]
];

// --------------------------------------------
// 4. Return JSON response
// --------------------------------------------
echo json_encode($response);
?>
