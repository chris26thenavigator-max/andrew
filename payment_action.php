<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$action = $_POST['action'] ?? '';
$bookingId = (int) ($_POST['booking_id'] ?? 0);
$paymentId = (int) ($_POST['payment_id'] ?? 0);

if ($action !== 'confirm_payment' || $bookingId <= 0) {
    flash_set('error', 'Invalid payment confirmation request.');
    header('Location: dashboard.php');
    exit;
}

try {
    $bookingStmt = $pdo->prepare("SELECT b.*, COALESCE((SELECT amount FROM payments WHERE booking_id = b.id ORDER BY id DESC LIMIT 1), b.total_cost) AS payment_amount,
                                  COALESCE((SELECT method FROM payments WHERE booking_id = b.id ORDER BY id DESC LIMIT 1), 'M-Pesa') AS payment_method
                                  FROM bookings b
                                  WHERE b.id = :booking_id");
    $bookingStmt->execute(['booking_id' => $bookingId]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        flash_set('error', 'Booking not found.');
        header('Location: dashboard.php');
        exit;
    }

    if ($paymentId > 0) {
        $updatePayment = $pdo->prepare("UPDATE payments SET status = 'Received' WHERE id = :payment_id AND booking_id = :booking_id");
        $updatePayment->execute([
            'payment_id' => $paymentId,
            'booking_id' => $bookingId,
        ]);
    } else {
        $insertPayment = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, status) VALUES (:booking_id, :amount, :method, 'Received')");
        $insertPayment->execute([
            'booking_id' => $bookingId,
            'amount'     => $booking['payment_amount'],
            'method'     => $booking['payment_method'],
        ]);
    }

    $updateBooking = $pdo->prepare("UPDATE bookings SET status = 'Confirmed' WHERE id = :booking_id");
    $updateBooking->execute(['booking_id' => $bookingId]);

    flash_set('success', 'Payment confirmed successfully.');
    header('Location: dashboard.php');
    exit;
} catch (Throwable $e) {
    flash_set('error', 'Unable to confirm payment right now.');
    header('Location: dashboard.php');
    exit;
}
