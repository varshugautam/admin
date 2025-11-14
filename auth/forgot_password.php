<?php
session_start();
include_once(__DIR__ . '/../include/db_connect.php');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Include PHPMailer
require __DIR__ . '/../vendor/PHPMailer/src/Exception.php';
require __DIR__ . '/../vendor/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../vendor/PHPMailer/src/SMTP.php';

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $email = str_replace(' ', '', $email);

    // ✅ Only allow @nttf.co.in emails
    if (!preg_match('/^[a-zA-Z0-9._%+-]+@nttf\.co\.in$/', $email)) {
        $message = "❌ Only @nttf.co.in emails are allowed.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email)=?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Generate 6-digit code
            $code = rand(100000, 999999);
            $_SESSION['reset_code'] = $code;
            $_SESSION['reset_email'] = $email;

            // Store code in DB
            $stmt = $pdo->prepare("UPDATE users SET reset_code=? WHERE email=?");
            $stmt->execute([$code, $email]);

            // Email setup
            $subject = "5S Management Password Reset Code";
            $body = "
                <p>Hello <strong>{$user['name']}</strong>,</p>
                <p>Your password reset verification code is:</p>
                <h2 style='color:#1f4037;'>$code</h2>
                <p>Please use this code to reset your password.</p>
                <p>– 5S Management Team</p>
            ";

            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'yourgmail@gmail.com';        // 🔹 Replace with your Gmail
                $mail->Password = 'your-app-password';          // 🔹 Replace with Gmail App Password
                $mail->SMTPSecure = 'tls';
                $mail->Port = 587;

                $mail->setFrom('yourgmail@gmail.com', '5S Management System');
                $mail->addAddress($email, $user['name']);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $body;

                $mail->send();
                $message = "✅ Verification code sent to your email. Please check your inbox.";
            } catch (Exception $e) {
                $message = "⚠️ Mail could not be sent. Error: " . htmlspecialchars($mail->ErrorInfo);
            }
        } else {
            $message = "❌ No user found with that email.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Forgot Password | 5S Management</title>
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
    <h2>Forgot Password</h2>
    <p>Enter your registered <strong>@nttf.co.in</strong> email to receive a verification code.</p>
    <?php if ($message): ?>
        <div class="<?= strpos($message, '✅') !== false ? 'msg' : 'error' ?>"><?= $message ?></div>
    <?php endif; ?>
    <form method="POST">
        <input type="email" name="email" placeholder="Enter your @nttf.co.in email"
               oninput="this.value=this.value.replace(/\s/g,'')" required>
        <button type="submit">Send Code</button>
    </form>
    <p style="margin-top:15px;"><a href="reset_password.php">Already have a code?</a></p>
</div>
</body>
</html>
