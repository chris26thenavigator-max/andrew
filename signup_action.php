<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mail.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: signup.php');
    exit;
}

$full_name       = trim($_POST['full_name'] ?? '');
$phone           = trim($_POST['phone'] ?? '');
$email           = trim($_POST['email'] ?? '');
$username        = trim($_POST['username'] ?? '');
$password        = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$payment_account = trim($_POST['payment_account'] ?? '');
$role            = strtolower(trim($_POST['role'] ?? 'owner'));

$_SESSION['old_signup'] = compact('full_name', 'phone', 'email', 'username', 'payment_account');

// --- Validation ---
if (!$full_name || !$phone || !$email || !$username || !$password || !$confirm_password) {
    flash_set('error', 'Please fill in all required fields.');
    header('Location: signup.php');
    exit;
}
if ($password !== $confirm_password) {
    flash_set('error', 'Passwords do not match. Please re-enter both passwords correctly.');
    header('Location: signup.php');
    exit;
}
if (!preg_match('/^(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]+$/', $username)) {
    flash_set('error', 'Username must contain at least one letter and one number, using letters and numbers only.');
    header('Location: signup.php');
    exit;
}
if (!preg_match('/^[A-Za-z]+(?:\s+[A-Za-z]+)*$/', $full_name)) {
    flash_set('error', 'Full name must contain letters and spaces only.');
    header('Location: signup.php');
    exit;
}
if (!preg_match('/^[0-9]{10}$/', $phone)) {
    flash_set('erroIr', 'Phone number must contain exactly 10 numbers.');
    header('Location: signup.php');
    exit;
}
if (!in_array($role, ['owner'], true)) {
    flash_set('error', 'Invalid account type selected.');
    header('Location: signup.php');
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash_set('error', 'Please enter a valid email address.');
    header('Location: signup.php');
    exit;
}
if (strlen($password) < 6 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    flash_set('error', 'Password must be at least 6 characters long and contain a letter and a number.');
    header('Location: signup.php');
    exit;
}

// --- Check for duplicates ---
$check = $pdo->prepare("SELECT id FROM users WHERE email = :email OR username = :username LIMIT 1");
$check->execute(['email' => $email, 'username' => $username]);
if ($check->fetch()) {
    flash_set('error', 'An account with that email or username already exists.');
    header('Location: signup.php');
    exit;
}

// --- Create account ---
$hash = password_hash($password, PASSWORD_DEFAULT);
$pendingApproval = ($role === 'owner') ? 0 : 1;

$insertUserSql = "INSERT INTO users (full_name, phone, email, username, password_hash, payment_account, role, is_active)
    VALUES (:full_name, :phone, :email, :username, :hash, :payment_account, :role, :is_active)";
if (DB_DRIVER === 'pgsql') {
    $insertUserSql .= ' RETURNING id';
}
$stmt = $pdo->prepare($insertUserSql);
$stmt->execute([
    'full_name'       => $full_name,
    'phone'           => $phone,
    'email'           => $email,
    'username'        => $username,
    'hash'            => $hash,
    'payment_account' => $payment_account,
    'role'            => $role,
    'is_active'       => $pendingApproval,
]);

$userId = DB_DRIVER === 'pgsql'
    ? (int) $stmt->fetchColumn()
    : $pdo->lastInsertId();
unset($_SESSION['old_signup']);

if ($role === 'owner') {
    send_admin_new_owner_registration_alert($full_name, $email, $username);
    send_owner_approval_email($full_name, $email, false);
    flash_set('success', 'Registration received. Your request is under admin review. You will receive an email after approval.');
    header('Location: signup.php');
    exit;
}

// Auto login after sign up for customer accounts
$_SESSION['user_id']   = $userId;
$_SESSION['full_name'] = $full_name;
$_SESSION['username']  = $username;
$_SESSION['email']     = $email;
$_SESSION['phone']     = $phone;
$_SESSION['role']      = $role;

flash_set('success', 'Welcome to CRMS, ' . $full_name . '! Your account has been created.');
header('Location: dashboard.php');
exit;
