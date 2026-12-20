<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: browse-cars.php');
    exit;
}

$vehicle_id     = (int) ($_POST['vehicle_id'] ?? 0);
$full_name      = trim($_POST['full_name'] ?? '');
$address        = trim($_POST['residential_address'] ?? '');
$phone          = trim($_POST['phone_number'] ?? '');
$nida           = trim($_POST['nida_number'] ?? '');
$pickup_date    = $_POST['pickup_date'] ?? '';
$return_date    = $_POST['return_date'] ?? '';
$payment_method = trim($_POST['payment_method'] ?? '');
$rental_days    = max(1, (int) ($_POST['rental_days'] ?? 1));
$total_cost     = (float) ($_POST['total_cost'] ?? 0);

if (!preg_match('/^[0-9]{1,20}$/', $nida)) {
    flash_set('error', 'NIDA number must contain only numbers and not exceed 20 digits.');
    header('Location: booking.php?id=' . $vehicle_id);
    exit;
}

// --- Validate vehicle still available ---
$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id = :id AND status = 'Available'");
$stmt->execute(['id' => $vehicle_id]);
$car = $stmt->fetch();

$ownerPaymentStmt = $pdo->prepare("SELECT method_name FROM user_payment_methods WHERE user_id = :owner_id");
$ownerPaymentStmt->execute(['owner_id' => (int) ($car['owner_id'] ?? 0)]);
$allowedPaymentMethods = array_values(array_unique(array_filter(array_map(function ($row) {
    return trim((string) ($row['method_name'] ?? ''));
}, $ownerPaymentStmt->fetchAll()))));

if (!$car || !$full_name || !$phone || !$address || !$nida || !$pickup_date || !$return_date || $allowedPaymentMethods === [] || !in_array($payment_method, $allowedPaymentMethods, true)) {
    flash_set('error', 'Booking could not be completed. Please check your details and selected payment method and try again.');
    header('Location: booking.php?id=' . $vehicle_id);
    exit;
}

// Recalculate cost server-side to avoid tampering
$days = max(1, (int) ((strtotime($return_date) - strtotime($pickup_date)) / 86400));
$total = $days * $car['price_per_day'];

try {
    $pdo->beginTransaction();

    $insertBookingSql = "INSERT INTO bookings
        (vehicle_id, full_name, residential_address, phone_number, nida_number, pickup_date, return_date, rental_days, total_cost, status)
        VALUES (:vehicle_id, :full_name, :address, :phone, :nida, :pickup, :return, :days, :total, 'Confirmed')";
    if (DB_DRIVER === 'pgsql') {
        $insertBookingSql .= ' RETURNING id';
    }
    $insert = $pdo->prepare($insertBookingSql);
    $insert->execute([
        'vehicle_id' => $vehicle_id,
        'full_name'  => $full_name,
        'address'    => $address,
        'phone'      => $phone,
        'nida'       => $nida,
        'pickup'     => $pickup_date,
        'return'     => $return_date,
        'days'       => $days,
        'total'      => $total,
    ]);
    $bookingId = DB_DRIVER === 'pgsql'
        ? (int) $insert->fetchColumn()
        : $pdo->lastInsertId();

    $payment = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, status)
                               VALUES (:booking_id, :amount, :method, 'Received')");
    $payment->execute([
        'booking_id' => $bookingId,
        'amount'     => $total,
        'method'     => $payment_method,
    ]);

    // Mark vehicle as booked
    $updateVehicle = $pdo->prepare("UPDATE vehicles SET status = 'Booked' WHERE id = :id");
    $updateVehicle->execute(['id' => $vehicle_id]);

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    flash_set('error', 'Something went wrong while processing your booking. Please try again.');
    header('Location: booking.php?id=' . $vehicle_id);
    exit;
}

flash_set('success', 'Payment confirmed for ' . $car['brand'] . ' ' . $car['model'] . '. Receipt generated successfully.');
header('Location: receipt.php?booking_id=' . $bookingId);
exit;
