<?php
require_once 'session.php';
require_once 'db.php';
$activeNav = 'browse';

$siteImages = [];
$siteImagesStmt = $pdo->query("SELECT page_name, image_path FROM site_images");
foreach ($siteImagesStmt->fetchAll() as $imageRow) {
    $siteImages[$imageRow['page_name']] = $imageRow['image_path'];
}

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT v.*, u.full_name AS owner_name FROM vehicles v JOIN users u ON u.id = v.owner_id WHERE v.id = :id");
$stmt->execute(['id' => $id]);
$car = $stmt->fetch();

if (!$car) {
    header('Location: browse-cars.php');
    exit;
}

$imgStmt = $pdo->prepare("SELECT image_path FROM vehicle_images WHERE vehicle_id = :id");
$imgStmt->execute(['id' => $id]);
$gallery = array_column($imgStmt->fetchAll(), 'image_path');
if (!$gallery) {
    $gallery = [$car['cover_image']];
}

$carDetailsImage = $siteImages['car_details'] ?? ($gallery[0] ?? 'car-placeholder.jpg');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($car['brand'].' '.$car['model']) ?> — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260917-9">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<body>
<?php include 'header.php'; ?>

<section class="section" style="padding-top:30px;">
    <div class="container">
        <a href="browse-cars.php" class="muted small" style="display:inline-block;margin-bottom:18px;">&larr; Back to Browse Vehicles</a>

        <div class="details-grid">
            <div>
                <div class="gallery-main">
                    <img id="galleryMain" src="<?= htmlspecialchars(crms_image_url($carDetailsImage)) ?>" alt="<?= htmlspecialchars($car['brand'].' '.$car['model']) ?>"
                         onerror="this.src='https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?q=80&w=1200&auto=format&fit=crop'">
                </div>
                <div class="gallery-thumbs">
                    <?php foreach ($gallery as $i => $img): ?>
                    <button type="button" data-full="<?= htmlspecialchars($img) ?>" class="<?= $i === 0 ? 'active' : '' ?>">
                        <img src="<?= htmlspecialchars(crms_image_url($img)) ?>" alt="thumbnail <?= $i+1 ?>"
                             onerror="this.src='https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?q=80&w=200&auto=format&fit=crop'">
                    </button>
                    <?php endforeach; ?>
                </div>

                <div class="detail-title-row">
                    <h1><?= htmlspecialchars($car['brand'].' '.$car['model']) ?></h1>
                    <span class="badge badge-<?= strtolower($car['status']) ?>" style="position:static;"><?= $car['status'] ?></span>
                </div>
                <div class="detail-subline">
                    <span><?= htmlspecialchars($car['vehicle_type']) ?></span>
                    <span>&bull; <?= htmlspecialchars($car['year']) ?></span>
                    <span>&bull; <?= htmlspecialchars($car['location']) ?></span>
                </div>

                <div class="spec-grid">
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                        <div><span>Model</span><strong><?= htmlspecialchars($car['brand'].' '.$car['model']) ?></strong></div>
                    </div>
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><rect x="3" y="4" width="18" height="17" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 9h18" stroke="currentColor" stroke-width="1.6"/></svg></span>
                        <div><span>Year</span><strong><?= htmlspecialchars($car['year']) ?></strong></div>
                    </div>
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 17h1M19 17h1M6 17V9l1-3h10l1 3v8" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                        <div><span>Plate Number</span><strong><?= htmlspecialchars($car['plate_number']) ?></strong></div>
                    </div>
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M4 21V10l8-6 8 6v11" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg></span>
                        <div><span>Fuel Type</span><strong><?= htmlspecialchars($car['fuel_type']) ?></strong></div>
                    </div>
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.6"/><path d="M12 8v4l3 2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                        <div><span>Mileage</span><strong><?= number_format($car['mileage']) ?> km</strong></div>
                    </div>
                    <div class="spec-item">
                        <span class="spec-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M5 13l1.5-4.5A2 2 0 0 1 8.4 7h7.2a2 2 0 0 1 1.9 1.5L19 13" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/></svg></span>
                        <div><span>Condition</span><strong><?= htmlspecialchars($car['vehicle_condition']) ?></strong></div>
                    </div>
                </div>

                <div class="desc-block">
                    <h3>Description</h3>
                    <p><?= nl2br(htmlspecialchars($car['description'])) ?></p>
                </div>
            </div>

            <!-- BOOKING SIDE PANEL -->
            <div class="booking-side">
                <div class="price-line">
                    <strong>TZS <?= number_format($car['price_per_day']) ?></strong>
                    <span class="muted">/ day</span>
                </div>
                <?php if ($car['status'] === 'Available'): ?>
                    <a href="booking.php?id=<?= $car['id'] ?>" class="btn btn-primary btn-block btn-lg">Proceed to Booking</a>
                <?php else: ?>
                    <button class="btn btn-block btn-lg" disabled>Currently <?= htmlspecialchars($car['status']) ?></button>
                <?php endif; ?>
                <div class="owner-mini">
                    <span class="avatar"><?= strtoupper(substr($car['owner_name'],0,1)) ?></span>
                    <div>
                        <div style="font-weight:600;font-size:0.9rem;"><?= htmlspecialchars($car['owner_name']) ?></div>
                        <div class="muted small">Vehicle Owner</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>
<script src="car-details.js"></script>
