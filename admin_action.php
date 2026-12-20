<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mail.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$action = $_POST['action'] ?? '';

try {
    if ($action === 'toggle_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $targetState = (int) ($_POST['is_active'] ?? 1);

        if ($userId <= 0) {
            throw new RuntimeException('Invalid user selected.');
        }

        $stmt = $pdo->prepare("SELECT full_name, email, role FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $targetUser = $stmt->fetch();

        $stmt = $pdo->prepare("UPDATE users SET is_active = :is_active WHERE id = :id AND role != 'admin'");
        $stmt->execute([
            'is_active' => $targetState,
            'id' => $userId,
        ]);

        if ($targetUser && ($targetUser['role'] ?? '') === 'owner' && $targetState === 1) {
            send_owner_approval_email($targetUser['full_name'], $targetUser['email'], true);
        }

        flash_set('success', $targetState ? 'User account activated successfully.' : 'User account suspended successfully.');
        header('Location: dashboard.php#users');
        exit;
    }

    if ($action === 'delete_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);

        if ($userId <= 0) {
            throw new RuntimeException('Invalid user selected.');
        }

        $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id AND role != 'admin'");
        $stmt->execute(['id' => $userId]);

        flash_set('success', 'User account deleted successfully.');
        header('Location: dashboard.php#users');
        exit;
    }

    if ($action === 'approve_vehicle') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $status = trim($_POST['approval_status'] ?? 'Approved');

        if ($vehicleId <= 0 || !in_array($status, ['Approved', 'Rejected'], true)) {
            throw new RuntimeException('Invalid vehicle approval request.');
        }

        $vehicleStatus = $status === 'Approved' ? 'Available' : 'Maintenance';
        $stmt = $pdo->prepare("UPDATE vehicles SET approval_status = :approval_status, status = :status WHERE id = :id");
        $stmt->execute([
            'approval_status' => $status,
            'status' => $vehicleStatus,
            'id' => $vehicleId,
        ]);

        flash_set('success', $status === 'Approved' ? 'Vehicle approved successfully.' : 'Vehicle rejected successfully.');
        header('Location: dashboard.php#vehicles');
        exit;
    }

    if ($action === 'update_settings') {
        $commissionRate = trim($_POST['commission_rate'] ?? '12');
        $cancellationPolicy = trim($_POST['cancellation_policy'] ?? '');

        if ($commissionRate === '' || $cancellationPolicy === '') {
            throw new RuntimeException('Please provide all platform settings.');
        }

        $upsertSettingsSql = DB_DRIVER === 'pgsql'
            ? "INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :value)
                ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value"
            : "INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :value)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
        $stmt = $pdo->prepare($upsertSettingsSql);

        $stmt->execute(['key' => 'commission_rate', 'value' => $commissionRate]);
        $stmt->execute(['key' => 'cancellation_policy', 'value' => $cancellationPolicy]);

        flash_set('success', 'Platform settings updated successfully.');
        header('Location: dashboard.php#settings');
        exit;
    }

    if ($action === 'save_site_image') {
        $pageName = trim($_POST['page_name'] ?? '');

        if ($pageName === '' || !in_array($pageName, ['home', 'login', 'signup', 'car_details'], true)) {
            throw new RuntimeException('Please select a valid page for the uploaded image.');
        }

        if (!isset($_FILES['image']) || !is_uploaded_file($_FILES['image']['tmp_name'])) {
            throw new RuntimeException('Please upload a valid image file.');
        }

        $file = $_FILES['image'];
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            throw new RuntimeException('Only JPG, PNG, WEBP, and GIF images are allowed.');
        }

        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException('Unsupported image file extension.');
        }

        $targetDir = __DIR__;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Unable to create the site upload directory.');
        }

        $fileName = uniqid('site_', true) . '.' . $extension;
        $targetPath = $targetDir . '/' . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new RuntimeException('Unable to move the uploaded image.');
        }

        $imagePath = $fileName;

        $upsertImageSql = DB_DRIVER === 'pgsql'
            ? "INSERT INTO site_images (page_name, image_path) VALUES (:page_name, :image_path)
                ON CONFLICT (page_name) DO UPDATE SET image_path = EXCLUDED.image_path"
            : "INSERT INTO site_images (page_name, image_path) VALUES (:page_name, :image_path)
                ON DUPLICATE KEY UPDATE image_path = VALUES(image_path)";
        $stmt = $pdo->prepare($upsertImageSql);
        $stmt->execute([
            'page_name' => $pageName,
            'image_path' => $imagePath,
        ]);

        flash_set('success', 'Site image updated successfully.');
        header('Location: dashboard.php#settings');
        exit;
    }

    throw new RuntimeException('Invalid admin action requested.');
} catch (RuntimeException $e) {
    flash_set('error', $e->getMessage());
    header('Location: dashboard.php#settings');
    exit;
}
