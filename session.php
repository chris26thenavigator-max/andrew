<?php
/**
 * CRMS - Session bootstrap + auth helpers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function current_user(): ?array {
    if (!is_logged_in()) return null;
    return [
        'id'        => $_SESSION['user_id'],
        'full_name' => $_SESSION['full_name'] ?? 'User',
        'username'  => $_SESSION['username'] ?? '',
        'email'     => $_SESSION['email'] ?? '',
        'phone'     => $_SESSION['phone'] ?? '',
        'role'      => $_SESSION['role'] ?? 'owner',
    ];
}

function is_role(string $role): bool {
    $user = current_user();
    return $user !== null && strtolower($user['role'] ?? '') === strtolower($role);
}

function is_owner(): bool {
    return is_role('owner');
}

function is_admin(): bool {
    return is_role('admin');
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_role(string ...$roles): void {
    require_login();

    $user = current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    $allowed = array_map('strtolower', $roles);
    if (!in_array(strtolower($user['role'] ?? ''), $allowed, true)) {
        flash_set('error', 'You do not have permission to access that page.');
        header('Location: dashboard.php');
        exit;
    }
}

function flash_set(string $key, string $message): void {
    $_SESSION['flash'][$key] = $message;
}

function flash_get(string $key): ?string {
    if (!empty($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}
