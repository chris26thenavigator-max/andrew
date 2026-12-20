<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php#profile');
    exit;
}

$user = current_user();
$ownerId = (int) ($user['id'] ?? 0);

$full_name = trim($_POST['full_name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$email = trim($_POST['email'] ?? '');
$username = trim($_POST['username'] ?? '');
$payment_account = trim($_POST['payment_account'] ?? '');
$current_password = $_POST['current_password'] ?? '';
$new_password = $_POST['new_password'] ?? '';
$paymentMethodsInput = $_POST['payment_methods'] ?? [];

$paymentMethods = [];
if (is_array($paymentMethodsInput)) {
    foreach ($paymentMethodsInput as $index => $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $methodName = trim((string) ($entry['method_name'] ?? ''));
        $accountDetails = trim((string) ($entry['account_details'] ?? ''));
        $isPrimary = isset($entry['is_primary']) && (string) $entry['is_primary'] === '1';

        if ($methodName === '' || $accountDetails === '') {
            continue;
        }

        $paymentMethods[] = [
            'method_name' => $methodName,
            'account_details' => $accountDetails,
            'is_primary' => $isPrimary,
        ];
    }
}

if ($full_name === '' || $phone === '' || $email === '' || $username === '') {
    flash_set('error', 'Please fill in all required profile details.');
    header('Location: dashboard.php#profile');
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash_set('error', 'Please enter a valid email address.');
    header('Location: dashboard.php#profile');
    exit;
}

$stmt = $pdo->prepare("SELECT id, password_hash, username, email FROM users WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $ownerId]);
$existingUser = $stmt->fetch();

if (!$existingUser) {
    flash_set('error', 'User profile could not be found.');
    header('Location: dashboard.php#profile');
    exit;
}

if ($current_password === '') {
    flash_set('error', 'Please enter your current password to confirm profile updates.');
    header('Location: dashboard.php#profile');
    exit;
}

if (!password_verify($current_password, $existingUser['password_hash'])) {
    flash_set('error', 'Current password is incorrect.');
    header('Location: dashboard.php#profile');
    exit;
}

$duplicateStmt = $pdo->prepare("SELECT id FROM users WHERE (email = :email OR username = :username) AND id != :id LIMIT 1");
$duplicateStmt->execute([
    'email' => $email,
    'username' => $username,
    'id' => $ownerId,
]);

if ($duplicateStmt->fetch()) {
    flash_set('error', 'That email or username is already in use by another account.');
    header('Location: dashboard.php#profile');
    exit;
}

$primaryMethod = null;
if ($paymentMethods !== []) {
    $primaryMethod = null;
    foreach ($paymentMethods as $method) {
        if ($method['is_primary']) {
            $primaryMethod = $method;
            break;
        }
    }
    if ($primaryMethod === null) {
        $primaryMethod = $paymentMethods[0];
        $paymentMethods[0]['is_primary'] = true;
    }
}

$legacyAccount = $primaryMethod['account_details'] ?? $payment_account;

$updateFields = [
    'full_name' => $full_name,
    'phone' => $phone,
    'email' => $email,
    'username' => $username,
    'payment_account' => $legacyAccount,
];

$sql = "UPDATE users SET full_name = :full_name, phone = :phone, email = :email, username = :username, payment_account = :payment_account";

if ($new_password !== '') {
    if (strlen($new_password) < 6) {
        flash_set('error', 'New password must be at least 6 characters long.');
        header('Location: dashboard.php#profile');
        exit;
    }
    $sql .= ", password_hash = :new_password_hash";
    $updateFields['new_password_hash'] = password_hash($new_password, PASSWORD_DEFAULT);
}

$sql .= " WHERE id = :id";
$updateFields['id'] = $ownerId;

$updateStmt = $pdo->prepare($sql);
$updateStmt->execute($updateFields);

$deletePaymentMethods = $pdo->prepare("DELETE FROM user_payment_methods WHERE user_id = :user_id");
$deletePaymentMethods->execute(['user_id' => $ownerId]);

if ($paymentMethods !== []) {
    $insertPaymentMethod = $pdo->prepare("INSERT INTO user_payment_methods (user_id, method_name, account_details, is_primary) VALUES (:user_id, :method_name, :account_details, :is_primary)");
    foreach ($paymentMethods as $method) {
        $insertPaymentMethod->execute([
            'user_id' => $ownerId,
            'method_name' => $method['method_name'],
            'account_details' => $method['account_details'],
            'is_primary' => $method['is_primary'] ? 1 : 0,
        ]);
    }
}

$_SESSION['full_name'] = $full_name;
$_SESSION['username'] = $username;

flash_set('success', 'Profile and payment methods updated successfully.');
header('Location: dashboard.php#profile');
exit;
