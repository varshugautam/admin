<?php
// =======================================================
// 5S MANAGEMENT SYSTEM - AUDITOR DASHBOARD (Backward-compatible + Assigned-departments picker)
// =======================================================

session_start();
include_once(__DIR__ . '/../include/db_connect.php');

// ✅ Restrict access: allow auditors and zone_leaders acting as auditors
if (!isset($_SESSION['user']) || !in_array(strtolower($_SESSION['user']['role']), ['auditor', 'zone_leader'])) {
    header("Location: ../auth/login.php");
    exit;
}

$user = $_SESSION['user'];
$user_id = intval($user['id']);
$user_name = $user['name'] ?? 'Auditor';
$role = strtolower($user['role'] ?? 'auditor');
$dept_id = isset($_GET['dept_id']) ? intval($_GET['dept_id']) : null;

$error = "";
$success = "";
$department = null;
$audits = [];

// -------------------------------------------------------
// If dept_id is not provided: show departments assigned to this auditor
// Otherwise: load the requested department and its audits (your original behavior)
// -------------------------------------------------------
try {
    if (!$dept_id) {
        // Try to fetch department ids assigned to this auditor from audit_assignments
        // Prefer column names auditor_id + department_id in audit_assignments
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $assignedDepartments = [];

        if (in_array('audit_assignments', $tables)) {
            // If audit_assignments has department_id and auditor_id
            $cols = $pdo->query("SHOW COLUMNS FROM audit_assignments")->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('auditor_id', $cols) && in_array('department_id', $cols)) {
                $s = $pdo->prepare("SELECT aa.department_id, d.name AS department_name, d.description
                                    FROM audit_assignments aa
                                    JOIN departments d ON aa.department_id = d.id
                                    WHERE aa.auditor_id = ?
                                    ORDER BY d.name ASC");
                $s->execute([$user_id]);
                $assignedDepartments = $s->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // fallback: maybe audit_assignments stores auditor_email or auditor_name
                $userEmail = $user['email'] ?? '';
                if ($userEmail && in_array('auditor_email', $cols)) {
                    $s = $pdo->prepare("SELECT aa.department_id, d.name AS department_name, d.description
                                        FROM audit_assignments aa
                                        JOIN departments d ON aa.department_id = d.id
                                        WHERE LOWER(aa.auditor_email) = LOWER(?)");
                    $s->execute([$userEmail]);
                    $assignedDepartments = $s->fetchAll(PDO::FETCH_ASSOC);
                } elseif ($user_name && in_array('auditor_name', $cols)) {
                    $s = $pdo->prepare("SELECT aa.department_id, d.name AS department_name, d.description
                                        FROM audit_assignments aa
                                        JOIN departments d ON aa.department_id = d.id
                                        WHERE LOWER(aa.auditor_name) = LOWER(?)");
                    $s->execute([$user_name]);
                    $assignedDepartments = $s->fetchAll(PDO::FETCH_ASSOC);
                }
            }
        }

        // If no assignments found, as a fallback show all departments (so auditor can choose)
        if (empty($assignedDepartments)) {
            $allDepsStmt = $pdo->query("SELECT id AS department_id, name AS department_name, description FROM departments ORDER BY name ASC");
            $assignedDepartments = $allDepsStmt->fetchAll(PDO::FETCH_ASSOC);
        }

    } else {
        // ------------------------------------------------------
        // Original behavior: load selected department by id
        // ------------------------------------------------------
        $deptStmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
        $deptStmt->execute([$dept_id]);
        $department = $deptStmt->fetch(PDO::FETCH_ASSOC);
        if (!$department) $error = "⚠️ Department not found.";

        // Fetch audits for this department (only when department exists)
        if ($department) {
            $auditStmt = $pdo->prepare("
                SELECT a.id, a.score, a.status, a.remarks, a.created_at,
                       d.name AS department_name
                FROM audits a
                JOIN departments d ON a.department_id = d.id
                WHERE a.department_id = ?
                ORDER BY a.created_at DESC
            ");
            $auditStmt->execute([$dept_id]);
            $audits = $auditStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Exception $e) {
    $error = "⚠️ Error loading data: " . htmlspecialchars($e->getMessage());
}

// =======================================================
// ✅ Handle New Audit Submission (unchanged behavior)
// =======================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_audit'])) {
    $score = intval($_POST['score'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $post_dept_id = intval($_POST['dept_id'] ?? 0);

    // Validate dept id coming from form (safe)
    if ($post_dept_id <= 0) {
        $error = "⚠️ Invalid department selected for audit.";
    } elseif ($post_dept_id && $score > 0 && !empty($status)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO audits (department_id, auditor_id, score, status, remarks, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$post_dept_id, $user_id, $score, $status, $remarks]);
            $success = "✅ Audit entry added successfully!";

            // refresh audits list for that department
            $dept_id = $post_dept_id;
            $deptStmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
            $deptStmt->execute([$dept_id]);
            $department = $deptStmt->fetch(PDO::FETCH_ASSOC);

            $auditStmt = $pdo->prepare("
                SELECT a.id, a.score, a.status, a.remarks, a.created_at,
                       d.name AS department_name
                FROM audits a
                JOIN departments d ON a.department_id = d.id
                WHERE a.department_id = ?
                ORDER BY a.created_at DESC
            ");
            $auditStmt->execute([$dept_id]);
            $audits = $auditStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $error = "⚠️ Error saving audit: " . htmlspecialchars($e->getMessage());
        }
    } else {
        $error = "⚠️ Please fill all fields properly.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Auditor Dashboard | 5S Management System</title>
<style>
body { font-family:'Poppins',sans-serif; background:#f4f7f8; margin:0; padding:0; }
header { background:#1f4037; color:#fff; padding:15px 30px; text-align:center; position:relative; }
a.logout { position:absolute; right:20px; top:15px; background:#e74c3c; color:#fff; padding:8px 15px; border-radius:6px; text-decoration:none; font-size:14px; }
a.logout:hover { background:#c0392b; }
.container { max-width:1100px; margin:40px auto; padding:20px; }
h1 { color:#1f4037; margin-bottom:10px; }
.card { background:#fff; border-radius:12px; padding:20px; box-shadow:0 5px 15px rgba(0,0,0,0.1); margin-bottom:30px; }
.table { width:100%; border-collapse:collapse; background:#fff; border-radius:12px; overflow:hidden; margin-top:20px; box-shadow:0 5px 15px rgba(0,0,0,0.1); }
.table th, .table td { padding:12px 15px; border-bottom:1px solid #ddd; text-align:center; }
.table th { background:#1f4037; color:#fff; }
.status-normal { color:#2ecc71; font-weight:bold; }
.status-abnormal { color:#e74c3c; font-weight:bold; }
.alert { background:#fff3cd; color:#856404; border:1px solid #ffeeba; padding:10px; border-radius:8px; margin-bottom:20px; }
.success { background:#d4edda; color:#155724; border:1px solid #c3e6cb; padding:10px; border-radius:8px; margin-bottom:20px; }
button { background:#1f4037; color:white; border:none; padding:10px 18px; border-radius:6px; cursor:pointer; }
button:hover { background:#166e4d; }
input, select, textarea { width:100%; padding:8px; border:1px solid #ccc; border-radius:6px; margin-top:5px; }
.pick-list { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
.pick-card { background:white; padding:12px; border-radius:8px; box-shadow:0 3px 8px rgba(0,0,0,0.06); text-align:left; width:100%; }
.pick-card h3 { margin:0 0 6px 0; }
.small { font-size:13px; color:#666; margin-top:6px; }
</style>
</head>
<body>
<header>
  <h2>Welcome, <?= htmlspecialchars($user_name) ?> <?= $role === 'zone_leader' ? '🧭 (Zone Leader Acting as Auditor)' : '🧾 Auditor' ?></h2>
  <a href="../auth/logout.php" class="logout">Logout</a>
</header>

<div class="container">
  <h1>Auditor Dashboard</h1>

  <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

  <?php if (!$dept_id): ?>
    <!-- Show list of departments assigned to this auditor (or all if none assigned) -->
    <div class="card">
      <h3>📋 Departments assigned to you</h3>
      <p class="small">Click <strong>Open</strong> to view a department and add audits.</p>

      <table class="table">
        <thead>
          <tr><th>Department</th><th>Description</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php
          // $assignedDepartments may be set above when dept_id not provided
          if (!empty($assignedDepartments)):
            foreach ($assignedDepartments as $d):
        ?>
          <tr>
            <td><?= htmlspecialchars($d['department_name'] ?? $d['name'] ?? '—') ?></td>
            <td><?= htmlspecialchars($d['description'] ?? '—') ?></td>
            <td>
              <form method="GET" action="">
                <input type="hidden" name="dept_id" value="<?= intval($d['department_id'] ?? $d['id'] ?? 0) ?>">
                <button type="submit">Open</button>
              </form>
            </td>
          </tr>
        <?php
            endforeach;
          else:
        ?>
          <tr><td colspan="3">No departments available.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php else: ?>
    <!-- Dept selected: original behavior (show details, add audit, list previous audits) -->
    <?php if ($department): ?>
      <div class="card">
        <h2>Department: <?= htmlspecialchars($department['name']) ?></h2>
        <p><strong>Description:</strong> <?= htmlspecialchars($department['description'] ?? '—') ?></p>
        <p><strong>Zone:</strong> <?= htmlspecialchars($department['zone'] ?? '—') ?></p>
      </div>

      <div class="card">
        <h3>➕ Add New Audit Entry</h3>
        <form method="POST">
          <input type="hidden" name="dept_id" value="<?= intval($department['id']) ?>">
          <label>Score (1–100):</label>
          <input type="number" name="score" min="1" max="100" required>

          <label>Status:</label>
          <select name="status" required>
            <option value="">-- Select Status --</option>
            <option value="Normal">Normal</option>
            <option value="Abnormal">Abnormal</option>
          </select>

          <label>Remarks:</label>
          <textarea name="remarks" placeholder="Enter remarks (optional)"></textarea>

          <button type="submit" name="add_audit">Submit Audit</button>
        </form>
      </div>

      <h2>📊 Previous Audits</h2>
      <table class="table">
        <thead>
          <tr><th>Audit ID</th><th>Score</th><th>Status</th><th>Remarks</th><th>Date</th></tr>
        </thead>
        <tbody>
          <?php if (!empty($audits)): ?>
            <?php foreach ($audits as $audit): ?>
              <tr>
                <td><?= htmlspecialchars($audit['id']) ?></td>
                <td><?= htmlspecialchars($audit['score']) ?></td>
                <td>
                  <span class="<?= strtolower($audit['status']) == 'normal' ? 'status-normal' : 'status-abnormal' ?>">
                    <?= htmlspecialchars($audit['status']) ?>
                  </span>
                </td>
                <td><?= htmlspecialchars($audit['remarks'] ?? '—') ?></td>
                <td><?= htmlspecialchars($audit['created_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr><td colspan="5">No audit records found for this department.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="alert">⚠️ Department not found. Please return to the previous page.</div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<footer>
  <p>© 2025 5S Management System | Auditor Panel</p>
</footer>
</body>
</html>
