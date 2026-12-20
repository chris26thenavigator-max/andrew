<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_login();

$user = current_user();
$role = strtolower($user['role'] ?? '');

if (!in_array($role, ['admin', 'owner'], true)) {
    header('Location: dashboard.php');
    exit;
}

$settingsStmt = $pdo->query("SELECT setting_key, setting_value FROM site_settings");
$settings = [];
foreach ($settingsStmt->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

if ($role === 'admin') {
    $totalBookings = (int) $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    $totalRevenue = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Received'")->fetchColumn();
    $pendingVehicles = (int) $pdo->query("SELECT COUNT(*) FROM vehicles WHERE approval_status = 'Pending'")->fetchColumn();

    $mostBooked = $pdo->query(
        "SELECT v.brand, v.model, COUNT(b.id) AS bookings_count, MAX(v.created_at) AS latest_vehicle
         FROM vehicles v
         LEFT JOIN bookings b ON b.vehicle_id = v.id
         GROUP BY v.id, v.brand, v.model
         ORDER BY bookings_count DESC, latest_vehicle DESC
         LIMIT 5"
    )->fetchAll();

    $busiestLocations = $pdo->query(
        "SELECT v.location, COUNT(*) AS total_bookings
         FROM bookings b
         JOIN vehicles v ON v.id = b.vehicle_id
         GROUP BY v.location
         ORDER BY total_bookings DESC
         LIMIT 5"
    )->fetchAll();

    $reportTitle = 'Platform Activity Report';
    $reportSubtitle = 'Summary of bookings, earnings, approved vehicles, and busiest regions across the CRMS platform.';
} else {
    $ownerId = (int) ($user['id'] ?? 0);

    $totalBookings = $pdo->prepare("SELECT COUNT(*) FROM bookings b JOIN vehicles v ON v.id = b.vehicle_id WHERE v.owner_id = :owner_id");
    $totalBookings->execute(['owner_id' => $ownerId]);
    $totalBookings = (int) $totalBookings->fetchColumn();

    $totalRevenue = $pdo->prepare("SELECT COALESCE(SUM(p.amount), 0)
        FROM payments p
        JOIN bookings b ON b.id = p.booking_id
        JOIN vehicles v ON v.id = b.vehicle_id
        WHERE v.owner_id = :owner_id AND p.status = 'Received'");
    $totalRevenue->execute(['owner_id' => $ownerId]);
    $totalRevenue = (float) $totalRevenue->fetchColumn();

    $pendingVehicles = $pdo->prepare("SELECT COUNT(*) FROM vehicles WHERE owner_id = :owner_id AND approval_status = 'Pending'");
    $pendingVehicles->execute(['owner_id' => $ownerId]);
    $pendingVehicles = (int) $pendingVehicles->fetchColumn();

    $mostBooked = $pdo->prepare(
        "SELECT v.brand, v.model, COUNT(b.id) AS bookings_count, MAX(v.created_at) AS latest_vehicle
         FROM vehicles v
         LEFT JOIN bookings b ON b.vehicle_id = v.id
         WHERE v.owner_id = :owner_id
         GROUP BY v.id, v.brand, v.model
         ORDER BY bookings_count DESC, latest_vehicle DESC
         LIMIT 5"
    );
    $mostBooked->execute(['owner_id' => $ownerId]);
    $mostBooked = $mostBooked->fetchAll();

    $busiestLocations = $pdo->prepare(
        "SELECT v.location, COUNT(*) AS total_bookings
         FROM bookings b
         JOIN vehicles v ON v.id = b.vehicle_id
         WHERE v.owner_id = :owner_id
         GROUP BY v.location
         ORDER BY total_bookings DESC
         LIMIT 5"
    );
    $busiestLocations->execute(['owner_id' => $ownerId]);
    $busiestLocations = $busiestLocations->fetchAll();

    $reportTitle = 'Owner Report';
    $reportSubtitle = 'Performance summary for your vehicles, bookings, and earnings.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($reportTitle) ?> — CRMS</title>
    <link rel="stylesheet" href="style.css?v=20260917-9">
</head>
<body>
<?php include 'header.php'; ?>

<section class="section" style="padding-top:30px; padding-bottom:50px;">
    <div class="container">
        <div class="section-head" style="margin-bottom:20px;">
            <div>
                <h2><?= htmlspecialchars($reportTitle) ?></h2>
                <p><?= htmlspecialchars($reportSubtitle) ?></p>
            </div>
            <a href="dashboard.php" class="btn btn-outline">Back to Dashboard</a>
        </div>

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($totalBookings) ?></div>
                <div class="stat-label">Total Bookings</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">TZS <?= number_format((float) $totalRevenue) ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= number_format($pendingVehicles) ?></div>
                <div class="stat-label">Pending Approvals</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= htmlspecialchars($settings['commission_rate'] ?? '12') ?>%</div>
                <div class="stat-label">Commission Rate</div>
            </div>
        </div>

        <div class="report-grid" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:20px; margin-top:26px;">
            <div class="panel">
                <div class="panel-head">
                    <h3>Most Booked Vehicles</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Vehicle</th><th>Bookings</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mostBooked as $vehicle): ?>
                            <tr>
                                <td><?= htmlspecialchars($vehicle['brand'] . ' ' . $vehicle['model']) ?></td>
                                <td><?= number_format((int) $vehicle['bookings_count']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$mostBooked): ?>
                            <tr><td colspan="2" class="muted">No bookings yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Busiest Locations</h3>
                </div>
                <table class="data-table">
                    <thead>
                        <tr><th>Location</th><th>Bookings</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($busiestLocations as $location): ?>
                            <tr>
                                <td><?= htmlspecialchars($location['location']) ?></td>
                                <td><?= number_format((int) $location['total_bookings']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$busiestLocations): ?>
                            <tr><td colspan="2" class="muted">No location data available.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php include 'footer.php'; ?>
</body>
</html>
