<?php
// =======================================================
// 5S MANAGEMENT SYSTEM - ZONE REPORT VIEW PAGE (FINAL)
// =======================================================

session_start();
include_once(__DIR__ . '/../include/db_connect.php');

// ✅ Only Zone Leaders allowed
if (!isset($_SESSION['user']) || strtolower($_SESSION['user']['role']) !== 'zone_leader') {
    header("Location: ../auth/login.php");
    exit;
}

$zone_leader_name = $_SESSION['user']['name'] ?? 'Zone Leader';
$zone_name = $_SESSION['user']['zone'] ?? '';
$error = "";
$reports = [];
$cell_name = "";

// =======================================================
// ✅ Validate input
// =======================================================
if (!isset($_GET['cell_id']) || !is_numeric($_GET['cell_id'])) {
    $error = "⚠️ Invalid cell selected.";
} else {
    $cell_id = intval($_GET['cell_id']);

    try {
        // Fetch cell info
        $stmtCell = $pdo->prepare("SELECT name, zone_name FROM cells WHERE id=?");
        $stmtCell->execute([$cell_id]);
        $cell = $stmtCell->fetch(PDO::FETCH_ASSOC);

        if (!$cell) {
            $error = "❌ Cell not found in database.";
        } else {
            $cell_name = $cell['name'];

            // Fetch all reports for this cell
            $stmt = $pdo->prepare("
                SELECT r.id, d.name AS department_name, r.before_photo, r.after_photo, 
                       r.rating, r.status, r.created_at, r.updated_at
                FROM reports r
                JOIN departments d ON r.department_id = d.id
                WHERE r.cell_id = ?
                ORDER BY r.created_at DESC
            ");
            $stmt->execute([$cell_id]);
            $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        $error = "⚠️ Database Error: " . htmlspecialchars($e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Zone Reports | 5S Management System</title>
<style>
body {
    font-family: 'Poppins', sans-serif;
    background: #f4f7f8;
    margin: 0;
    padding: 0;
}
header {
    background: #1f4037;
    color: white;
    padding: 15px 30px;
    text-align: center;
    position: relative;
}
header h2 { margin: 0; }
a.logout, a.back {
    position: absolute;
    top: 15px;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 14px;
}
a.logout {
    right: 20px;
    background: #e74c3c;
    color: white;
}
a.logout:hover { background: #c0392b; }
a.back {
    left: 20px;
    background: #2980b9;
    color: white;
}
a.back:hover { background: #1f6390; }

.container {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}
h1 {
    color: #1f4037;
    margin-bottom: 10px;
}
table {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    margin-top: 30px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}
th, td {
    padding: 12px 15px;
    border-bottom: 1px solid #ddd;
    text-align: center;
}
th { background: #1f4037; color: white; }
tr:hover { background: #f1f1f1; }
img {
    width: 70px;
    height: 70px;
    border-radius: 6px;
    object-fit: cover;
}
.status {
    padding: 5px 10px;
    border-radius: 6px;
    font-weight: bold;
}
.status.pending { background: #f39c12; color: white; }
.status.solved { background: #27ae60; color: white; }
.status.abnormal { background: #e74c3c; color: white; }
.error {
    background: #ffecec;
    color: #c0392b;
    padding: 10px;
    border-radius: 6px;
    border: 1px solid #e0a1a1;
    margin-bottom: 15px;
}
footer {
    background: #1f4037;
    color: white;
    text-align: center;
    padding: 15px;
    margin-top: 50px;
}
</style>
</head>
<body>
<header>
    <h2>Welcome, <?= htmlspecialchars($zone_leader_name); ?> 🧭 (Zone Leader)</h2>
    <a href="admin_dashboard.php" class="back">⬅ Back</a>
    <a href="../auth/logout.php" class="logout">Logout</a>
</header>

<div class="container">
    <h1>Reports for Cell: <?= htmlspecialchars($cell_name); ?></h1>
    <p>Below are the reports from this cell under your zone (<?= htmlspecialchars($zone_name); ?>).</p>

    <?php if (!empty($error)): ?>
        <div class="error"><?= htmlspecialchars($error); ?></div>
    <?php elseif (empty($reports)): ?>
        <p>No reports found for this cell yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Report ID</th>
                    <th>Department</th>
                    <th>Before Photo</th>
                    <th>After Photo</th>
                    <th>Rating</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Updated</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reports as $r): ?>
                    <tr>
                        <td><?= htmlspecialchars($r['id']); ?></td>
                        <td><?= htmlspecialchars($r['department_name']); ?></td>
                        <td>
                            <?php if ($r['before_photo']): ?>
                                <img src="../<?= htmlspecialchars($r['before_photo']); ?>" alt="Before">
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r['after_photo']): ?>
                                <img src="../<?= htmlspecialchars($r['after_photo']); ?>" alt="After">
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($r['rating'] ?? '-'); ?></td>
                        <td>
                            <?php
                                $status = strtolower($r['status']);
                                if ($status == 'senttocell') echo "<span class='status pending'>Pending</span>";
                                elseif ($status == 'solved') echo "<span class='status solved'>Solved</span>";
                                elseif ($status == 'abnormal') echo "<span class='status abnormal'>Abnormal</span>";
                                else echo htmlspecialchars($r['status']);
                            ?>
                        </td>
                        <td><?= htmlspecialchars($r['created_at']); ?></td>
                        <td><?= htmlspecialchars($r['updated_at'] ?? '-'); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<footer>
    <p>© 2025 5S Management System | Zone Leader Report View</p>
</footer>
</body>
</html>
