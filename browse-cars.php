<?php
require_once 'session.php';
require_once 'db.php';
$activeNav = 'browse';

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

// --- Server-side filtering (also works with JS disabled) ---
$location = trim($_GET['location'] ?? '');
$types    = $_GET['type'] ?? [];
$types    = is_array($types) ? array_values(array_filter($types, 'is_string')) : [$types];
$types    = array_values(array_intersect($types, ['Sedan', 'SUV', 'Hatchback', 'Van', 'Pickup']));
$minPrice = $_GET['min_price'] ?? '';
$maxPrice = $_GET['max_price'] ?? '';
$onlyAvailable = isset($_GET['only_available']);

$sql = "SELECT * FROM vehicles WHERE 1=1";
$params = [];

if ($location !== '') {
    $sql .= " AND (LOWER(location) LIKE LOWER(:location) OR LOWER(brand) LIKE LOWER(:vehicle_brand) OR LOWER(model) LIKE LOWER(:vehicle_model))";
    $params['location'] = "%$location%";
    $params['vehicle_brand'] = "%$location%";
    $params['vehicle_model'] = "%$location%";
}
if ($types) {
    $typePlaceholders = [];
    foreach ($types as $index => $selectedType) {
        $placeholder = ':vehicle_type_' . $index;
        $typePlaceholders[] = $placeholder;
        $params['vehicle_type_' . $index] = $selectedType;
    }
    $sql .= " AND vehicle_type IN (" . implode(', ', $typePlaceholders) . ")";
}
if ($minPrice !== '') {
    $sql .= " AND price_per_day >= :min_price";
    $params['min_price'] = $minPrice;
}
if ($maxPrice !== '') {
    $sql .= " AND price_per_day <= :max_price";
    $params['max_price'] = $maxPrice;
}
if ($onlyAvailable) {
    $sql .= " AND status = 'Available'";
}
$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Browse Vehicles — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260917-10">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<body>
<?php include 'header.php'; ?>

<section class="section" style="padding-top:34px;">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>Browse Vehicles</h2>
                <p>Find the perfect vehicle for your journey.</p>
            </div>
            <span class="guest-chip">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <?= is_logged_in() ? htmlspecialchars(current_user()['full_name']) : 'Guest' ?>
            </span>
        </div>

        <div class="layout-with-sidebar">
            <!-- FILTER PANEL -->
            <form class="filters-panel" method="GET" id="filtersForm">
                <h4>Location</h4>
                <select name="location_select" onchange="document.getElementById('locationField').value=this.value">
                    <option value="">All Locations</option>
                    <option value="Dodoma" <?= $location === 'Dodoma' ? 'selected' : '' ?>>Dodoma</option>
                    <option value="Dar es Salaam" <?= $location === 'Dar es Salaam' ? 'selected' : '' ?>>Dar es Salaam</option>
                    <option value="Arusha" <?= $location === 'Arusha' ? 'selected' : '' ?>>Arusha</option>
                </select>
                <input type="hidden" name="location" id="locationField" value="<?= htmlspecialchars($location) ?>">

                <h4>Vehicle Type</h4>
                <?php foreach (['Sedan','SUV','Hatchback','Van','Pickup'] as $t): ?>
                <label class="checkbox-row">
                    <input type="checkbox" class="filter-type" name="type[]" value="<?= $t ?>" <?= in_array($t, $types, true) ? 'checked' : '' ?>>
                    <?= $t ?>
                </label>
                <?php endforeach; ?>

                <h4>Price Range (per day)</h4>
                <div class="range-row">
                    <input type="number" id="minPrice" name="min_price" placeholder="Min" value="<?= htmlspecialchars($minPrice) ?>">
                    <input type="number" id="maxPrice" name="max_price" placeholder="Max" value="<?= htmlspecialchars($maxPrice) ?>">
                </div>

                <h4>Availability</h4>
                <label class="checkbox-row">
                    <input type="checkbox" id="onlyAvailable" name="only_available" <?= $onlyAvailable ? 'checked' : '' ?>>
                    Only Available
                </label>

                <button type="submit" class="btn btn-primary btn-block" style="margin-top:14px;">Apply Filters</button>
                <button type="button" id="resetFilters" class="btn btn-outline btn-block" style="margin-top:8px;">Reset</button>
            </form>

            <!-- RESULTS -->
            <div>
                <div class="results-toolbar">
                    <div class="search-input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2"/><path d="M21 21l-4.3-4.3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                        <input type="text" id="liveSearch" placeholder="Search by model, brand or plate number...">
                    </div>
                    <span id="resultCount" class="muted small">Showing <?= count($vehicles) ?> vehicles</span>
                </div>

                <div class="cars-grid" id="carsGrid">
                    <?php foreach ($vehicles as $car): ?>
                    <div class="car-card"
                         data-name="<?= htmlspecialchars($car['brand'].' '.$car['model'].' '.$car['plate_number']) ?>"
                         data-type="<?= htmlspecialchars($car['vehicle_type']) ?>"
                         data-price="<?= $car['price_per_day'] ?>"
                         data-status="<?= $car['status'] ?>">
                        <a href="car-details.php?id=<?= $car['id'] ?>" style="display:contents;">
                            <div class="car-thumb">
                                <img src="<?= htmlspecialchars(crms_image_url($car['cover_image'])) ?>" alt="<?= htmlspecialchars($car['brand'].' '.$car['model']) ?>"
                                     onerror="this.src='https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?q=80&w=800&auto=format&fit=crop'">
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
                                <span class="badge badge-<?= strtolower($car['status']) ?>"><?= $car['status'] ?></span>
                                <div class="car-price">
                                    <span><strong>TZS <?= number_format($car['price_per_day']) ?></strong> <small>/day</small></span>
                                    <span class="link-accent">View Details &rarr;</span>
                                </div>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="empty-state" id="noResults" style="display:<?= count($vehicles) ? 'none' : 'block' ?>;">
                    No vehicles match your search. Try adjusting your filters.
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>
<script src="browse.js?v=20260917-2"></script>
