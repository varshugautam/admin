<?php
// =======================================================
// 5S MANAGEMENT SYSTEM - CELL LEADER DASHBOARD (FINAL STABLE)
// =======================================================

session_start();
include_once(__DIR__ . '/../include/db_connect.php');

// ✅ Restrict access to cell leader only
if (!isset($_SESSION['user']) || strtolower($_SESSION['user']['role']) !== 'cell_leader') {
    header("Location: ../auth/login.php");
    exit;
}

$user = $_SESSION['user'];
$cell_id = $user['cell_id'] ?? 0;
$cell_leader_name = $user['name'] ?? 'Cell Leader';
$error = "";
$notify = "";

// =======================================================
// ✅ Handle "Report Solved" submission
// =======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['report_id'])) {
    $report_id = intval($_POST['report_id']);
    $rating = intval($_POST['rating']);

    if (!empty($_FILES['after_photo']['name'])) {
        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['after_photo']['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed_ext)) {
            $error = "⚠️ Invalid image format. Only JPG, PNG, or WEBP allowed.";
        } else {
            $uploadDir = '../uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $newFileName = 'after_' . time() . '_' . rand(100, 999) . '.' . $ext;
            $uploadPath = $uploadDir . $newFileName;

            if (move_uploaded_file($_FILES['after_photo']['tmp_name'], $uploadPath)) {
                $stmt = $pdo->prepare("
                    UPDATE reports 
                    SET after_photo=?, rating=?, status='Solved', updated_at=NOW() 
                    WHERE id=? AND cell_id=?
                ");
                $stmt->execute(['uploads/' . $newFileName, $rating, $report_id, $cell_id]);
                $notify = "✅ Report resolved successfully!";
            } else {
                $error = "❌ Failed to upload the image!";
            }
        }
    } else {
        $error = "⚠️ Please upload an After Photo before submitting.";
    }
}

// =======================================================
// ✅ Fetch reports for this cell leader
// =======================================================
try {
    $stmt = $pdo->prepare("
        SELECT r.id, r.department_id, d.name AS department_name,
               r.before_photo, r.after_photo, r.rating, r.status, r.created_at
        FROM reports r
        JOIN departments d ON r.department_id = d.id
        WHERE r.cell_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$cell_id]);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Stats
    $pending = $pdo->prepare("SELECT COUNT(*) FROM reports WHERE cell_id=? AND status='SentToCell'");
    $pending->execute([$cell_id]);
    $pending_count = $pending->fetchColumn();

    $solved = $pdo->prepare("SELECT COUNT(*) FROM reports WHERE cell_id=? AND status='Solved'");
    $solved->execute([$cell_id]);
    $solved_count = $solved->fetchColumn();

    $total_reports = count($reports);

} catch (Exception $e) {
    $error = "⚠️ Database Error: " . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cell Leader Dashboard | 5S Management System</title>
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
a.logout {
    position: absolute;
    right: 20px;
    top: 15px;
    background: #e74c3c;
    color: white;
    padding: 8px 15px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 14px;
}
a.logout:hover { background: #c0392b; }

.container {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}
h1 {
    color: #1f4037;
    margin-bottom: 10px;
}
.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-top: 20px;
}
.card {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}
.card h3 { color: #1f4037; margin-bottom: 10px; }
.card p { font-size: 28px; font-weight: bold; color: #333; }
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
input[type="file"], input[type="number"] {
    width: 100%;
    padding: 6px;
    margin-bottom: 5px;
    border: 1px solid #ccc;
    border-radius: 6px;
}
button {
    background: #1f4037;
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
}
button:hover { background: #166e4d; }
.error, .notify {
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
}
.error {
    background: #ffecec;
    color: #c0392b;
    border: 1px solid #e0a1a1;
}
.notify {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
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
    <h2>Welcome, <?= htmlspecialchars($cell_leader_name); ?> 🧩 (Cell Leader)</h2>
    <a href="../auth/logout.php" class="logout">Logout</a>
</header>

<div class="container">
    <h1>Cell Leader Dashboard</h1>
    <p>Monitor and resolve reports assigned to your cell with photos and ratings.</p>

    <?php if (!empty($notify)): ?><div class="notify"><?= htmlspecialchars($notify); ?></div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="error"><?= htmlspecialchars($error); ?></div><?php endif; ?>

    <div class="cards">
        <div class="card"><h3>Pending Reports</h3><p><?= $pending_count ?? 0; ?></p></div>
        <div class="card"><h3>Solved Reports</h3><p><?= $solved_count ?? 0; ?></p></div>
        <div class="card"><h3>Total Reports</h3><p><?= $total_reports ?? 0; ?></p></div>
    </div>

    <h2 style="margin-top:30px; color:#1f4037;">🗂 Reports Assigned to Your Cell</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Department</th>
                <th>Before Photo</th>
                <th>After Photo</th>
                <th>Rating</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!empty($reports)): ?>
            <?php foreach ($reports as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['id']); ?></td>
                    <td><?= htmlspecialchars($r['department_name']); ?></td>
                    <td>
                        <?php if ($r['before_photo']): ?>
                            <img src="../<?= htmlspecialchars($r['before_photo']); ?>" width="60" height="60" style="border-radius:6px;">
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['after_photo']): ?>
                            <img src="../<?= htmlspecialchars($r['after_photo']); ?>" width="60" height="60" style="border-radius:6px;">
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($r['rating'] ?? '-'); ?></td>
                    <td>
                        <?php
                        switch ($r['status']) {
                            case 'SentToCell': echo '<span style="color:#f39c12;">Pending</span>'; break;
                            case 'Solved': echo '<span style="color:#27ae60;">Solved</span>'; break;
                            case 'Abnormal': echo '<span style="color:#e74c3c;">Abnormal</span>'; break;
                            default: echo htmlspecialchars($r['status']);
                        }
                        ?>
                    </td>
                    <td>
                        <?php if ($r['status'] == 'SentToCell'): ?>
                            <form method="POST" enctype="multipart/form-data" style="margin:0;">
                                <input type="hidden" name="report_id" value="<?= $r['id']; ?>">
                                <input type="file" name="after_photo" accept="image/*" required>
                                <input type="number" name="rating" min="1" max="5" placeholder="Rate (1-5)" required>
                                <button type="submit">Resolve</button>
                            </form>
                        <?php else: ?>
                            <span style="color:gray;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="7">No reports assigned to your cell.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<footer>
    <p>© 2025 5S Management System | Cell Leader Panel</p>
</footer>
</body>
</html>
