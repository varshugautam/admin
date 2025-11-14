<?php
session_start();
include_once(__DIR__ . '/../include/db_connect.php');

$error = "";

// ✅ Redirect already logged-in users
if (isset($_SESSION['user'])) {
    $role = strtolower($_SESSION['user']['role']);
    $redirects = [
        'admin'        => '../dashboard/admin_dashboard.php',
        'auditor'      => '../dashboard/auditor_dashboard.php',
        'zone_leader'  => '../dashboard/zone_leader_dashboard.php',
        'cell_leader'  => '../dashboard/cell_leader_dashboard.php'
    ];
    if (isset($redirects[$role])) {
        header("Location: " . $redirects[$role]);
        exit;
    }
}

// ✅ Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 🧹 Clean and normalize email input
    $email = trim($_POST['email'] ?? '');
    $email = strtolower($email);
    $email = str_replace(' ', '', $email); // Remove accidental spaces

    $password = trim($_POST['password'] ?? '');
    $role = strtolower(trim($_POST['role'] ?? ''));

    if (empty($email) || empty($password) || empty($role)) {
        $error = "⚠️ All fields are required!";
    } else {
        try {
            $user = null;

            // ✅ 1️⃣ Check in `users` table with SHA2 and fallback
            $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(email)=? AND password=SHA2(?,256) AND LOWER(role)=?");
            $stmt->execute([$email, $password, $role]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                // Fallback for plain passwords
                $stmt2 = $pdo->prepare("SELECT * FROM users WHERE LOWER(email)=? AND password=? AND LOWER(role)=?");
                $stmt2->execute([$email, $password, $role]);
                $user = $stmt2->fetch(PDO::FETCH_ASSOC);
            }

            // ✅ 2️⃣ If not found, check in `zone_leaders`
            if (!$user) {
                $stmt3 = $pdo->prepare("SELECT * FROM zone_leaders WHERE LOWER(email)=? AND password=? AND LOWER(role)=?");
                $stmt3->execute([$email, $password, $role]);
                $user = $stmt3->fetch(PDO::FETCH_ASSOC);
            }

            // ✅ Success: redirect based on role
            if ($user) {
                $_SESSION['user'] = $user;
                $_SESSION['user']['role'] = strtolower($user['role']);

                $redirects = [
                    'admin'        => '../dashboard/admin_dashboard.php',
                    'auditor'      => '../dashboard/auditor_dashboard.php',
                    'zone_leader'  => '../dashboard/zone_leader_dashboard.php',
                    'cell_leader'  => '../dashboard/cell_leader_dashboard.php'
                ];

                if (isset($redirects[$_SESSION['user']['role']])) {
                    header("Location: " . $redirects[$_SESSION['user']['role']]);
                    exit;
                } else {
                    $error = "❌ Role not recognized.";
                }
            } else {
                $error = "❌ Invalid email, password, or role.";
            }
        } catch (Exception $e) {
            $error = "⚠️ Database Error: " . htmlspecialchars($e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>5S Management System | Login</title>
<style>
body {
    background: linear-gradient(120deg, #1f4037, #99f2c8);
    height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    font-family: 'Poppins', sans-serif;
    margin: 0;
}
.login-container {
    background: #fff;
    padding: 35px 40px;
    border-radius: 15px;
    width: 380px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    text-align: center;
}
h2 {
    color: #1f4037;
    margin-bottom: 10px;
}
h3 {
    color: #555;
    margin-bottom: 25px;
}
label {
    display: block;
    text-align: left;
    font-weight: 500;
    color: #333;
    margin-top: 10px;
}
input, select {
    width: 100%;
    padding: 10px;
    border: 1px solid #ccc;
    border-radius: 8px;
    margin-top: 5px;
    font-size: 14px;
}
button {
    background: #1f4037;
    color: #fff;
    border: none;
    width: 100%;
    padding: 10px;
    border-radius: 8px;
    margin-top: 20px;
    font-size: 16px;
    cursor: pointer;
    transition: background 0.3s;
}
button:hover {
    background: #166e4d;
}
.error {
    color: #e74c3c;
    background: #ffecec;
    border: 1px solid #e0a1a1;
    padding: 8px;
    border-radius: 6px;
    margin-bottom: 15px;
    font-size: 14px;
}
a.forgot {
    display: block;
    margin-top: 12px;
    color: #1f4037;
    text-decoration: none;
    font-size: 14px;
}
a.forgot:hover {
    text-decoration: underline;
}
</style>
</head>
<body>
<div class="login-container">
    <h2>5S Management System</h2>
    <h3>Login</h3>

    <?php if (!empty($error)): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <label>Email</label>
        <!-- ✅ Input filter to prevent spaces -->
        <input type="text" name="email" placeholder="Enter your email" 
               oninput="this.value=this.value.replace(/\s/g,'')" required>

        <label>Password</label>
        <input type="password" name="password" placeholder="Enter your password" required>

        <label>Select Role</label>
        <select name="role" required>
            <option value="">-- Choose Role --</option>
            <option value="admin">Admin</option>
            <option value="auditor">Auditor</option>
            <option value="zone_leader">Zone Leader</option>
            <option value="cell_leader">Cell Leader</option>
        </select>

        <button type="submit">Login</button>

        <!-- 🔗 Forgot Password link -->
        <a href="forgot_password.php" class="forgot">Forgot Password?</a>
    </form>
</div>
</body>
</html>
