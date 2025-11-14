<?php
// =======================================================
// 5S MANAGEMENT SYSTEM - ADMIN DASHBOARD (Assign Auditors to Blocks + Departments)
// NOTE: This file intentionally preserves your original admin logic
// and ADDS a new section to assign auditors to a block + departments.
// =======================================================

session_start();
include_once(__DIR__ . '/../include/db_connect.php');

// ✅ Restrict access to Admin only
if (!isset($_SESSION['user']) || strtolower($_SESSION['user']['role']) !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

$admin_name = $_SESSION['user']['name'] ?? 'Administrator';
$error = "";
$success = "";

// =======================================================
// Blocks list (you already had this list in earlier versions)
// =======================================================
$blocks = [
    "IT Block",
    "IT Rear Block",
    "COE Block",
    "Main Block",
    "Turbo Block",
    "Skill Dept Block",
    "Canteen Block",
    "Common Area Block",
    "Impact Block",
    "Innovation Block"
];

// =======================================================
// Handle simple auditor->block assignment (existing behavior)
// This preserves your earlier behavior: when form sends 'auditor_id' + 'block'
// =======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auditor_id'], $_POST['block']) && empty($_POST['assign_depts'])) {
    $auditor_id = intval($_POST['auditor_id']);
    $block_name = trim($_POST['block']);

    try {
        $stmt = $pdo->prepare("UPDATE users SET zone = ? WHERE id = ? AND role = 'auditor'");
        $stmt->execute([$block_name, $auditor_id]);
        $success = "✅ Auditor assigned to $block_name successfully!";

        // Get assigned auditor details
        $getUser = $pdo->prepare("SELECT name, email FROM users WHERE id = ?");
        $getUser->execute([$auditor_id]);
        $user = $getUser->fetch(PDO::FETCH_ASSOC);

        // Add notification for the auditor
        $msg = "🎉 You have been assigned to <strong>$block_name</strong> by Admin.";
        $notify = $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $notify->execute([$auditor_id, $msg]);

        // Add notification for the zone leader (if exists)
        $getZL = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) = 'zone_leader' AND LOWER(zone) = LOWER(?) LIMIT 1");
        $getZL->execute([$block_name]);
        $zoneLeaderId = $getZL->fetchColumn();
        if ($zoneLeaderId) {
            $zlMsg = "🧭 A new auditor <strong>{$user['name']}</strong> has been assigned to your block <strong>$block_name</strong>.";
            $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")->execute([$zoneLeaderId, $zlMsg]);
        }

    } catch (Exception $e) {
        $error = "⚠️ Assignment failed: " . htmlspecialchars($e->getMessage());
    }
}

// =======================================================
// NEW: Handle auditor -> block + departments (multiple) assignment
// Form will submit: auditor_id, block, assign_depts=1, department_ids[]
// =======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_depts']) && $_POST['assign_depts'] == '1') {
    $auditor_id = intval($_POST['auditor_id'] ?? 0);
    $block_name = trim($_POST['block'] ?? '');
    $department_ids = $_POST['department_ids'] ?? [];

    if ($auditor_id <= 0 || $block_name === '' || !is_array($department_ids) || count($department_ids) === 0) {
        $error = "⚠️ Please select an auditor, a block, and at least one department.";
    } else {
        // sanitize department IDs
        $dept_ids_clean = array_map('intval', $department_ids);
        $dept_ids_clean = array_filter($dept_ids_clean, function($v){ return $v>0; });
        if (count($dept_ids_clean) === 0) {
            $error = "⚠️ Invalid departments selected.";
        } else {
            try {
                // Use transaction to keep DB consistent
                $pdo->beginTransaction();

                // 1) Update user's zone
                $stmt = $pdo->prepare("UPDATE users SET zone = ? WHERE id = ? AND role = 'auditor'");
                $stmt->execute([$block_name, $auditor_id]);

                // 2) Insert assignments (avoid duplicates via UNIQUE constraint)
                $ins = $pdo->prepare("INSERT INTO audit_assignments (auditor_id, department_id, block_name) VALUES (?, ?, ?)
                                       ON DUPLICATE KEY UPDATE assigned_at = CURRENT_TIMESTAMP, block_name = VALUES(block_name)");
                foreach ($dept_ids_clean as $did) {
                    $ins->execute([$auditor_id, $did, $block_name]);
                }

                // 3) Notifications: auditor & zone leader
                $getUser = $pdo->prepare("SELECT name, email FROM users WHERE id = ?");
                $getUser->execute([$auditor_id]);
                $user = $getUser->fetch(PDO::FETCH_ASSOC);

                $deptNamesStmt = $pdo->prepare("SELECT name FROM departments WHERE id = ?");
                $deptNames = [];
                foreach ($dept_ids_clean as $did) {
                    $deptNamesStmt->execute([$did]);
                    $dn = $deptNamesStmt->fetchColumn();
                    if ($dn) $deptNames[] = $dn;
                }
                $deptListStr = implode(', ', $deptNames);

                $msg = "🎉 You have been assigned to block <strong>$block_name</strong> for departments: <strong>$deptListStr</strong> by Admin.";
                $notify = $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $notify->execute([$auditor_id, $msg]);

                // zone leader notification (if exists)
                $getZL = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) = 'zone_leader' AND LOWER(zone) = LOWER(?) LIMIT 1");
                $getZL->execute([$block_name]);
                $zoneLeaderId = $getZL->fetchColumn();
                if ($zoneLeaderId) {
                    $zlMsg = "🧭 A new auditor <strong>{$user['name']}</strong> has been assigned to your block <strong>$block_name</strong> for departments: <strong>$deptListStr</strong>.";
                    $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")->execute([$zoneLeaderId, $zlMsg]);
                }

                $pdo->commit();
                $success = "✅ Auditor assigned to $block_name and departments ($deptListStr) successfully!";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "⚠️ Assignment failed: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// =======================================================
// Fetch Dashboard Statistics (unchanged)
// =======================================================
try {
    $userCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $auditCount = $pdo->query("SELECT COUNT(*) FROM audits")->fetchColumn();
    $normalCount = $pdo->query("SELECT COUNT(*) FROM audits WHERE LOWER(status) = 'normal'")->fetchColumn();
    $abnormalCount = $pdo->query("SELECT COUNT(*) FROM audits WHERE LOWER(status) = 'abnormal'")->fetchColumn();
} catch (Exception $e) {
    $error = "⚠️ Dashboard Error: " . htmlspecialchars($e->getMessage());
}

// =======================================================
// Fetch Auditors from DB
// =======================================================
try {
    $auditors = $pdo->query("SELECT id, name, email, zone FROM users WHERE LOWER(role) = 'auditor' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error = "⚠️ Data Load Error: " . htmlspecialchars($e->getMessage());
}

// =======================================================
// Fetch all departments (admin needs to choose from them)
// =======================================================
try {
    $departments = $pdo->query("SELECT id, name, zone FROM departments ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $departments = [];
    // do not override $error here necessarily
}

// =======================================================
// HTML / UI - we reuse your style and append new section
// =======================================================
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard | 5S Management System</title>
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
.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-top: 20px;
}
.card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    padding: 25px;
    text-align: center;
}
.card h3 { color: #1f4037; }
.card p { font-size: 30px; color: #333; margin: 10px 0 0; }
.success { background: #d4edda; color: #155724; padding: 10px; border-radius: 6px; margin-bottom: 10px; }
.error { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 6px; margin-bottom: 10px; }
table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    margin-top: 20px;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}
th, td {
    border-bottom: 1px solid #ddd;
    padding: 10px;
    text-align: center;
}
th { background: #1f4037; color: white; }
form.inline { display:flex; justify-content:center; align-items:center; gap:8px; flex-wrap:wrap; }
select, button, input[type="text"] {
    padding: 7px 10px;
    border-radius: 6px;
    border: 1px solid #ccc;
}
button { background: #1f4037; color: #fff; border:none; cursor:pointer; padding:8px 12px; }
button:hover { background:#166e4d; }
.assign-block { margin-top:30px; background:#fff;padding:18px;border-radius:10px;box-shadow:0 5px 15px rgba(0,0,0,0.06); }
.dept-list { display:flex; flex-wrap:wrap; gap:8px; margin-top:8px; }
.dept-list label { background:#f4f4f4; padding:6px 8px; border-radius:6px; font-size:14px; border:1px solid #e6e6e6; cursor:pointer; }
.small-note { font-size:13px; color:#666; margin-top:6px; }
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
    <h2>Welcome, <?php echo htmlspecialchars($admin_name); ?> 👑</h2>
    <a href="../auth/logout.php" class="logout">Logout</a>
</header>

<div class="container">
    <h1>Admin Dashboard</h1>
    <?php if ($error): ?><div class="error"><?= $error ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= $success ?></div><?php endif; ?>

    <div class="stats">
        <div class="card"><h3>Total Users</h3><p><?= htmlspecialchars($userCount ?? 0) ?></p></div>
        <div class="card"><h3>Total Audits</h3><p><?= htmlspecialchars($auditCount ?? 0) ?></p></div>
        <div class="card"><h3>Normal Audits</h3><p><?= htmlspecialchars($normalCount ?? 0) ?></p></div>
        <div class="card"><h3>Abnormal Audits</h3><p><?= htmlspecialchars($abnormalCount ?? 0) ?></p></div>
    </div>

    <!-- ===== EXISTING ASSIGN SINGLE-BLOCK SECTION (kept as-is) ===== -->
    <h2 style="margin-top:40px; color:#1f4037;">🏢 Assign Auditors to Blocks</h2>
    <table>
        <thead>
            <tr>
                <th>Auditor Name</th>
                <th>Email</th>
                <th>Current Block</th>
                <th>Assign New Block</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($auditors as $a): ?>
            <tr>
                <td><?= htmlspecialchars($a['name']) ?></td>
                <td><?= htmlspecialchars($a['email']) ?></td>
                <td><?= htmlspecialchars($a['zone'] ?? '—') ?></td>
                <td>
                    <form method="POST" class="inline">
                        <input type="hidden" name="auditor_id" value="<?= $a['id'] ?>">
                        <select name="block" required>
                            <option value="">-- Choose Block --</option>
                            <?php foreach ($blocks as $b): ?>
                                <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit">Assign</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <!-- ===== NEW: ASSIGN BLOCK + MULTIPLE DEPARTMENTS ===== -->
    <div class="assign-block">
        <h3>🏷️ Assign Block + Departments to Auditor</h3>
        <p class="small-note">Select auditor, choose a block, then select one or more departments to assign. This will set the auditor's block and create assignments for the selected departments.</p>

        <form method="POST" class="inline" style="justify-content:flex-start;gap:12px;flex-wrap:wrap;">
            <input type="hidden" name="assign_depts" value="1">
            <label>
                Auditor:
                <select name="auditor_id" required>
                    <option value="">-- Select Auditor --</option>
                    <?php foreach ($auditors as $a): ?>
                        <option value="<?= intval($a['id']) ?>"><?= htmlspecialchars($a['name'] . ' — ' . $a['email']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                Block:
                <select name="block" required>
                    <option value="">-- Select Block --</option>
                    <?php foreach ($blocks as $b): ?>
                        <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div style="width:100%;margin-top:10px;">
                <div style="font-weight:600;margin-bottom:6px;">Departments (choose one or more):</div>
                <div class="dept-list">
                    <?php if (!empty($departments)): ?>
                        <?php foreach ($departments as $d): ?>
                            <label>
                                <input type="checkbox" name="department_ids[]" value="<?= intval($d['id']) ?>"> <?= htmlspecialchars($d['name'] . ($d['zone'] ? " ({$d['zone']})" : '')) ?>
                            </label>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="color:#666">No departments found. Create departments first.</div>
                    <?php endif; ?>
                </div>
            </div>

            <div style="width:100%;margin-top:12px;">
                <button type="submit">Assign Block & Departments</button>
            </div>
        </form>
    </div>

</div>

<footer>
    <p>© 2025 5S Management System | Admin Panel</p>
</footer>
</body>
</html>
