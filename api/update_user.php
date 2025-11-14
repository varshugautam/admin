<?php
header('Content-Type: application/json');
session_start();
include('../include/db_connect.php');

$userEmail = $_SESSION['user']['email'] ?? '';
if (!$userEmail) {
    echo json_encode(["status" => "error", "message" => "Not logged in."]);
    exit;
}

$name = $_POST['name'] ?? '';
$new_password = $_POST['new_password'] ?? '';

try {
    if ($new_password) {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET name=:name, password=:pwd WHERE email=:email");
        $stmt->execute([':name'=>$name, ':pwd'=>$hashed, ':email'=>$userEmail]);
    } else {
        $stmt = $pdo->prepare("UPDATE users SET name=:name WHERE email=:email");
        $stmt->execute([':name'=>$name, ':email'=>$userEmail]);
    }
    $_SESSION['user']['name'] = $name;
    echo json_encode(["status"=>"success","message"=>"Profile updated successfully!"]);
} catch (Exception $e) {
    echo json_encode(["status"=>"error","message"=>$e->getMessage()]);
}
