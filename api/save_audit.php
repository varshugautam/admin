<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../include/db_connect.php';
session_start();

try {
    // ---------------------------------------------------
    // 1️⃣ Collect POST data
    // ---------------------------------------------------
    $data = $_POST;
    $block_id   = isset($data['block_id']) ? (int)$data['block_id'] : 0;
    $cell_id    = isset($data['cell_id']) && $data['cell_id'] !== '' ? (int)$data['cell_id'] : null;
    $auditor_id = isset($data['auditor_id']) && $data['auditor_id'] !== '' ? (int)$data['auditor_id'] : null;
    $score      = isset($data['score']) ? floatval($data['score']) : 0;
    $status     = $data['status'] ?? 'completed';
    $audit_date = $data['audit_date'] ?? date('Y-m-d');
    $remarks    = $data['remarks'] ?? '';
    $block_name = $data['block_name'] ?? '';
    $user       = $_SESSION['user']['email'] ?? 'unknown';

    if (!$block_id && !$block_name) {
        throw new Exception("Block ID or name is required");
    }

    // ---------------------------------------------------
    // 2️⃣ Handle photo uploads (before & after)
    // ---------------------------------------------------
    $uploadDir = '../uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

    $before_photo = '';
    $after_photo = '';

    if (!empty($_FILES['before_photo']['name'])) {
        $before_photo = time() . '_before_' . basename($_FILES['before_photo']['name']);
        move_uploaded_file($_FILES['before_photo']['tmp_name'], $uploadDir . $before_photo);
    }
    if (!empty($_FILES['after_photo']['name'])) {
        $after_photo = time() . '_after_' . basename($_FILES['after_photo']['name']);
        move_uploaded_file($_FILES['after_photo']['tmp_name'], $uploadDir . $after_photo);
    }

    // ---------------------------------------------------
    // 3️⃣ Insert into audits table (MySQLi)
    // ---------------------------------------------------
    $safe_status = mysqli_real_escape_string($conn, $status);
    $safe_remarks = mysqli_real_escape_string($conn, $remarks);

    $sql = sprintf(
        "INSERT INTO audits (block_id, cell_id, auditor_id, score, status, audit_date, remarks, before_photo, after_photo, created_by)
         VALUES (%s, %s, %s, %.2f, '%s', '%s', %s, '%s', '%s', '%s')",
        $block_id ?: 'NULL',
        $cell_id ? $cell_id : 'NULL',
        $auditor_id ? $auditor_id : 'NULL',
        $score,
        $safe_status,
        $audit_date,
        $remarks === '' ? 'NULL' : "'$safe_remarks'",
        $before_photo,
        $after_photo,
        mysqli_real_escape_string($conn, $user)
    );

    $res = mysqli_query($conn, $sql);
    if (!$res) {
        throw new Exception("Failed to save audit: " . mysqli_error($conn));
    }

    $inserted_id = mysqli_insert_id($conn);

    // ---------------------------------------------------
    // 4️⃣ Determine and insert badge
    // ---------------------------------------------------
    $badge = 'Needs Improvement';
    if ($score >= 95) $badge = 'Gold';
    elseif ($score >= 85) $badge = 'Silver';
    elseif ($score >= 70) $badge = 'Bronze';

    $reason = "Auto-awarded based on audit #$inserted_id (score $score)";
    $ins = mysqli_query(
        $conn,
        "INSERT INTO badges (block_id, badge_type, reason)
         VALUES ($block_id, '$badge', '" . mysqli_real_escape_string($conn, $reason) . "')"
    );
    if (!$ins) {
        throw new Exception("Audit saved but badge not recorded: " . mysqli_error($conn));
    }

    // ---------------------------------------------------
    // 5️⃣ Optional: also insert summary record with PDO
    // ---------------------------------------------------
    $stmt = $pdo->prepare("INSERT INTO audit_summaries (audit_id, block_name, score, created_by) 
                           VALUES (:audit_id, :block_name, :score, :user)");
    $stmt->execute([
        ':audit_id' => $inserted_id,
        ':block_name' => $block_name ?: 'Unknown Block',
        ':score' => $score,
        ':user' => $user
    ]);

    // ---------------------------------------------------
    // 6️⃣ Return JSON success response
    // ---------------------------------------------------
    echo json_encode([
        "status" => "success",
        "message" => "Audit saved successfully!",
        "audit_id" => $inserted_id,
        "badge_awarded" => $badge
    ]);

} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>
