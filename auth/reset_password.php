<?php
session_start();
include_once(__DIR__ . '/../include/db_connect.php');

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $code = trim($_POST['code'] ?? '');
    $newpass = trim($_POST['newpass'] ?? '');

    if (empty($email) || empty($code) || empty($newpass)) {
        $message = "⚠️ All fields are required!";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email)=? AND reset_code=?");
        $stmt->execute([$email, $code]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // ✅ Hash the new password for security
            $hashed = password_hash($newpass, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("UPDATE users SET password=?, reset_code=NULL WHERE email=?");
            $stmt->execute([$hashed, $email]);

            $message = "✅ Password successfully reset! <a href='login.php'>Login now</a>.";
        } else {
            $message = "❌ Invalid verification code or email.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Reset Password | 5S Management</title>
<style>
body {
    background: linear-gradient(120deg, #1f4037, #99f2c8);
    font-family: 'Poppins', sans-serif;
    display: flex;
    justify-content: center;
    align-items: center;
    height: 100vh;
    margin: 0;
}
.container {
    background: #fff;
    padding: 35px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    width: 360px;
    text-align: center;
}
input {
    width: 100%;
    padding: 10px;
    margin-top: 10px;
    border: 1px solid #ccc;
    border-radius: 6px;
}
button {
    background: #1f4037;
    color: white;
    border: none;
    padding: 10px;
    margin-top: 15px;
    width: 100%;
    border-radius: 8px;
    cursor: pointer;
}
button:hover { background: #166e4d; }
.msg {
    background: #e9f8e5;
    padding: 10px;
    border-radius: 6px;
    color: #1b5e20;
    margin-bottom: 10px;
}
.error {background:#ffecec;color:#a94442;}
</style>
</head>
<body>
<div class="container">
    <h2>Reset Password</h2>
    <p>Enter your email, verification code, and new password.</p>
    <?php if ($message): ?>
        <div class="<?= strpos($message, '✅') !== false ? 'msg' : 'error' ?>"><?= $message ?></div>
    <?php endif; ?>
    <form method="POST">
        <input type="email" name="email" placeholder="Registered @nttf.co.in Email" required>
        <input type="text" name="code" placeholder="Verification Code" required>
        <input type="password" name="newpass" placeholder="New Password" minlength="6" required>
        <button type="submit">Reset Password</button>
    </form>
</div>
</body>
</html>
