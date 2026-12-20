<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: login.php');
    exit;
}

$identifier = trim($_POST['identifier'] ?? '');
$password   = $_POST['password'] ?? '';

if ($identifier === '' || $password === '') {
    flash_set('error', 'Please enter both your username/email and password.');
    header('Location: login.php');
    exit;
}

if (!filter_var($identifier, FILTER_VALIDATE_EMAIL) && !preg_match('/^(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]+$/', $identifier)) {
    flash_set('error', 'Username must contain at least one letter and one number, using letters and numbers only.');
    header('Location: login.php');
    exit;
}

if (strlen($password) < 6 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    flash_set('error', 'Password must be at least 6 characters long and contain a letter and a number.');
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1");
$stmt->execute([$identifier, $identifier]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    flash_set('error', 'Invalid username/email or password.');
    header('Location: login.php');
    exit;
}

if (($user['role'] ?? 'owner') === 'owner' && (int) ($user['is_active'] ?? 0) === 0) {
    flash_set('error', 'Your car owner account is pending admin approval. Please wait for approval before logging in.');
    header('Location: login.php');
    exit;
}

// Successful login -> start session
$_SESSION['user_id']   = $user['id'];
$_SESSION['full_name'] = $user['full_name'];
$_SESSION['username']  = $user['username'];
$_SESSION['email']     = $user['email'];
$_SESSION['phone']     = $user['phone'];
$_SESSION['role']      = $user['role'];

if (!empty($_POST['remember'])) {
    setcookie('crms_remember', $user['username'], time() + (86400 * 30), '/');
}

header('Location: dashboard.php');
exit;
