<?php
require_once 'session.php';
require_once 'db.php';

$bookingId = (int) ($_GET['booking_id'] ?? 0);

if (!$bookingId) {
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
    <title>Receipt Print</title>
    <style>
        :root {
            --bg: #f3f4f8;
            --card: #ffffff;
            --line: #dfe3ee;
            --text: #1c2434;
            --muted: #5d697c;
            --brand: #4f46e5;
            --success: #0f9d79;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: Arial, Helvetica, sans-serif;
            padding: 18px;
        }
        .print-shell {
            width: 100%;
            max-width: 610px;
            margin: 0 auto;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.07);
        }
        .print-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid var(--line);
            padding: 16px 18px 12px;
        }
        .print-header h1 {
            margin: 0;
            font-size: 22px;
            letter-spacing: -0.04em;
        }
        .receipt-tag {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            background: rgba(15, 157, 121, 0.12);
            color: var(--success);
        }
        .print-body { padding: 14px 18px 8px; }
        .vehicle-box {
            display: flex;
            align-items: center;
            gap: 12px;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 12px;
            background: #fafbff;
        }
        .vehicle-box img {
            width: 72px;
            height: 54px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--line);
        }
        .vehicle-box h2 {
            margin: 0 0 3px;
            font-size: 18px;
        }
        .vehicle-box p {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 12px;
        }
        .info-item {
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 8px 10px;
            background: #fff;
        }
        .label {
            display: block;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: var(--muted);
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .value {
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
            word-break: break-word;
        }
        .total-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-top: 1px solid var(--line);
            margin-top: 16px;
            padding: 14px 0 8px;
        }
        .total-box h3 {
            margin: 4px 0 0;
            font-size: 24px;
            letter-spacing: -0.04em;
        }
        .meta {
            font-size: 11px;
            color: var(--muted);
            margin: 0;
        }
        .no-print {
            text-align: center;
            margin-top: 16px;
        }
        .no-print button {
            cursor: pointer;
            background: var(--brand);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 18px;
            font-size: 14px;
            font-weight: 700;
        }
        @media print {
            body {
                margin: 0;
                background: #fff;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            .print-shell {
                box-shadow: none;
                border: none;
                border-radius: 0;
                max-width: none;
                width: 100%;
            }
            @page {
                size: 80mm auto;
                margin: 4mm;
            }
        }
    </style>
</head>
<body>
    <div class="print-shell">
        <div class="print-header">
            <div>
                <div class="meta">CRMS Booking Receipt</div>
                <h1>Receipt #<?= htmlspecialchars($receipt['id']) ?></h1>
            </div>
            <span class="receipt-tag"><?= htmlspecialchars($receipt['status']) ?></span>
        </div>

        <div class="print-body">
            <div class="vehicle-box">
                <img src="<?= htmlspecialchars(crms_image_url($receipt['cover_image'])) ?>" alt="<?= htmlspecialchars($receipt['brand'].' '.$receipt['model']) ?>"
                     onerror="this.onerror=null;this.src='car-placeholder.svg'">
                <div>
                    <h2><?= htmlspecialchars($receipt['brand'].' '.$receipt['model']) ?></h2>
                    <p><?= htmlspecialchars($receipt['vehicle_type']) ?> • <?= htmlspecialchars($receipt['year']) ?> • <?= htmlspecialchars($receipt['location']) ?></p>
                </div>
            </div>

            <div class="info-grid">
                <div class="info-item">
                    <span class="label">Customer Name</span>
                    <span class="value"><?= htmlspecialchars($receipt['full_name']) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Phone Number</span>
                    <span class="value"><?= htmlspecialchars($receipt['phone_number']) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Residential Address</span>
                    <span class="value"><?= htmlspecialchars($receipt['residential_address']) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">NIDA Number</span>
                    <span class="value"><?= htmlspecialchars($receipt['nida_number']) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Pickup Date</span>
                    <span class="value"><?= htmlspecialchars($pickupDate) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Return Date</span>
                    <span class="value"><?= htmlspecialchars($returnDate) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Rental Days</span>
                    <span class="value"><?= htmlspecialchars($receipt['rental_days']) ?> days</span>
                </div>
                <div class="info-item">
                    <span class="label">Payment Method</span>
                    <span class="value"><?= htmlspecialchars($receipt['method'] ?? 'M-Pesa') ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Payment Status</span>
                    <span class="value"><?= htmlspecialchars($paymentStatus) ?></span>
                </div>
                <div class="info-item">
                    <span class="label">Booking Status</span>
                    <span class="value"><?= htmlspecialchars($receipt['status']) ?></span>
                </div>
            </div>

            <div class="total-box">
                <div>
                    <p class="meta">Total Amount</p>
                    <h3>TZS <?= number_format((float) $receipt['total_cost']) ?></h3>
                </div>
                <div class="meta">Generated on <?= htmlspecialchars($bookingDate) ?></div>
            </div>
        </div>
    </div>

    <div class="no-print">
        <button type="button" onclick="window.print()">Print Receipt</button>
    </div>

    <script>
        window.onload = function () {
            setTimeout(function () {
                window.print();
            }, 250);
        };
    </script>
</body>
</html>
