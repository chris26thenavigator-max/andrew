<?php
require_once 'session.php';
require_once 'db.php';

$activeNav = 'home';

$siteImageStmt = $pdo->prepare("SELECT image_path FROM site_images WHERE page_name = 'home' LIMIT 1");
$siteImageStmt->execute();
$homeImage = $siteImageStmt->fetchColumn() ?: 'rav4.jpg';

// Fetch a few featured / most recent available vehicles for the homepage
$stmt = $pdo->query("SELECT * FROM vehicles WHERE status = 'Available' ORDER BY created_at DESC LIMIT 3");
$featured = $stmt->fetchAll();

// Handle the hero search bar -> redirect into browse-cars.php with query params
$locationQ = $_GET['location'] ?? '';
$pickupQ   = $_GET['pickup'] ?? '';
$dropoffQ  = $_GET['dropoff'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRMS — Rent Your Dream Ride Today</title>
<link rel="stylesheet" href="style.css?v=20260917-10">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body data-flash-success="<?= htmlspecialchars(flash_get('success') ?? '') ?>">
<?php include 'header.php'; ?>

<section class="hero">
    <div class="container hero-inner">
        <div class="hero-copy">
            <h1>Rent Your Dream Ride <span class="accent">Today</span></h1>
            <p class="lead">Connect with trusted car owners and find the perfect vehicle for your journey — anywhere in Tanzania, anytime you need it.</p>

            <div class="hero-features">
                <span class="hero-feature">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    Wide Selection of Vehicles
                </span>
                <span class="hero-feature">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                    Multiple Car Owners
                </span>
                <span class="hero-feature">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                    Safe &amp; Easy Booking
                </span>
            </div>

            <form class="search-card" action="browse-cars.php" method="GET">
                <div class="field">
                    <label>LOCATION</label>
                    <input type="text" name="location" placeholder="e.g. Dodoma" value="<?= htmlspecialchars($locationQ) ?>">
                </div>
                <div class="field">
                    <label>PICK-UP DATE</label>
                    <input type="date" name="pickup" value="<?= htmlspecialchars($pickupQ) ?>">
                </div>
                <div class="field">
                    <label>DROP-OFF DATE</label>
                    <input type="date" name="dropoff" value="<?= htmlspecialchars($dropoffQ) ?>">
                </div>
                <button type="submit" class="btn btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M21 21l-4.3-4.3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    Search
                </button>
            </form>
        </div>

        <div class="hero-visual">
            <img src="<?= htmlspecialchars(crms_image_url($homeImage)) ?>" alt="Car rental background image"
                 onerror="this.onerror=null;this.src='car-placeholder.svg'">
        </div>
    </div>
</section>

<section class="section" id="how-it-works">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>How It Works</h2>
                <p>Three simple steps to get behind the wheel.</p>
            </div>
        </div>
        <div class="steps-grid">
            <div class="step-card">
                <div class="step-num">1</div>
                <h3>Search &amp; Compare</h3>
                <p>Browse vehicles from trusted owners near you, filtered by type, price and availability.</p>
            </div>
            <div class="step-card">
                <div class="step-num">2</div>
                <h3>Book Instantly</h3>
                <p>Pick your dates, fill in your details and confirm your booking in minutes — no paperwork.</p>
            </div>
            <div class="step-card">
                <div class="step-num">3</div>
                <h3>Drive Away</h3>
                <p>Meet the owner, collect the keys, and hit the road with confidence.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" style="padding-top:0;">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>Featured Vehicles</h2>
                <p>A few of the rides currently available to book.</p>
            </div>
            <a href="browse-cars.php" class="btn btn-outline btn-sm">Browse All Vehicles</a>
        </div>
        <div class="cars-grid">
            <?php foreach ($featured as $car): ?>
            <a href="car-details.php?id=<?= $car['id'] ?>" class="car-card">
                <div class="car-thumb">
                    <img src="<?= htmlspecialchars(crms_image_url($car['cover_image'])) ?>" alt="<?= htmlspecialchars($car['brand'].' '.$car['model']) ?>"
                         onerror="this.onerror=null;this.src='car-placeholder.svg'">
                </div>
                <div class="car-body">
                    <h3><?= htmlspecialchars($car['brand'].' '.$car['model']) ?></h3>
                    <div class="car-meta">
                        <span><?= htmlspecialchars($car['vehicle_type']) ?></span>
                        <span>&bull;</span>
                        <span><?= htmlspecialchars($car['year']) ?></span>
                        <span>&bull;</span>
                        <span><?= htmlspecialchars($car['location']) ?></span>
                    </div>
                    <span class="badge badge-available">Available</span>
                    <div class="car-price">
                        <span><strong>TZS <?= number_format($car['price_per_day']) ?></strong> <small>/day</small></span>
                        <span class="link-accent">View Details &rarr;</span>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
            <?php if (!$featured): ?>
                <p class="muted">No vehicles available right now — please check back soon.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>
