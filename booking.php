<?php
require_once 'session.php';
require_once 'db.php';
$activeNav = 'browse';

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT v.*, u.payment_account AS owner_payment_account, u.full_name AS owner_name, u.phone AS owner_phone
    FROM vehicles v
    LEFT JOIN users u ON u.id = v.owner_id
    WHERE v.id = :id AND v.status = 'Available'");
$stmt->execute(['id' => $id]);
$car = $stmt->fetch();

$ownerMethods = [];
if ($car && !empty($car['owner_id'])) {
    $ownerMethodsStmt = $pdo->prepare("SELECT method_name, account_details, is_primary FROM user_payment_methods WHERE user_id = :owner_id ORDER BY is_primary DESC, method_name ASC");
    $ownerMethodsStmt->execute(['owner_id' => (int) $car['owner_id']]);
    $ownerMethods = $ownerMethodsStmt->fetchAll();
}

if (!$car) {
    flash_set('error', 'That vehicle is not available for booking.');
    header('Location: browse-cars.php');
    exit;
}

$error = flash_get('error');
$today = date('Y-m-d');
$defaultReturn = date('Y-m-d', strtotime('+3 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Book <?= htmlspecialchars($car['brand'].' '.$car['model']) ?> — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260917-11">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<body>
<?php include 'header.php'; ?>

<section class="section checkout-shell" style="padding-top:30px;">
    <div class="container" style="max-width:1100px;">

        <div class="booking-top-actions">
            <button type="button" class="btn btn-outline btn-sm" id="bookingBackButton">
                &larr; Back
            </button>
        </div>

        <div class="progress-steps">
            <div class="p-step active"><span class="num">1</span> Vehicle &amp; Dates</div>
            <div class="p-line"></div>
            <div class="p-step"><span class="num">2</span> Personal Details</div>
            <div class="p-line"></div>
            <div class="p-step"><span class="num">3</span> Confirm</div>
        </div>

        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form action="book_action.php" method="POST" id="bookingForm" data-price="<?= $car['price_per_day'] ?>">
            <input type="hidden" name="vehicle_id" value="<?= $car['id'] ?>">
            <input type="hidden" name="rental_days" id="rentalDaysHidden" value="3">
            <input type="hidden" name="total_cost" id="totalCostHidden" value="<?= $car['price_per_day'] * 3 ?>">

            <!-- STEP 1: Vehicle & Dates -->
            <div class="checkout-step">
                <div class="checkout-grid">
                    <div>
                        <div class="summary-card">
                            <h3 style="margin-top:0;">Booking Summary</h3>
                            <div class="summary-car">
                                <img src="<?= htmlspecialchars(crms_image_url($car['cover_image'])) ?>" alt="<?= htmlspecialchars($car['brand'].' '.$car['model']) ?>"
                                     onerror="this.onerror=null;this.src='car-placeholder.svg'">
                                
                                <div>
                                    <h4><?= htmlspecialchars($car['brand'].' '.$car['model']) ?></h4>
                                    <span class="muted small"><?= htmlspecialchars($car['vehicle_type']) ?> &bull; <?= htmlspecialchars($car['year']) ?> &bull; TZS <?= number_format($car['price_per_day']) ?>/day</span>
                                </div>
                            </div>
                            <div class="date-grid">
                                <div class="field-group" style="margin-bottom:0;">
                                    <label>Pick-up Date</label>
                                    <div class="input-icon">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg>
                                        <input type="date" id="pickupDate" name="pickup_date" value="<?= $today ?>" min="<?= $today ?>" required>
                                    </div>
                                </div>
                                <div class="field-group" style="margin-bottom:0;">
                                    <label>Return Date</label>
                                    <div class="input-icon">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18M8 3v4M16 3v4" stroke="currentColor" stroke-width="1.6"/></svg>
                                        <input type="date" id="returnDate" name="return_date" value="<?= $defaultReturn ?>" min="<?= $today ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="cost-row">
                                <span class="muted">Rental Days: <span id="rentalDaysOut">3 days</span></span>
                                <strong>Total Cost: <span id="totalCostOut">TZS <?= number_format($car['price_per_day'] * 3) ?></span></strong>
                            </div>
                        </div>
                    </div>
                    <div class="summary-card">
                        <h4 style="margin-top:0;">Why book with CRMS?</h4>
                        <p class="muted small">Verified owners, transparent pricing and no hidden fees. Your total cost updates instantly as you change your dates.</p>
                    </div>
                </div>
                <button type="button" class="btn btn-primary btn-lg" data-next-step style="margin-top:6px;">Continue to Personal Details</button>
            </div>

            <!-- STEP 2: Personal Details -->
            <div class="checkout-step" style="display:none;">
                <div class="summary-card">
                    <h3 style="margin-top:0;">Your Details</h3>
                    <div class="form-grid-2">
                        <div class="field-group">
                            <label>Full Name</label>
                            <input type="text" name="full_name" placeholder="Enter your full name" required style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
                        </div>
                        <div class="field-group">
                            <label>Phone Number</label>
                            <input type="tel" name="phone_number" placeholder="0710XXXXXX" required style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
                        </div>
                        <div class="field-group" style="grid-column:1/-1;">
                            <label>Residential Address</label>
                            <input type="text" name="residential_address" placeholder="Enter your address" required style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
                        </div>
                        <div class="field-group" style="grid-column:1/-1;">
                            <label>NIDA Number</label>
                            <input type="text" name="nida_number" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" placeholder="Enter your NIDA number" required style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:12px;">
                    <button type="button" class="btn btn-outline btn-lg" data-prev-step>Back</button>
                    <button type="button" class="btn btn-primary btn-lg" data-next-step>Continue to Confirm</button>
                </div>
            </div>

            <!-- STEP 3: Confirm -->
            <div class="checkout-step" style="display:none;">
                <div class="summary-card">
                    <h3 style="margin-top:0;">Payment &amp; Confirmation</h3>
                    <div class="field-group" style="margin-bottom:0;">
                        <label for="payment_method">Select Payment Method</label>
                        <select id="payment_method" name="payment_method" required style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
                            <option value="">Choose a payment method</option>
                            <?php foreach ($ownerMethods as $ownerMethod): ?>
                                <?php $methodName = trim((string) ($ownerMethod['method_name'] ?? '')); ?>
                                <?php if ($methodName !== ''): ?>
                                    <option value="<?= htmlspecialchars($methodName) ?>" data-account="<?= htmlspecialchars((string) ($ownerMethod['account_details'] ?? '')) ?>">
                                        <?= htmlspecialchars($methodName) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field-group" style="margin-top:18px; margin-bottom:0;">
                        <label>Owner Receiving Account</label>
                        <div class="input-icon">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg>
                            <input id="owner_payment_account_display" type="text" value="<?= htmlspecialchars(!empty($ownerMethods) ? trim((string) (($ownerMethods[0]['account_details'] ?? ''))) : (trim((string) ($car['owner_payment_account'] ?? '')) ?: 'Owner has not added a payment account yet.')) ?>" readonly style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px 12px 40px;color:var(--text-main);">
                        </div>
                        <?php if (!empty($car['owner_name'])): ?>
                            <small class="muted small">Receiving account for <?= htmlspecialchars($car['owner_name']) ?></small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="receipt-box">
                    <h3>Confirm Your Booking</h3>
                    <p class="muted">Please review the selected vehicle, dates and payment method before confirming. A receipt will be generated immediately after payment confirmation.</p>
                    <button type="button" class="btn btn-primary btn-lg btn-block" id="demoPaymentTrigger">Confirm Payment &amp; Generate Receipt</button>
                </div>
                <div style="margin-top:12px;">
                    <button type="button" class="btn btn-outline" data-prev-step>Back</button>
                </div>
            </div>
        </form>
    </div>
</section>

<div id="demoPaymentModal" class="payment-modal" aria-hidden="true">
    <div class="payment-modal-backdrop" data-close-demo-payment></div>
    <div class="payment-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="demoPaymentTitle">
        <div class="payment-modal-header">
            <div>
                <p class="payment-modal-label">Payment confirmation</p>
                <h3 id="demoPaymentTitle">Confirm Payment</h3>
            </div>
            <button type="button" class="payment-modal-close" data-close-demo-payment aria-label="Close">&times;</button>
        </div>

        <div class="payment-modal-body">
            <p class="muted">Enter your payment PIN to confirm this booking payment.</p>
            <label for="demoPaymentPin" class="payment-modal-field-label">Enter PIN</label>
            <input type="password" id="demoPaymentPin" name="payment_pin" inputmode="numeric" maxlength="4" placeholder="••••" autocomplete="one-time-code" style="width:100%;background:var(--bg-input);border:1px solid var(--border-soft);border-radius:8px;padding:12px 14px;color:var(--text-main);">
            <small class="muted small">Use any 4-digit PIN for this test payment.</small>
        </div>

        <div class="payment-modal-actions">
            <button type="button" class="btn btn-outline" data-close-demo-payment>Cancel</button>
            <button type="button" class="btn btn-primary" id="demoPaymentSubmit">Confirm</button>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
<script src="booking.js?v=20260919-demo"></script>
