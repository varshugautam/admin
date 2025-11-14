<?php
// --------------------------------------------
// Database Configuration
// --------------------------------------------
$DB_HOST = '127.0.0.1';
$DB_USER = 'root';
$DB_PASS = ''; // XAMPP default
$DB_NAME = 'five_s_management';

// --------------------------------------------
// Start Session (if not already started)
// --------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --------------------------------------------
// MySQLi Connection (for legacy queries)
// --------------------------------------------
$conn = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if (!$conn) {
    die("MySQLi Connection failed: " . mysqli_connect_error());
}
mysqli_set_charset($conn, 'utf8mb4');

// --------------------------------------------
// PDO Connection (for modern secure queries)
// --------------------------------------------
try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die("PDO Connection failed: " . $e->getMessage());
}

// --------------------------------------------
// Helper Functions (Login / Auth)
// --------------------------------------------
function is_logged_in() {
    return isset($_SESSION['user']);
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: ../auth/login.php');
        exit;
    }
}

function current_user() {
    return $_SESSION['user'] ?? null;
}
?>
