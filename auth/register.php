<?php
// Start session and include DB connection
session_start();
include(__DIR__ . '/../include/db_connect.php');
 // adjust path if needed

$successMsg = $errorMsg = "";

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $role = $_POST['role'];
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirmPassword'];

    // Validation
    if (strlen($name) < 4 || !preg_match("/^[A-Za-z\s]+$/", $name)) {
        $errorMsg = "Invalid name format.";
    } elseif (!preg_match("/^[a-zA-Z0-9._%+-]+@nttf\.co\.in$/", $email)) {
        $errorMsg = "Email must end with @nttf.co.in";
    } elseif (!preg_match("/^[6-9]\d{9}$/", $phone)) {
        $errorMsg = "Invalid Indian phone number.";
    } elseif (empty($role)) {
        $errorMsg = "Please select a role.";
    } elseif (!preg_match("/^(?=.*[A-Za-z])(?=.*\d)(?=.*[@$!%*#?&]).{8,}$/", $password)) {
        $errorMsg = "Password must be at least 8 chars, with a letter, number, and special char.";
    } elseif ($password !== $confirmPassword) {
        $errorMsg = "Passwords do not match.";
    } else {
        // Check if email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            $errorMsg = "Email already registered.";
        } else {
            // Insert into DB
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $insert = $pdo->prepare("INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)");
            $insert->execute([$name, $email, $hashedPassword, ucfirst($role)]);
            $successMsg = "✅ Registration successful! You can now log in.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>5S Management System - Registration</title>
  <style>
    body {
      font-family: 'Poppins', sans-serif;
      background: linear-gradient(135deg, #6a11cb, #2575fc);
      display: flex;
      justify-content: center;
      align-items: center;
      height: 100vh;
      margin: 0;
    }
    .container {
      background: #fff;
      padding: 30px;
      border-radius: 15px;
      box-shadow: 0 5px 20px rgba(0,0,0,0.2);
      width: 400px;
      max-width: 90%;
    }
    h2 { text-align: center; color: #2575fc; margin-bottom: 20px; }
    .form-group { margin-bottom: 15px; position: relative; }
    label { font-weight: bold; display: block; margin-bottom: 5px; }
    input, select {
      width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px; outline: none;
    }
    input:focus, select:focus { border-color: #2575fc; box-shadow: 0 0 5px rgba(37,117,252,0.3); }
    button {
      width: 100%; background: #2575fc; color: white; border: none; padding: 12px;
      border-radius: 8px; font-size: 16px; cursor: pointer;
    }
    button:hover { background: #6a11cb; }
    .eye-icon { position: absolute; top: 37px; right: 10px; cursor: pointer; font-size: 18px; color: #2575fc; }
    .msg { text-align: center; margin-bottom: 10px; font-weight: bold; }
    .error-msg { color: red; }
    .success-msg { color: green; }
  </style>
</head>
<body>
  <div class="container">
    <h2>Registration Form</h2>

    <?php if ($errorMsg): ?>
      <div class="msg error-msg"><?= htmlspecialchars($errorMsg) ?></div>
    <?php elseif ($successMsg): ?>
      <div class="msg success-msg"><?= htmlspecialchars($successMsg) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <div class="form-group">
        <label>Full Name</label>
        <input type="text" name="name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label>Email Address</label>
        <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label>Phone Number</label>
        <input type="tel" name="phone" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label>Select Role</label>
        <select name="role" required>
          <option value="">-- Select Role --</option>
          <option value="auditor" <?= (($_POST['role'] ?? '')=='auditor'?'selected':'') ?>>Auditor</option>
          <option value="cell_leader" <?= (($_POST['role'] ?? '')=='cell_leader'?'selected':'') ?>>Cell Leader / User</option>
          <option value="zone_leader" <?= (($_POST['role'] ?? '')=='zone_leader'?'selected':'') ?>>Zone Leader</option>
        </select>
      </div>

      <div class="form-group">
        <label>Password</label>
        <input type="password" name="password" id="password" required>
        <span class="eye-icon" onclick="togglePassword('password', this)">👁️</span>
      </div>

      <div class="form-group">
        <label>Confirm Password</label>
        <input type="password" name="confirmPassword" id="confirmPassword" required>
        <span class="eye-icon" onclick="togglePassword('confirmPassword', this)">👁️</span>
      </div>

      <button type="submit">Register</button>

      <p style="text-align:center; margin-top:10px;">
        Already have an account?
        <a href="login.php" style="color:#2575fc; text-decoration:none;">Login here</a>
      </p>
    </form>
  </div>

  <script>
    function togglePassword(id, icon) {
      const input = document.getElementById(id);
      input.type = input.type === 'password' ? 'text' : 'password';
    }
  </script>
</body>
</html>
