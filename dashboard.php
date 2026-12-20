<?php
require_once 'session.php';
require_once 'db.php';
require_login();

$user = current_user();
$role = strtolower($user['role'] ?? 'owner');
$success = flash_get('success');

// Release vehicles whose confirmed rental period has ended.
$pdo->exec("UPDATE vehicles
        SET status = 'Available'
        WHERE status = 'Booked'
            AND NOT EXISTS (
                    SELECT 1 FROM bookings b
                    WHERE b.vehicle_id = vehicles.id
                        AND b.status = 'Confirmed'
                        AND b.return_date >= CURRENT_DATE
            )");

 $siteImages = [];
$siteImagesStmt = $pdo->query("SELECT page_name, image_path FROM site_images");
foreach ($siteImagesStmt->fetchAll() as $imageRow) {
    $siteImages[$imageRow['page_name']] = $imageRow['image_path'];
}

$siteSettings = [];
$siteSettingsStmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
foreach ($siteSettingsStmt->fetchAll() as $settingRow) {
    $siteSettings[$settingRow['setting_key']] = $settingRow['setting_value'];
}

$adminSettings = [
    'commission_rate' => $siteSettings['commission_rate'] ?? '12',
    'cancellation_policy' => $siteSettings['cancellation_policy'] ?? 'Free cancellation up to 48 hours before pickup.',
];

if ($role === 'admin') {
    $platformUsers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role != 'admin'")->fetchColumn();
    $platformVehicles = (int) $pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn();
    $platformBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    $platformEarnings = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'Received'")->fetchColumn();
    $pendingOwnerApprovals = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'owner' AND is_active = 0")->fetchColumn();

    $recentUsers = $pdo->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 8");
    $recentUsers = $recentUsers->fetchAll();

    $allUsers = $pdo->query("SELECT * FROM users WHERE role != 'admin' ORDER BY created_at DESC");
    $allUsers = $allUsers->fetchAll();

    $ownerApprovalQueue = $pdo->query("SELECT * FROM users WHERE role = 'owner' AND is_active = 0 ORDER BY created_at DESC");
    $ownerApprovalQueue = $ownerApprovalQueue->fetchAll();

    $vehicleApprovals = $pdo->query("SELECT v.*, u.full_name AS owner_name
                                    FROM vehicles v
                                    JOIN users u ON u.id = v.owner_id
                                    ORDER BY v.created_at DESC");
    $vehicleApprovals = $vehicleApprovals->fetchAll();

    $recentBookings = $pdo->query("SELECT b.*, v.brand, v.model, u.full_name AS owner_name,
                                      p.amount, p.method, p.status AS payment_status
                                   FROM bookings b
                                   JOIN vehicles v ON v.id = b.vehicle_id
                                   JOIN users u ON u.id = v.owner_id
                                   LEFT JOIN payments p ON p.booking_id = b.id
                                   ORDER BY b.created_at DESC LIMIT 8");
    $recentBookings = $recentBookings->fetchAll();

    $recentPayments = $pdo->query("SELECT p.*, b.full_name, v.brand, v.model
                                   FROM payments p
                                   JOIN bookings b ON b.id = p.booking_id
                                   JOIN vehicles v ON v.id = b.vehicle_id
                                   ORDER BY p.created_at DESC LIMIT 8");
    $recentPayments = $recentPayments->fetchAll();

    $paymentReviews = $pdo->query("SELECT b.*, v.brand, v.model, u.full_name AS owner_name,
                                      p.id AS payment_id, p.amount, p.method, p.status AS payment_status
                                   FROM bookings b
                                   JOIN vehicles v ON v.id = b.vehicle_id
                                   JOIN users u ON u.id = v.owner_id
                                   LEFT JOIN payments p ON p.booking_id = b.id
                                   ORDER BY b.created_at DESC");
    $paymentReviews = $paymentReviews->fetchAll();

    $allVehicles = $pdo->query("SELECT v.*, u.full_name AS owner_name
                                FROM vehicles v
                                JOIN users u ON u.id = v.owner_id
                                ORDER BY v.created_at DESC");
    $allVehicles = $allVehicles->fetchAll();

    $ownerUsers = $pdo->query("SELECT * FROM users WHERE role = 'owner' ORDER BY created_at DESC LIMIT 8");
    $ownerUsers = $ownerUsers->fetchAll();

    $customerUsers = $pdo->query("SELECT * FROM users WHERE role = 'customer' ORDER BY created_at DESC LIMIT 8");
    $customerUsers = $customerUsers->fetchAll();

    $adminBookings = $pdo->query("SELECT b.*, v.brand, v.model, u.full_name AS owner_name,
                                  p.amount, p.method, p.status AS payment_status
                                   FROM bookings b
                                   JOIN vehicles v ON v.id = b.vehicle_id
                                   JOIN users u ON u.id = v.owner_id
                                   LEFT JOIN payments p ON p.booking_id = b.id
                                   ORDER BY b.created_at DESC LIMIT 10");
    $adminBookings = $adminBookings->fetchAll();

    $todayBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE CAST(created_at AS DATE) = CURRENT_DATE")->fetchColumn();
    $activeRentals = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'Confirmed'")->fetchColumn();
    $newUserSignups = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE CAST(created_at AS DATE) = CURRENT_DATE")->fetchColumn();
    $monthStart = date('Y-m-01');
    $nextMonthStart = date('Y-m-01', strtotime('first day of next month'));
    $monthlyRevenueStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments
        WHERE status = 'Received' AND created_at >= :month_start AND created_at < :next_month_start");
    $monthlyRevenueStmt->execute([
        'month_start' => $monthStart,
        'next_month_start' => $nextMonthStart,
    ]);
    $monthlyRevenue = (float) $monthlyRevenueStmt->fetchColumn();

    $quickAlerts = [
        $pendingOwnerApprovals > 0 ? $pendingOwnerApprovals . ' car owner registration(s) require approval' : 'No new owner registration approvals pending',
        '5 vehicles are awaiting review',
        '2 payout requests are queued for approval'
    ];
} elseif ($role === 'customer') {
    $customerPhone = $user['phone'] ?? '';

    $customerBookings = [];
    $customerPayments = [];
    $customerBookingsCount = 0;
    $customerTotalSpent = 0.0;
    $customerPendingCount = 0;

    if ($customerPhone !== '') {
        $customerBookingsStmt = $pdo->prepare("SELECT b.*, v.brand, v.model, v.cover_image, v.location,
                                              p.amount, p.method, p.status AS payment_status
                                              FROM bookings b
                                              JOIN vehicles v ON v.id = b.vehicle_id
                                              LEFT JOIN payments p ON p.booking_id = b.id
                                              WHERE b.phone_number = :phone
                                              ORDER BY b.created_at DESC");
        $customerBookingsStmt->execute(['phone' => $customerPhone]);
        $customerBookings = $customerBookingsStmt->fetchAll();
        $customerBookingsCount = count($customerBookings);

        $customerTotalSpentStmt = $pdo->prepare("SELECT COALESCE(SUM(p.amount),0)
                                                FROM payments p
                                                JOIN bookings b ON b.id = p.booking_id
                                                WHERE b.phone_number = :phone
                                                  AND p.status = 'Received'");
        $customerTotalSpentStmt->execute(['phone' => $customerPhone]);
        $customerTotalSpent = (float) $customerTotalSpentStmt->fetchColumn();

        $customerPendingStmt = $pdo->prepare("SELECT COUNT(*)
                                             FROM bookings b
                                             LEFT JOIN payments p ON p.booking_id = b.id
                                             WHERE b.phone_number = :phone
                                               AND (p.status IS NULL OR p.status != 'Received')");
        $customerPendingStmt->execute(['phone' => $customerPhone]);
        $customerPendingCount = (int) $customerPendingStmt->fetchColumn();

        $customerPaymentsStmt = $pdo->prepare("SELECT p.*, b.full_name, b.phone_number, v.brand, v.model
                                              FROM payments p
                                              JOIN bookings b ON b.id = p.booking_id
                                              JOIN vehicles v ON v.id = b.vehicle_id
                                              WHERE b.phone_number = :phone
                                              ORDER BY p.created_at DESC");
        $customerPaymentsStmt->execute(['phone' => $customerPhone]);
        $customerPayments = $customerPaymentsStmt->fetchAll();
    }
} else {
    $ownerId = $user['id'];

    $ownerProfile = $pdo->prepare("SELECT id, full_name, phone, email, username, payment_account FROM users WHERE id = :id LIMIT 1");
    $ownerProfile->execute(['id' => $ownerId]);
    $ownerProfile = $ownerProfile->fetch();

    $ownerPaymentMethods = $pdo->prepare("SELECT method_name, account_details, is_primary FROM user_payment_methods WHERE user_id = :id ORDER BY is_primary DESC, created_at ASC");
    $ownerPaymentMethods->execute(['id' => $ownerId]);
    $ownerPaymentMethods = $ownerPaymentMethods->fetchAll();

    $myVehiclesCount = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE owner_id = :id");
    $myVehiclesCount->execute(['id' => $ownerId]);
    $myVehiclesCount = (int) $myVehiclesCount->fetchColumn();

    $totalBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings b JOIN vehicles v ON v.id=b.vehicle_id WHERE v.owner_id = :id");
    $totalBookings->execute(['id' => $ownerId]);
    $totalBookings = (int) $totalBookings->fetchColumn();

    $totalEarnings = $pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p
                                     JOIN bookings b ON b.id = p.booking_id
                                     JOIN vehicles v ON v.id = b.vehicle_id
                                     WHERE v.owner_id = :id AND p.status = 'Received'");
    $totalEarnings->execute(['id' => $ownerId]);
    $totalEarnings = (float) $totalEarnings->fetchColumn();

    $pendingRequests = $pdo->prepare("SELECT COUNT(*) FROM bookings b JOIN vehicles v ON v.id=b.vehicle_id WHERE v.owner_id = :id AND b.status = 'Pending'");
    $pendingRequests->execute(['id' => $ownerId]);
    $pendingRequests = (int) $pendingRequests->fetchColumn();

    $recentBookings = $pdo->prepare("SELECT b.*, v.brand, v.model FROM bookings b
                                      JOIN vehicles v ON v.id = b.vehicle_id
                                      WHERE v.owner_id = :id ORDER BY b.created_at DESC LIMIT 8");
    $recentBookings->execute(['id' => $ownerId]);
    $recentBookings = $recentBookings->fetchAll();

    $recentPayments = $pdo->prepare("SELECT p.*, b.full_name FROM payments p
                                      JOIN bookings b ON b.id = p.booking_id
                                      JOIN vehicles v ON v.id = b.vehicle_id
                                      WHERE v.owner_id = :id ORDER BY p.created_at DESC LIMIT 8");
    $recentPayments->execute(['id' => $ownerId]);
    $recentPayments = $recentPayments->fetchAll();

    $myVehicles = $pdo->prepare("SELECT * FROM vehicles WHERE owner_id = :id ORDER BY created_at DESC");
    $myVehicles->execute(['id' => $ownerId]);
    $myVehicles = $myVehicles->fetchAll();

    $maintenanceVehicles = $pdo->prepare("SELECT * FROM vehicles WHERE owner_id = :id AND status = 'Maintenance' ORDER BY created_at DESC");
    $maintenanceVehicles->execute(['id' => $ownerId]);
    $maintenanceVehicles = $maintenanceVehicles->fetchAll();

   /* $maintenanceHistory = $pdo->prepare("SELECT vh.*, v.brand, v.model, v.plate_number
                                        FROM vehicle_service_history vh
                                        JOIN vehicles v ON v.id = vh.vehicle_id
                                        WHERE v.owner_id = :id
                                        ORDER BY vh.service_date DESC, vh.created_at DESC");
    $maintenanceHistory->execute(['id' => $ownerId]);
    $maintenanceHistory = $maintenanceHistory->fetchAll();

    $maintenanceHistoryMap = [];
    foreach ($maintenanceHistory as $historyRow) {
        $maintenanceHistoryMap[(int) $historyRow['vehicle_id']][] = $historyRow;
    }*/
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260920-2">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<body data-flash-success="<?= htmlspecialchars($success ?? '') ?>">
<header class="site-header">
    <div class="nav-wrap container" style="justify-content:space-between;">
        <a href="index.php" class="brand">
            <span class="brand-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="7" cy="16" r="1.4" fill="currentColor"/><circle cx="17" cy="16" r="1.4" fill="currentColor"/></svg>
            </span>
            <span class="brand-text">CRMS<small>Car Rental Marketplace</small></span>
        </a>
        <a href="dashboard.php" class="user-chip">
            <span class="avatar"><?= strtoupper(substr($user['full_name'],0,1)) ?></span>
            <?= htmlspecialchars($user['full_name']) ?>
            <span class="muted small">(<?= ucfirst($role) ?>)</span>
        </a>
    </div>
</header>

<button type="button" id="dashboardMobileToggle" class="dashboard-mobile-toggle" aria-expanded="false" aria-controls="dashboardSidebar" aria-label="Open dashboard navigation">
    <span></span><span></span><span></span>
</button>
<button type="button" id="dashboardSidebarBackdrop" class="dashboard-sidebar-backdrop" aria-label="Close dashboard navigation"></button>

<div class="dash-shell">
    <aside class="dash-sidebar" id="dashboardSidebar">
        <div class="sidebar-brand">
            <span class="avatar"><?= strtoupper(substr($user['full_name'], 0, 1)) ?></span>
            <div>
                <strong><?= htmlspecialchars($user['full_name']) ?></strong>
                <small><?= ucfirst($role) ?></small>
            </div>
        </div>

        <div class="sidebar-group">
            <div class="sidebar-group-title">Navigation</div>
            <a href="dashboard.php" class="nav-link active">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="8" height="8" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="13" y="3" width="8" height="8" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="3" y="13" width="8" height="8" rx="1.5" stroke="currentColor" stroke-width="1.6"/><rect x="13" y="13" width="8" height="8" rx="1.5" stroke="currentColor" stroke-width="1.6"/></svg>
                Dashboard
            </a>
            <?php if ($role === 'admin'): ?>
                <a href="#users" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                    Users
                </a>
                <a href="#all-vehicles" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    Vehicles
                </a>
                <a href="#vehicle-approvals" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M7 7h10v10H7zM10 10h4v4h-4z" stroke="currentColor" stroke-width="1.6"/><path d="M4 4h16v16H4z" stroke="currentColor" stroke-width="1.6"/></svg>
                    Approvals
                </a>
                <a href="#payment-review" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg>
                    Payments
                </a>
                <a href="#settings" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.6"/><path d="M19.4 15a1.6 1.6 0 0 0 .32 1.75l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06A1.6 1.6 0 0 0 15 19.4a1.6 1.6 0 0 0-1 .93 1.6 1.6 0 0 0-.17 1.11l.03.21a2 2 0 1 1-3.98 0l.03-.21A1.6 1.6 0 0 0 9 19.4a1.6 1.6 0 0 0-1.75.32l-.06.06A2 2 0 1 1 4.36 16.35l.06-.06A1.6 1.6 0 0 0 4.6 15a1.6 1.6 0 0 0-.93-1 1.6 1.6 0 0 0-1.11-.17l-.21.03a2 2 0 1 1 0-3.98l.21.03A1.6 1.6 0 0 0 4.6 9a1.6 1.6 0 0 0-.32-1.75l-.06-.06A2 2 0 1 1 6.95 4.36l.06.06A1.6 1.6 0 0 0 9 4.6a1.6 1.6 0 0 0 1-.93 1.6 1.6 0 0 0 .17-1.11l-.03-.21a2 2 0 1 1 3.98 0l-.03.21A1.6 1.6 0 0 0 15 4.6a1.6 1.6 0 0 0 1.75-.32l.06-.06A2 2 0 1 1 19.64 7.65l-.06.06A1.6 1.6 0 0 0 19.4 9c.2.34.55.59.93.72.38.13.8.13 1.11.17l.21-.03a2 2 0 1 1 0 3.98l-.21-.03a1.6 1.6 0 0 0-1.11.17c-.38.13-.73.38-.93.72z" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>
                    Settings
                </a>
            <?php elseif ($role === 'owner'): ?>
                <a href="#my-vehicles" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    My Vehicles
                </a>
                <a href="#bookings" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg>
                    Bookings
                </a>
                <a href="#payments" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg>
                    Payments
                </a>
                <a href="#profile" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                    Profile
                </a>
                <a href="#maintenance" class="nav-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M10 4h7a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M14 12H3m0 0l3.5-3.5M3 12l3.5 3.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Maintenance
                </a>
            <?php endif; ?>
        </div>

        <div class="sidebar-group">
            <div class="sidebar-group-title">Reports</div>
            <a href="reports.php" class="nav-link">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 18V6m7 12V3m7 15v-8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M3 18h18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                Generate Report
            </a>
        </div>

        <div class="sidebar-group">
            <div class="sidebar-group-title">Account</div>
            <a href="logout.php" data-confirm="Are you sure you want to log out?">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M9 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M16 17l5-5-5-5M21 12H9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Logout
            </a>
        </div>
    </aside>

    <main class="dash-main">
        <div class="dash-top">
            <div class="dash-intro">
                <p class="dash-welcome">Welcome, <?= htmlspecialchars($user['full_name']) ?>!</p>
                <h1><?= $role === 'admin' ? 'Admin Dashboard' : ($role === 'customer' ? 'Customer Dashboard' : 'Owner Dashboard') ?></h1>
            </div>
            <div class="dash-toolbar">
                <button type="button" id="dashboardThemeToggle" class="btn btn-outline btn-sm">Toggle Theme</button>
                <?php if ($role === 'owner'): ?>
                    <a href="#vehicle-form" class="btn btn-primary btn-sm">+ Add Vehicle</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

        <?php if ($role === 'admin'): ?>
            <div class="panel quick-actions-panel">
                <div class="panel-head">
                    <h3>Quick Actions</h3>
                </div>
                <div class="quick-actions-grid">
                    <a href="#users" class="action-chip">Manage Users</a>
                    <a href="#all-vehicles" class="action-chip">View Vehicles</a>
                    <a href="#vehicle-approvals" class="action-chip">Approve Vehicles</a>
                    <a href="#payment-review" class="action-chip">Review Payments</a>
                    <a href="reports.php" class="action-chip">Generate Report</a>
                    <a href="#settings" class="action-chip">Platform Settings</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($role === 'admin'): ?>
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></div>
                    <div class="stat-value"><?= $platformUsers ?></div>
                    <div class="stat-label">Registered Users</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></div>
                    <div class="stat-value"><?= $platformVehicles ?></div>
                    <div class="stat-label">Active Listings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value"><?= $platformBookings ?></div>
                    <div class="stat-label">Platform Bookings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value">TZS <?= number_format((float) $platformEarnings) ?></div>
                    <div class="stat-label">Platform Revenue</div>
                </div>
            </div>

            <div class="panel report-generator-panel">
                <div class="panel-head">
                    <h3>Report Generator</h3>
                    <span class="muted small">Quick insights</span>
                </div>
                <div class="report-generator-body">
                    <p>Generate a complete platform overview for bookings, revenue, approvals, and the busiest locations.</p>
                    <div class="report-cta-row">
                        <a href="reports.php" class="btn btn-primary">Generate Report</a>
                        <a href="#settings" class="btn btn-outline">Open Settings</a>
                    </div>
                </div>
            </div>

            <?php if ($pendingOwnerApprovals > 0): ?>
                <div class="panel" id="owner-approvals">
                    <div class="panel-head">
                        <h3>Owner Registration Approvals</h3>
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr><th>Name</th><th>Phone</th><th>Email</th><th>Joined</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ownerApprovalQueue as $pendingOwner): ?>
                                <tr>
                                    <td><?= htmlspecialchars($pendingOwner['full_name']) ?></td>
                                    <td><?= htmlspecialchars($pendingOwner['phone']) ?></td>
                                    <td><?= htmlspecialchars($pendingOwner['email']) ?></td>
                                    <td><?= htmlspecialchars(date('Y-m-d', strtotime($pendingOwner['created_at']))) ?></td>
                                    <td>
                                        <form action="admin_action.php" method="POST" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle_user">
                                            <input type="hidden" name="user_id" value="<?= (int) $pendingOwner['id'] ?>">
                                            <input type="hidden" name="is_active" value="1">
                                            <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div class="panel" id="users">
                <div class="panel-head">
                    <h3>All Users</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allUsers as $userRow): ?>
                            <tr>
                                <td><?= htmlspecialchars($userRow['full_name']) ?></td>
                                <td><?= htmlspecialchars($userRow['username']) ?></td>
                                <td><?= htmlspecialchars($userRow['email']) ?></td>
                                <td><span class="status-pill status-<?= strtolower($userRow['role']) ?>"><?= ucfirst($userRow['role']) ?></span></td>
                                <td><span class="status-pill <?= (int) $userRow['is_active'] === 1 ? 'status-confirmed' : 'status-pending' ?>"><?= (int) $userRow['is_active'] === 1 ? 'Active' : 'Pending' ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <form action="admin_action.php" method="POST" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle_user">
                                            <input type="hidden" name="user_id" value="<?= (int) $userRow['id'] ?>">
                                            <input type="hidden" name="is_active" value="<?= (int) $userRow['is_active'] === 1 ? 0 : 1 ?>">
                                            <button type="submit" class="btn btn-outline btn-sm"><?= (int) $userRow['is_active'] === 1 ? 'Suspend' : 'Approve' ?></button>
                                        </form>
                                        <form action="admin_action.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this account permanently?');">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?= (int) $userRow['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$allUsers): ?>
                            <tr><td colspan="6" class="muted">No users yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="all-vehicles">
                <div class="panel-head">
                    <h3>All Vehicles</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Vehicle</th><th>Owner</th><th>Price/Day</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allVehicles as $vehicle): ?>
                            <tr>
                                <td><?= htmlspecialchars($vehicle['brand'].' '.$vehicle['model']) ?> <span class="muted small">(<?= htmlspecialchars($vehicle['plate_number']) ?>)</span></td>
                                <td><?= htmlspecialchars($vehicle['owner_name']) ?></td>
                                <td>TZS <?= number_format($vehicle['price_per_day']) ?></td>
                                <td><span class="status-pill status-<?= $vehicle['status'] === 'Available' ? 'confirmed' : ($vehicle['status'] === 'Booked' ? 'pending' : 'cancelled') ?>"><?= $vehicle['status'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$allVehicles): ?>
                            <tr><td colspan="4" class="muted">No vehicles listed.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="vehicle-approvals">
                <div class="panel-head">
                    <h3>Vehicle Approval Queue</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Vehicle</th><th>Owner</th><th>Approval</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehicleApprovals as $vehicle): ?>
                            <tr>
                                <td><?= htmlspecialchars($vehicle['brand'].' '.$vehicle['model']) ?> <span class="muted small">(<?= htmlspecialchars($vehicle['plate_number']) ?>)</span></td>
                                <td><?= htmlspecialchars($vehicle['owner_name']) ?></td>
                                <td><span class="status-pill status-<?= strtolower($vehicle['status']) ?>"><?= htmlspecialchars($vehicle['status']) ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <form action="admin_action.php" method="POST" style="display:inline;">
                                            <input type="hidden" name="action" value="approve_vehicle">
                                            <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['id'] ?>">
                                            <input type="hidden" name="approval_status" value="Approved">
                                            <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                                        </form>
                                        <form action="admin_action.php" method="POST" style="display:inline;" onsubmit="return confirm('Reject this vehicle?');">
                                            <input type="hidden" name="action" value="approve_vehicle">
                                            <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['id'] ?>">
                                            <input type="hidden" name="approval_status" value="Rejected">
                                            <button type="submit" class="btn btn-danger btn-sm">Reject</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$vehicleApprovals): ?>
                            <tr><td colspan="4" class="muted">No vehicles available.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="payment-review">
                <div class="panel-head">
                    <h3>Payment Confirmation Review</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Customer</th><th>Vehicle</th><th>Amount</th><th>Method</th><th>Status</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentReviews as $review): ?>
                            <tr>
                                <td><?= htmlspecialchars($review['full_name']) ?></td>
                                <td><?= htmlspecialchars($review['brand'].' '.$review['model']) ?></td>
                                <td>TZS <?= number_format((float) ($review['amount'] ?? 0)) ?></td>
                                <td><?= htmlspecialchars($review['method'] ?? 'M-Pesa') ?></td>
                                <td>
                                    <span class="status-pill status-<?= strtolower($review['payment_status'] ?? 'pending') ?>"><?= htmlspecialchars($review['payment_status'] ?? 'Pending') ?></span>
                                </td>
                                <td>
                                    <?php if (($review['payment_status'] ?? 'Pending') !== 'Received'): ?>
                                        <form action="payment_action.php" method="POST" style="margin:0;">
                                            <input type="hidden" name="action" value="confirm_payment">
                                            <input type="hidden" name="booking_id" value="<?= (int) $review['id'] ?>">
                                            <input type="hidden" name="payment_id" value="<?= (int) ($review['payment_id'] ?? 0) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Confirm Payment</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted small">Confirmed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$paymentReviews): ?>
                            <tr><td colspan="6" class="muted">No bookings available for payment review.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="settings">
                <div class="panel-head">
                    <h3>Platform Settings</h3>
                </div>
                <form action="admin_action.php" method="POST" class="vehicle-form-grid">
                    <input type="hidden" name="action" value="update_settings">
                    <div class="field-group">
                        <label for="commission_rate">Commission Rate (%)</label>
                        <input id="commission_rate" name="commission_rate" type="number" min="0" max="100" value="<?= htmlspecialchars($adminSettings['commission_rate']) ?>" required>
                    </div>
                    <div class="field-group full-width">
                        <label for="cancellation_policy">Cancellation Policy</label>
                        <textarea id="cancellation_policy" name="cancellation_policy" rows="3" required><?= htmlspecialchars($adminSettings['cancellation_policy']) ?></textarea>
                    </div>
                    <div class="form-actions full-width">
                        <button type="submit" class="btn btn-primary">Save Settings</button>
                    </div>
                </form>

                <div class="settings-separator" style="margin-top:28px; border-top:1px solid rgba(255,255,255,0.08); padding-top:24px;">
                    <h3>Manage Side Images</h3>
                    <div class="vehicle-form-grid">
                        <form action="admin_action.php" method="POST" enctype="multipart/form-data" class="field-group full-width" style="margin-bottom:0;">
                            <input type="hidden" name="action" value="save_site_image">
                            <label for="page_name">Page</label>
                            <select id="page_name" name="page_name" required>
                                <option value="home">Home Page</option>
                                <option value="login">Login Page</option>
                                <option value="signup">Sign Up Page</option>
                                <option value="car_details">Car Details Page</option>
                            </select>
                            <label for="image" style="margin-top:12px;">Upload Image</label>
                            <input id="image" name="image" type="file" accept="image/*" required>
                            <div class="form-actions" style="margin-top:14px;">
                                <button type="submit" class="btn btn-primary btn-sm">Upload Side Image</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php elseif ($role === 'customer'): ?>
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value"><?= $customerBookingsCount ?></div>
                    <div class="stat-label">My Bookings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value">TZS <?= number_format((float) $customerTotalSpent) ?></div>
                    <div class="stat-label">Total Spent</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M12 8v4l3 2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></div>
                    <div class="stat-value"><?= $customerPendingCount ?></div>
                    <div class="stat-label">Pending Status</div>
                </div>
            </div>

            <div class="panel" id="bookings">
                <div class="panel-head">
                    <h3>My Bookings</h3>
                    <a href="#" class="link-accent small" data-toggle-rows="#customerBookingsTable">View All</a>
                </div>
                <table class="data-table" id="customerBookingsTable">
                    <thead>
                        <tr><th>Vehicle</th><th>Dates</th><th>Booking Status</th><th>Payment</th><th>Receipt</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customerBookings as $i => $booking): ?>
                            <tr class="<?= $i >= 4 ? 'extra-row' : '' ?>" style="<?= $i >= 4 ? 'display:none;' : '' ?>">
                                <td>
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <img src="<?= htmlspecialchars(crms_image_url($booking['cover_image'] ?? 'car-placeholder.jpg')) ?>" alt="" onerror="this.src='https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?q=80&w=400&auto=format&fit=crop'" style="width:52px; height:38px; object-fit:cover; border-radius:8px;">
                                        <span><?= htmlspecialchars($booking['brand'].' '.$booking['model']) ?></span>
                                    </div>
                                </td>
                                <td><?= date('d M', strtotime($booking['pickup_date'])) ?> - <?= date('d M', strtotime($booking['return_date'])) ?></td>
                                <td><span class="status-pill status-<?= strtolower($booking['status']) ?>"><?= htmlspecialchars($booking['status']) ?></span></td>
                                <td>
                                    <div style="display:flex; flex-direction:column; gap:4px;">
                                        <span><?= htmlspecialchars($booking['method'] ?? 'Pending') ?></span>
                                        <small class="muted small"><?= htmlspecialchars($booking['payment_status'] ?? 'Pending') ?></small>
                                    </div>
                                </td>
                                <td><a href="receipt.php?booking_id=<?= (int) $booking['id'] ?>" class="link-accent small">View Receipt</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$customerBookings): ?>
                            <tr><td colspan="5" class="muted">No bookings yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="payments">
                <div class="panel-head">
                    <h3>My Payments</h3>
                    <a href="#" class="link-accent small" data-toggle-rows="#customerPaymentsTable">View All</a>
                </div>
                <table class="data-table" id="customerPaymentsTable">
                    <thead>
                        <tr><th>Vehicle</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customerPayments as $i => $payment): ?>
                            <tr class="<?= $i >= 4 ? 'extra-row' : '' ?>" style="<?= $i >= 4 ? 'display:none;' : '' ?>">
                                <td><?= htmlspecialchars($payment['brand'].' '.$payment['model']) ?></td>
                                <td>TZS <?= number_format((float) $payment['amount']) ?></td>
                                <td><?= htmlspecialchars($payment['method']) ?></td>
                                <td><span class="status-pill status-<?= strtolower($payment['status']) ?>"><?= htmlspecialchars($payment['status']) ?></span></td>
                                <td><?= date('d M Y', strtotime($payment['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$customerPayments): ?>
                            <tr><td colspan="5" class="muted">No payment records yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="stat-grid">
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></div>
                    <div class="stat-value"><?= $myVehiclesCount ?></div>
                    <div class="stat-label">My Vehicles</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value"><?= $totalBookings ?></div>
                    <div class="stat-label">Total Bookings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg></div>
                    <div class="stat-value">TZS <?= number_format($totalEarnings) ?></div>
                    <div class="stat-label">Total Earnings</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M12 8v4l3 2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></div>
                    <div class="stat-value"><?= $pendingRequests ?></div>
                    <div class="stat-label">Pending Requests</div>
                </div>
            </div>

            <div class="panel report-generator-panel">
                <div class="panel-head">
                    <h3>Report Generator</h3>
                    <span class="muted small">Quick insights</span>
                </div>
                <div class="report-generator-body">
                    <p>Generate a complete overview of your vehicles, bookings, earnings, and recent payment activity.</p>
                    <div class="report-cta-row">
                        <a href="reports.php" class="btn btn-primary">Generate Report</a>
                    </div>
                </div>
            </div>

            <div class="panel" id="bookings">
                <div class="panel-head">
                    <h3>Recent Bookings</h3>
                    <a href="#" class="link-accent small" data-toggle-rows="#bookingsTable">View All</a>
                </div>
                <table class="data-table" id="bookingsTable">
                    <thead>
                        <tr><th>Customer</th><th>Vehicle</th><th>Dates</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentBookings as $i => $b): ?>
                        <tr class="<?= $i >= 4 ? 'extra-row' : '' ?>" style="<?= $i >= 4 ? 'display:none;' : '' ?>">
                            <td><?= htmlspecialchars($b['full_name']) ?></td>
                            <td><?= htmlspecialchars($b['brand'].' '.$b['model']) ?></td>
                            <td><?= date('d M', strtotime($b['pickup_date'])) ?> - <?= date('d M', strtotime($b['return_date'])) ?></td>
                            <td><span class="status-pill status-<?= strtolower($b['status']) ?>"><?= $b['status'] ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$recentBookings): ?>
                            <tr><td colspan="4" class="muted">No bookings yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="payments">
                <div class="panel-head">
                    <h3>Recent Payments</h3>
                    <a href="#" class="link-accent small" data-toggle-rows="#paymentsTable">View All</a>
                </div>
                <table class="data-table" id="paymentsTable">
                    <thead>
                        <tr><th>Customer</th><th>Amount</th><th>Method</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPayments as $i => $p): ?>
                        <tr class="<?= $i >= 4 ? 'extra-row' : '' ?>" style="<?= $i >= 4 ? 'display:none;' : '' ?>">
                            <td><?= htmlspecialchars($p['full_name']) ?></td>
                            <td>TZS <?= number_format($p['amount']) ?></td>
                            <td><?= htmlspecialchars($p['method']) ?></td>
                            <td><span class="status-pill status-<?= strtolower($p['status']) ?>"><?= $p['status'] ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$recentPayments): ?>
                            <tr><td colspan="4" class="muted">No payments yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="vehicle-form">
                <div class="panel-head">
                    <h3 id="vehicle-form-title">Add New Vehicle</h3>
                </div>
                <form id="vehicleForm" action="vehicle_action.php" method="POST" enctype="multipart/form-data" class="vehicle-form-grid">
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" id="vehicle_id" name="vehicle_id" value="">
                    <div class="field-group">
                        <label for="brand">Brand</label>
                        <input id="brand" name="brand" type="text" required>
                    </div>
                    <div class="field-group">
                        <label for="model">Model</label>
                        <input id="model" name="model" type="text" required>
                    </div>
                    <div class="field-group">
                        <label for="vehicle_type">Vehicle Type</label>
                        <select id="vehicle_type" name="vehicle_type" required>
                            <option value="Sedan">Sedan</option>
                            <option value="SUV">SUV</option>
                            <option value="Hatchback">Hatchback</option>
                            <option value="Van">Van</option>
                            <option value="Pickup">Pickup</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label for="year">Year</label>
                        <input id="year" name="year" type="number" min="1900" max="2100" required>
                    </div>
                    <div class="field-group">
                        <label for="plate_number">Plate Number</label>
                        <input id="plate_number" name="plate_number" type="text" required>
                    </div>
                    <div class="field-group">
                        <label for="price_per_day">Price per Day (TZS)</label>
                        <input id="price_per_day" name="price_per_day" type="number" min="1000" step="1000" placeholder="e.g. 40000" required>
                    </div>
                    <div class="field-group">
                        <label for="mileage">Mileage</label>
                        <input id="mileage" name="mileage" type="number" min="0" value="0">
                    </div>
                    <div class="field-group">
                        <label for="fuel_type">Fuel Type</label>
                        <select id="fuel_type" name="fuel_type">
                            <option value="Petrol">Petrol</option>
                            <option value="Diesel">Diesel</option>
                            <option value="Hybrid">Hybrid</option>
                            <option value="Electric">Electric</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label for="transmission">Transmission</label>
                        <select id="transmission" name="transmission">
                            <option value="Automatic">Automatic</option>
                            <option value="Manual">Manual</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label for="vehicle_condition">Condition</label>
                        <select id="vehicle_condition" name="vehicle_condition">
                            <option value="Excellent">Excellent</option>
                            <option value="Good">Good</option>
                            <option value="Fair">Fair</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label for="location">Location</label>
                        <input id="location" name="location" type="text" value="Dodoma" required>
                    </div>
                    <div class="field-group full-width">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" rows="4"></textarea>
                    </div>
                    <div class="field-group">
                        <label for="cover_image">Vehicle Image</label>
                        <input id="cover_image" name="cover_image" type="file" accept="image/*">
                        <small class="muted small">Upload a new image for the vehicle cover photo.</small>
                    </div>
                    <div class="field-group">
                        <label for="gallery_images">Gallery Images</label>
                        <input id="gallery_images" name="gallery_images[]" type="file" accept="image/*" multiple>
                        <small class="muted small">Optional extra images for the car details gallery.</small>
                    </div>
                    <div class="field-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="Available">Available</option>
                            <option value="Booked">Booked</option>
                            <option value="Maintenance">Maintenance</option>
                        </select>
                    </div>
                    <div class="form-actions full-width">
                        <button type="submit" class="btn btn-primary">Save Vehicle</button>
                    </div>
                </form>
            </div>

            <div class="panel" id="profile">
                <div class="panel-head">
                    <h3>Profile & Account Details</h3>
                </div>
                <form action="profile_action.php" method="POST" class="vehicle-form-grid">
                    <div class="field-group">
                        <label for="full_name">Full Name</label>
                        <input id="full_name" name="full_name" type="text" value="<?= htmlspecialchars($ownerProfile['full_name'] ?? '') ?>" required>
                    </div>
                    <div class="field-group">
                        <label for="phone">Phone</label>
                        <input id="phone" name="phone" type="tel" value="<?= htmlspecialchars($ownerProfile['phone'] ?? '') ?>" required>
                    </div>
                    <div class="field-group">
                        <label for="email">Email</label>
                        <input id="email" name="email" type="email" value="<?= htmlspecialchars($ownerProfile['email'] ?? '') ?>" required>
                    </div>
                    <div class="field-group">
                        <label for="username">Username</label>
                        <input id="username" name="username" type="text" value="<?= htmlspecialchars($ownerProfile['username'] ?? '') ?>" required>
                    </div>
                    <div class="field-group" style="grid-column:1/-1;">
                        <label>Payment Methods</label>
                        <div id="payment-methods-list" class="payment-methods-list">
                            <?php if ($ownerPaymentMethods): ?>
                                <?php foreach ($ownerPaymentMethods as $methodIndex => $method): ?>
                                    <div class="payment-method-row">
                                        <div class="field-group" style="margin:0;">
                                            <label>Method</label>
                                            <select name="payment_methods[<?= $methodIndex ?>][method_name]" required>
                                                <option value="">Select method</option>
                                                <?php foreach (['M-Pesa', 'Airtel Money', 'Bank Transfer', 'Cash'] as $availableMethod): ?>
                                                    <option value="<?= htmlspecialchars($availableMethod) ?>" <?= trim((string) ($method['method_name'] ?? '')) === $availableMethod ? 'selected' : '' ?>><?= htmlspecialchars($availableMethod) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="field-group" style="margin:0;">
                                            <label>Account / Number</label>
                                            <input type="text" name="payment_methods[<?= $methodIndex ?>][account_details]" value="<?= htmlspecialchars((string) ($method['account_details'] ?? '')) ?>" placeholder="0712XXXXXX or account name" required>
                                        </div>
                                        <label class="payment-method-primary">
                                            <input type="checkbox" name="payment_methods[<?= $methodIndex ?>][is_primary]" value="1" <?= !empty($method['is_primary']) ? 'checked' : '' ?>>
                                            Primary
                                        </label>
                                        <button type="button" class="btn btn-outline btn-sm remove-payment-method" aria-label="Remove this payment method">Remove</button>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="payment-method-row">
                                    <div class="field-group" style="margin:0;">
                                        <label>Method</label>
                                        <select name="payment_methods[0][method_name]" required>
                                            <option value="">Select method</option>
                                            <?php foreach (['M-Pesa', 'Airtel Money', 'Bank Transfer', 'Cash'] as $methodName): ?>
                                                <option value="<?= htmlspecialchars($methodName) ?>"><?= htmlspecialchars($methodName) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="field-group" style="margin:0;">
                                        <label>Account / Number</label>
                                        <input type="text" name="payment_methods[0][account_details]" placeholder="0712XXXXXX or account name" required>
                                    </div>
                                    <label class="payment-method-primary">
                                        <input type="checkbox" name="payment_methods[0][is_primary]" value="1" checked>
                                        Primary
                                    </label>
                                    <button type="button" class="btn btn-outline btn-sm remove-payment-method" aria-label="Remove this payment method">Remove</button>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="button" id="add-payment-method" class="btn btn-outline btn-sm" style="margin-top:12px;">+ Add Payment Method</button>
                    </div>
                    <div class="field-group">
                        <label for="payment_account">Legacy Payment Account</label>
                        <input id="payment_account" name="payment_account" type="text" value="<?= htmlspecialchars($ownerProfile['payment_account'] ?? '') ?>" placeholder="Optional legacy value, kept for compatibility">
                    </div>
                    <div class="field-group">
                        <label for="current_password">Current Password</label>
                        <div class="input-with-toggle">
                            <input id="current_password" name="current_password" type="password" placeholder="Enter current password">
                            <button type="button" class="toggle-visibility" data-toggle-password="current_password" aria-label="Show password">Show</button>
                        </div>
                    </div>
                    <div class="field-group">
                        <label for="new_password">New Password</label>
                        <div class="input-with-toggle">
                            <input id="new_password" name="new_password" type="password" placeholder="Leave blank to keep existing">
                            <button type="button" class="toggle-visibility" data-toggle-password="new_password" aria-label="Show password">Show</button>
                        </div>
                    </div>
                    <div class="form-actions full-width">
                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </div>
                </form>
            </div>

            <div class="panel" id="maintenance">
                <div class="panel-head">
                    <h3>Maintenance Vehicles</h3>
                    <span class="muted small"><?= count($maintenanceVehicles) ?> awaiting service</span>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Vehicle</th><th>Location</th><th>Status</th><th>Maintenance Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($maintenanceVehicles as $mv): ?>
                        <tr>
                            <td>
                                <div style="display:flex; flex-direction:column; gap:8px;">
                                    <span><?= htmlspecialchars($mv['brand'].' '.$mv['model']) ?> <span class="muted small">(<?= htmlspecialchars($mv['plate_number']) ?>)</span></span>
                                    <?php $records = $maintenanceHistoryMap[(int) $mv['id']] ?? []; ?>
                                    <?php if ($records): ?>
                                        <div class="history-stack">
                                            <?php foreach ($records as $historyRow): ?>
                                                <div class="history-item">
                                                    <div class="history-item-head">
                                                        <strong><?= htmlspecialchars($historyRow['service_type']) ?></strong>
                                                        <span><?= date('d M Y', strtotime($historyRow['service_date'])) ?></span>
                                                    </div>
                                                    <?php if (!empty($historyRow['cost'])): ?>
                                                        <small>TZS <?= number_format((float) $historyRow['cost']) ?></small>
                                                    <?php endif; ?>
                                                    <?php if (!empty($historyRow['notes'])): ?>
                                                        <p><?= htmlspecialchars($historyRow['notes']) ?></p>
                                                    <?php endif; ?>

                                                    <div class="history-actions">
                                                        <form action="vehicle_action.php" method="POST" class="inline-form">
                                                            <input type="hidden" name="action" value="update_service_record">
                                                            <input type="hidden" name="record_id" value="<?= (int) $historyRow['id'] ?>">
                                                            <div class="field-group compact-field">
                                                                <label>Service Date</label>
                                                                <input name="service_date" type="date" value="<?= htmlspecialchars($historyRow['service_date']) ?>" required>
                                                            </div>
                                                            <div class="field-group compact-field">
                                                                <label>Service Type</label>
                                                                <input name="service_type" type="text" value="<?= htmlspecialchars($historyRow['service_type']) ?>" required>
                                                            </div>
                                                            <div class="field-group compact-field">
                                                                <label>Cost (TZS)</label>
                                                                <input name="cost" type="number" min="0" step="1000" value="<?= htmlspecialchars((string) ($historyRow['cost'] ?? '')) ?>">
                                                            </div>
                                                            <div class="field-group compact-field full-width">
                                                                <label>Notes</label>
                                                                <textarea name="notes" rows="2"><?= htmlspecialchars($historyRow['notes'] ?? '') ?></textarea>
                                                            </div>
                                                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                                        </form>

                                                        <form action="vehicle_action.php" method="POST" onsubmit="return confirm('Delete this service record?');">
                                                            <input type="hidden" name="action" value="delete_service_record">
                                                            <input type="hidden" name="record_id" value="<?= (int) $historyRow['id'] ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($mv['location']) ?></td>
                            <td><span class="status-pill status-cancelled"><?= htmlspecialchars($mv['status']) ?></span></td>
                            <td>
                                <div class="table-actions" style="flex-direction:column; align-items:flex-start;">
                                    <form action="vehicle_action.php" method="POST" onsubmit="return confirm('Mark this vehicle as available again?');">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="vehicle_id" value="<?= (int) $mv['id'] ?>">
                                        <input type="hidden" name="status" value="Available">
                                        <button type="submit" class="btn btn-outline btn-sm">Mark Available</button>
                                    </form>

                                    <form action="vehicle_action.php" method="POST" class="history-form">
                                        <input type="hidden" name="action" value="add_service_record">
                                        <input type="hidden" name="vehicle_id" value="<?= (int) $mv['id'] ?>">
                                        <div class="field-group" style="margin-bottom:8px;">
                                            <label for="service_date_<?= (int) $mv['id'] ?>">Service Date</label>
                                            <input id="service_date_<?= (int) $mv['id'] ?>" name="service_date" type="date" value="<?= date('Y-m-d') ?>" required>
                                        </div>
                                        <div class="field-group" style="margin-bottom:8px;">
                                            <label for="service_type_<?= (int) $mv['id'] ?>">Service Type</label>
                                            <select id="service_type_<?= (int) $mv['id'] ?>" name="service_type" required>
                                                <option value="Inspection">Inspection</option>
                                                <option value="Repair">Repair</option>
                                                <option value="Oil Change">Oil Change</option>
                                                <option value="Tire Service">Tire Service</option>
                                                <option value="General Service">General Service</option>
                                            </select>
                                        </div>
                                        <div class="field-group" style="margin-bottom:8px;">
                                            <label for="cost_<?= (int) $mv['id'] ?>">Cost (TZS)</label>
                                            <input id="cost_<?= (int) $mv['id'] ?>" name="cost" type="number" min="0" step="1000" placeholder="0">
                                        </div>
                                        <div class="field-group" style="margin-bottom:8px;">
                                            <label for="history_notes_<?= (int) $mv['id'] ?>">Notes</label>
                                            <textarea id="history_notes_<?= (int) $mv['id'] ?>" name="notes" rows="2" placeholder="Describe the service completed..."></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">Add Service Record</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$maintenanceVehicles): ?>
                            <tr><td colspan="4" class="muted">No vehicles are currently under maintenance.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel" id="my-vehicles">
                <div class="panel-head">
                    <h3>My Vehicles</h3>
                    <span class="muted small"><?= $myVehiclesCount ?> listed</span>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Vehicle</th><th>Type</th><th>Price/day</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myVehicles as $v): ?>
                        <tr>
                            <td><?= htmlspecialchars($v['brand'].' '.$v['model']) ?> <span class="muted small">(<?= htmlspecialchars($v['plate_number']) ?>)</span></td>
                            <td><?= htmlspecialchars($v['vehicle_type']) ?></td>
                            <td>TZS <?= number_format($v['price_per_day']) ?></td>
                            <td><span class="status-pill status-<?= $v['status'] === 'Available' ? 'confirmed' : ($v['status'] === 'Booked' ? 'pending' : 'cancelled') ?>"><?= $v['status'] ?></span></td>
                            <td>
                                <div class="table-actions">
                                    <?php if ($v['status'] === 'Booked'): ?>
                                        <form action="vehicle_action.php" method="POST" onsubmit="return confirm('Mark this vehicle as returned and available?');">
                                            <input type="hidden" name="action" value="mark_returned">
                                            <input type="hidden" name="vehicle_id" value="<?= (int) $v['id'] ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Mark Returned</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="#vehicle-form" class="link-accent small" onclick="fillVehicleForm(<?= htmlspecialchars(json_encode($v)) ?>)">Edit</a>
                                    <form action="vehicle_action.php" method="POST" onsubmit="return confirm('Delete this vehicle?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="vehicle_id" value="<?= (int) $v['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$myVehicles): ?>
                            <tr><td colspan="5" class="muted">You haven't listed any vehicles yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
</div>

<script src="main.js"></script>
<script src="dashboard.js?v=20260917-5"></script>
