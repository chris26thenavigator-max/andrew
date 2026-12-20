<?php
require_once 'session.php';
require_once 'db.php';
$activeNav = 'browse';

$bookingId = (int) ($_GET['booking_id'] ?? 0);

if (!$bookingId) {
    flash_set('error', 'Receipt not found.');
    header('Location: browse-cars.php');
    exit;
}

$stmt = $pdo->prepare("SELECT b.*, v.brand, v.model, v.vehicle_type, v.year, v.cover_image, v.location, p.method, p.status AS payment_status
    FROM bookings b
    JOIN vehicles v ON v.id = b.vehicle_id
    LEFT JOIN payments p ON p.booking_id = b.id
    WHERE b.id = :id
    ORDER BY p.id DESC
    LIMIT 1");
$stmt->execute(['id' => $bookingId]);
$receipt = $stmt->fetch();

if (!$receipt) {
    flash_set('error', 'Receipt not found.');
    header('Location: browse-cars.php');
    exit;
}

$bookingDate = date('d M Y, h:i A', strtotime($receipt['created_at']));
$pickupDate = date('d M Y', strtotime($receipt['pickup_date']));
$returnDate = date('d M Y', strtotime($receipt['return_date']));
$paymentStatus = ucfirst($receipt['payment_status'] ?? 'Pending');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Booking Receipt — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260919-4">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<!-- <?php include 'header.php'; ?> -->

<section class="section receipt-shell">
    <div class="container" style="max-width: 980px;">
        <div class="receipt-card">
            <div class="receipt-top">
                <div>
                    <p class="muted small" style="margin:0 0 6px; letter-spacing:.08em; text-transform:uppercase;">CRMS Booking Receipt</p>
                    <h1 class="receipt-title">Receipt #<?= htmlspecialchars($receipt['id']) ?></h1>
                    <p class="receipt-meta">Generated on <?= htmlspecialchars($bookingDate) ?></p>
                </div>
                <span class="status-pill <?= ($receipt['status'] === 'Confirmed' ? 'status-confirmed' : ($receipt['status'] === 'Pending' ? 'status-pending' : 'status-cancelled')) ?>">
                    <?= htmlspecialchars($receipt['status']) ?>
                </span>
            </div>

            <div class="summary-card" style="margin-bottom:20px;">
                <div class="summary-car">
                    <img src="<?= htmlspecialchars(crms_image_url($receipt['cover_image'])) ?>" alt="<?= htmlspecialchars($receipt['brand'].' '.$receipt['model']) ?>"
                         onerror="this.onerror=null;this.src='car-placeholder.svg'">
                    <div>
                        <h4 style="margin:0 0 4px;">
                            <?= htmlspecialchars($receipt['brand'].' '.$receipt['model']) ?>
                        </h4>
                        <span class="muted small">
                            <?= htmlspecialchars($receipt['vehicle_type']) ?> &bull; <?= htmlspecialchars($receipt['year']) ?> &bull; <?= htmlspecialchars($receipt['location']) ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="receipt-grid">
                <div class="receipt-row two-up">
                    <div class="receipt-item">
                        <span class="receipt-label">Customer Name</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['full_name']) ?></span>
                    </div>
                    <div class="receipt-item">
                        <span class="receipt-label">Phone Number</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['phone_number']) ?></span>
                    </div>
                </div>

                <div class="receipt-row two-up">
                    <div class="receipt-item">
                        <span class="receipt-label">Residential Address</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['residential_address']) ?></span>
                    </div>
                    <div class="receipt-item">
                        <span class="receipt-label">NIDA Number</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['nida_number']) ?></span>
                    </div>
                </div>

                <div class="receipt-row two-up">
                    <div class="receipt-item">
                        <span class="receipt-label">Pickup Date</span>
                        <span class="receipt-value"><?= htmlspecialchars($pickupDate) ?></span>
                    </div>
                    <div class="receipt-item">
                        <span class="receipt-label">Return Date</span>
                        <span class="receipt-value"><?= htmlspecialchars($returnDate) ?></span>
                    </div>
                </div>

                <div class="receipt-row two-up">
                    <div class="receipt-item">
                        <span class="receipt-label">Rental Days</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['rental_days']) ?> days</span>
                    </div>
                    <div class="receipt-item">
                        <span class="receipt-label">Payment Method</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['method'] ?? 'M-Pesa') ?></span>
                    </div>
                </div>

                <div class="receipt-row two-up">
                    <div class="receipt-item">
                        <span class="receipt-label">Payment Status</span>
                        <span class="receipt-value"><?= htmlspecialchars($paymentStatus) ?></span>
                    </div>
                    <div class="receipt-item">
                        <span class="receipt-label">Booking Status</span>
                        <span class="receipt-value"><?= htmlspecialchars($receipt['status']) ?></span>
                    </div>
                </div>
            </div>

            <div class="receipt-summary">
                <div>
                    <p class="muted small" style="margin:0 0 6px;">Total Amount</p>
                    <h3 style="margin:0; font-size:1.5rem;">TZS <?= number_format((float) $receipt['total_cost']) ?></h3>
                </div>
                <div class="receipt-actions">
                    <a href="receipt_print.php?booking_id=<?= (int) $receipt['id'] ?>" class="btn btn-outline">Print Receipt</a>
                        <a href="browse-cars.php" class="btn btn-primary">Browse More Cars</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- <?php include 'footer.php'; ?> -->
</body>
</html>
