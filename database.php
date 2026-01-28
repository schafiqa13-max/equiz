<?php
// =================== ERROR REPORTING ===================
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// =================== DATABASE CONFIG ===================
define('DB_HOST', 'sql207.infinityfree.com');
define('DB_USER', 'if0_40644451');
define('DB_PASS', 'x3Vl9TqyRkE7');
define('DB_NAME', 'if0_40644451_equizes');

// =================== SMTP CONFIG ===================
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USER', 'ainnsyafiqa12@gmail.com');  // change here
define('SMTP_PASS', 'zayycakfxinjrmvi');     // change here
define('SMTP_PORT', 587);
define('SMTP_FROM', 'ainnsyafiqa12@gmail.com'); // same as SMTP_USER (recommended)
define('SMTP_FROM_NAME', 'equiz');

// =================== PDO CONNECTION ===================
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("PDO connection failed: " . $e->getMessage());
}

// =================== OPTIONAL MYSQLi ===================
$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_error) {
    $_SESSION['db_error'] = "Database Connection Failed: " . $mysqli->connect_error;
}
?>