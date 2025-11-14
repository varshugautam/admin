<?php
session_start();
include_once(__DIR__ . '/../include/db_connect.php');

// Restrict access to zone_leader only
if (!isset($_SESSION['user']) || strtolower($_SESSION['user']['role']) !== 'zone_leader') {
    header("Location: ../auth/login.php");
    exit;
}

$zone_leader_name = $_SESSION['user']['name'] ?? 'Zone Leader';
$zone_name = $_SESSION['user']['zone'] ?? 'Not Assigned';
$zone_leader_id = intval($_SESSION['user']['id'] ?? 0);
$zone_leader_email = strtolower($_SESSION['user']['email'] ?? '');

$error = "";
$auditors_in_zone = [];
$departments_in_zone = []; // will be global list now
$selectedAudit = null;
$assignCols = [];

try {
    // Fetch columns for audit_assignments to detect assignment schema
    $assignStmt = $pdo->query("SHOW COLUMNS FROM audit_assignments");
    $assignCols = $assignStmt->fetchAll(PDO::FETCH_COLUMN);

    // Fetch auditors assigned to this zone (users table)
    $auditorsQuery = $pdo->prepare("SELECT id, name, email, zone FROM users WHERE LOWER(role) = 'auditor' AND LOWER(zone) = ? ORDER BY name");
    $auditorsQuery->execute([strtolower($zone_name)]);
    $auditors_in_zone = $auditorsQuery->fetchAll(PDO::FETCH_ASSOC);

    // === CHOICE A: Departments are global for all blocks ===
    $departments_in_zone = $pdo->query("SELECT id, name, description FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

    // Find current assignment(s) for this zone leader in audit_assignments (robust)
    $possibleAssignedCols = ['assigned_auditor','auditor','auditor_ref','auditor_identifier','auditor_email','auditor_name','auditor_id'];
    $existingAssignedCol = null;
    $cols = $assignCols;
    foreach ($possibleAssignedCols as $c) if (in_array($c,$cols)) { $existingAssignedCol = $c; break; }
    if (!$existingAssignedCol) {
        foreach ($cols as $c) if (stripos($c,'auditor')!==false) { $existingAssignedCol = $c; break; }
    }

    if ($existingAssignedCol) {
        // Try numeric id, email, name, or LIKE
        if ($zone_leader_id) {
            $q = "SELECT * FROM audit_assignments WHERE {$existingAssignedCol} = ? ORDER BY start_date DESC LIMIT 1";
            $c = $pdo->prepare($q); $c->execute([$zone_leader_id]); $selectedAudit = $c->fetch(PDO::FETCH_ASSOC);
        }
        if (!$selectedAudit && $zone_leader_email) {
            $q = "SELECT * FROM audit_assignments WHERE LOWER({$existingAssignedCol}) = ? ORDER BY start_date DESC LIMIT 1";
            $c = $pdo->prepare($q); $c->execute([strtolower($zone_leader_email)]); $selectedAudit = $c->fetch(PDO::FETCH_ASSOC);
        }
        if (!$selectedAudit && $zone_leader_name) {
            $q = "SELECT * FROM audit_assignments WHERE LOWER({$existingAssignedCol}) = ? ORDER BY start_date DESC LIMIT 1";
            $c = $pdo->prepare($q); $c->execute([strtolower($zone_leader_name)]); $selectedAudit = $c->fetch(PDO::FETCH_ASSOC);
        }
        if (!$selectedAudit && $zone_leader_email) {
            $q = "SELECT * FROM audit_assignments WHERE LOWER({$existingAssignedCol}) LIKE ? ORDER BY start_date DESC LIMIT 1";
            $c = $pdo->prepare($q); $c->execute(['%'.strtolower($zone_leader_email).'%']); $selectedAudit = $c->fetch(PDO::FETCH_ASSOC);
        }
    }
} catch (Exception $e) {
    $error = "⚠️ Database Error: " . htmlspecialchars($e->getMessage());
}

function auditor_matches_assignment(array $a, $selectedAudit) {
    if (!$selectedAudit) return false;
    $assignedKey = null;
    foreach ($selectedAudit as $k => $v) {
        if (stripos($k, 'auditor') !== false || stripos($k, 'assigned') !== false) { $assignedKey = $k; break; }
    }
    if (!$assignedKey) return false;
    $assignedVal = $selectedAudit[$assignedKey];
    if ($assignedVal === null || $assignedVal === '') return false;
    if (is_numeric($assignedVal) && isset($a['id']) && intval($assignedVal) === intval($a['id'])) return true;
    $lowAssigned = strtolower(trim((string)$assignedVal));
    if (!empty($a['email']) && strtolower(trim($a['email'])) === $lowAssigned) return true;
    if (!empty($a['name']) && strtolower(trim($a['name'])) === $lowAssigned) return true;
    if (filter_var($assignedVal, FILTER_VALIDATE_EMAIL)) {
        if (!empty($a['email']) && strtolower($a['email']) === strtolower($assignedVal)) return true;
    } else {
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $assignedVal, $m)) {
            $foundEmail = strtolower($m[0]);
            if (!empty($a['email']) && strtolower($a['email']) === $foundEmail) return true;
        }
    }
    return false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Zone Leader Dashboard | 5S Management</title>
<style>
/* (styles similar to your previous page) */
body { font-family:'Poppins',sans-serif; background:#f4f7f8; margin:0; padding:0 }
header { background:#163b2f; color:white; padding:18px 20px; text-align:center; position:relative }
.logout-btn { position:absolute; right:20px; top:15px; background:#e74c3c; color:white; padding:8px 15px; border-radius:6px; text-decoration:none; font-size:14px }
.container { max-width:1100px; margin:30px auto; padding:20px }
.card { background:#fff; border-radius:8px; padding:18px; box-shadow:0 6px 18px rgba(0,0,0,0.06); margin-bottom:20px }
.table { width:100%; border-collapse:collapse }
.table th, .table td { padding:12px; border-bottom:1px solid #eee; text-align:left }
.table th { background:#163b2f; color:white }
.ok-btn { background:#2ecc71; color:white; border:none; padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px }
.alert { background:#fff3f3; border:1px solid #f5c2c2; padding:10px; border-radius:6px; color:#8a2a2a; margin-bottom:15px }
</style>
</head>
<body>
<header>
  <h2>Welcome, <?= htmlspecialchars($zone_leader_name) ?> <?= $zone_name ? '🧭 (' . htmlspecialchars($zone_name) . ')' : '' ?></h2>
  <a href="../auth/logout.php" class="logout-btn">Logout</a>
</header>

<div class="container">
  <div class="card">
    <h3>Zone Leader Dashboard</h3>
    <p style="color:#555;">Monitor your block's assigned auditors and 5S progress.</p>

    <?php if ($error): ?><div class="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <?php if ($selectedAudit): ?>
      <div class="card" style="background:#e8f8ee;border-left:4px solid:#2ecc71">
        🎉 You are assigned as an Auditor for:
        <strong>
        <?php
            if (!empty($selectedAudit['department_id'])) echo "Dept ID: " . htmlspecialchars($selectedAudit['department_id']);
            elseif (!empty($selectedAudit['department_name'])) echo htmlspecialchars($selectedAudit['department_name']);
            else echo "(Audit Assignment Found)";
        ?>
        </strong>
      </div>
    <?php endif; ?>

    <h4>👥 Assigned Auditors in <?= htmlspecialchars($zone_name) ?></h4>
    <table class="table">
      <thead><tr><th>Auditor Name</th><th>Email</th><th>Block/Zone</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (!empty($auditors_in_zone)): ?>
          <?php foreach ($auditors_in_zone as $a): ?>
            <tr>
              <td><?= htmlspecialchars($a['name'] ?? '-') ?></td>
              <td><?= htmlspecialchars($a['email'] ?? '-') ?></td>
              <td><?= htmlspecialchars($a['zone'] ?? '-') ?></td>
              <td>
                <?php
                  $isSame = auditor_matches_assignment($a, $selectedAudit);
                  if ($isSame) {
                      $deptId = $selectedAudit['department_id'] ?? ($selectedAudit['dept_id'] ?? '');
                      if ($deptId) {
                          echo '<form action="../dashboard/auditor_dashboard.php" method="GET" style="margin:0">';
                          echo '<input type="hidden" name="dept_id" value="'.htmlspecialchars($deptId).'">';
                          echo '<button class="ok-btn" type="submit">OK</button></form>';
                      } else {
                          echo '<span style="color:gray">Selected</span>';
                      }
                  } else {
                      echo '<span style="color:gray">Not Selected</span>';
                  }
                ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="4" style="text-align:center;color:#777">No auditors assigned to this block yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <h4 style="margin-top:25px;">🏢 Departments (Global list)</h4>
    <table class="table">
      <thead><tr><th>Department ID</th><th>Department Name</th><th>Description</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (!empty($departments_in_zone)): ?>
          <?php foreach ($departments_in_zone as $d): ?>
            <tr>
              <td><?= htmlspecialchars($d['id']) ?></td>
              <td><?= htmlspecialchars($d['name']) ?></td>
              <td><?= htmlspecialchars($d['description'] ?? '-') ?></td>
              <td>
                <?php
                  $dept_status = '—';
                  if (in_array('department_id', $assignCols) && in_array('status', $assignCols)) {
                      $s = $pdo->prepare("SELECT status FROM audit_assignments WHERE department_id = ? ORDER BY start_date DESC LIMIT 1");
                      $s->execute([$d['id']]);
                      $r = $s->fetch(PDO::FETCH_ASSOC);
                      if ($r && $r['status']) $dept_status = $r['status'];
                  }
                  echo htmlspecialchars($dept_status);
                ?>
              </td>
              <td>
                <?php
                  $isSelectedDept = false;
                  if ($selectedAudit) {
                      if (!empty($selectedAudit['department_id']) && intval($selectedAudit['department_id']) === intval($d['id'])) $isSelectedDept = true;
                      if (!empty($selectedAudit['department_name']) && strtolower($selectedAudit['department_name']) === strtolower($d['name'])) $isSelectedDept = true;
                  }
                  if ($isSelectedDept) {
                      echo '<form action="../dashboard/auditor_dashboard.php" method="GET" style="margin:0">';
                      echo '<input type="hidden" name="dept_id" value="'.htmlspecialchars($d['id']).'">';
                      echo '<button class="ok-btn" type="submit">OK</button></form>';
                  } else {
                      echo '<span style="color:gray">Not Selected</span>';
                  }
                ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="5" style="text-align:center;color:#777">No departments found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<footer style="text-align:center;padding:15px;background:#163b2f;color:#fff;margin-top:20px">
  <p>© 2025 5S Management System | Zone Leader Panel</p>
</footer>
</body>
</html>
