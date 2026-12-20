<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/db.php';
require_role('owner');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

function uploadVehicleCoverImage(array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Vehicle image upload failed. Please try again.');
    }

    if (!isset($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
        throw new RuntimeException('Invalid uploaded vehicle image.');
    }

    $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $upload['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, $allowedMimeTypes, true)) {
        throw new RuntimeException('Only JPG, PNG, WEBP, and GIF images are allowed.');
    }

    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));

    if (!in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('Unsupported image file extension.');
    }

    $targetDir = __DIR__;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0777, true) && !is_dir($targetDir)) {
        throw new RuntimeException('Unable to create the upload directory.');
    }

    $fileName = uniqid('vehicle_', true) . '.' . $extension;
    $targetPath = $targetDir . '/' . $fileName;

    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
        throw new RuntimeException('Unable to move the uploaded image.');
    }

    return $fileName;
}

function uploadVehicleGalleryImages(array $uploads): array
{
    if (!isset($uploads['name']) || !is_array($uploads['name'])) {
        return [];
    }

    $uploadedFiles = [];
    $count = count($uploads['name']);

    for ($i = 0; $i < $count; $i++) {
        if (($uploads['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $file = [
            'name' => $uploads['name'][$i] ?? '',
            'type' => $uploads['type'][$i] ?? '',
            'tmp_name' => $uploads['tmp_name'][$i] ?? '',
            'error' => $uploads['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $uploads['size'][$i] ?? 0,
        ];

        $uploadedImage = uploadVehicleCoverImage($file);
        if ($uploadedImage !== '') {
            $uploadedFiles[] = $uploadedImage;
        }
    }

    return $uploadedFiles;
}

$user = current_user();
$ownerId = (int) ($user['id'] ?? 0);
$action = $_POST['action'] ?? 'create';

try {
    if ($action === 'delete') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);

        if ($vehicleId <= 0) {
            flash_set('error', 'Invalid vehicle selected.');
            header('Location: dashboard.php#my-vehicles');
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM vehicles WHERE id = :id AND owner_id = :owner_id");
        $stmt->execute(['id' => $vehicleId, 'owner_id' => $ownerId]);

        flash_set('success', 'Vehicle deleted successfully.');
        header('Location: dashboard.php#my-vehicles');
        exit;
    }

    if ($action === 'toggle_status') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $status = trim($_POST['status'] ?? 'Available');

        if ($vehicleId <= 0 || !in_array($status, ['Available', 'Booked', 'Maintenance'], true)) {
            flash_set('error', 'Invalid vehicle status update request.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $stmt = $pdo->prepare("UPDATE vehicles SET status = :status WHERE id = :id AND owner_id = :owner_id");
        $stmt->execute([
            'status' => $status,
            'id' => $vehicleId,
            'owner_id' => $ownerId,
        ]);

        flash_set('success', 'Vehicle status updated successfully.');
        header('Location: dashboard.php#maintenance');
        exit;
    }

    if ($action === 'mark_returned') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);

        if ($vehicleId <= 0) {
            flash_set('error', 'Invalid vehicle selected.');
            header('Location: dashboard.php#my-vehicles');
            exit;
        }

        $vehicleStmt = $pdo->prepare("SELECT id FROM vehicles WHERE id = :id AND owner_id = :owner_id AND status = 'Booked'");
        $vehicleStmt->execute(['id' => $vehicleId, 'owner_id' => $ownerId]);
        if (!$vehicleStmt->fetch()) {
            flash_set('error', 'This booked vehicle could not be found.');
            header('Location: dashboard.php#my-vehicles');
            exit;
        }

        $bookingStmt = $pdo->prepare("SELECT b.id
            FROM bookings b
            JOIN vehicles v ON v.id = b.vehicle_id
            WHERE b.vehicle_id = :vehicle_id AND v.owner_id = :owner_id AND b.status = 'Confirmed'
            ORDER BY b.created_at DESC LIMIT 1");
        $bookingStmt->execute(['vehicle_id' => $vehicleId, 'owner_id' => $ownerId]);
        $booking = $bookingStmt->fetch();

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE vehicles SET status = 'Available' WHERE id = :id AND owner_id = :owner_id")
            ->execute(['id' => $vehicleId, 'owner_id' => $ownerId]);
        if ($booking) {
            $pdo->prepare("UPDATE bookings SET status = 'Completed' WHERE id = :id")
                ->execute(['id' => $booking['id']]);
        }
        $pdo->commit();

        flash_set('success', 'Vehicle marked as returned and is available again.');
        header('Location: dashboard.php#my-vehicles');
        exit;
    }

    if ($action === 'delete_service_record') {
        $recordId = (int) ($_POST['record_id'] ?? 0);

        if ($recordId <= 0) {
            flash_set('error', 'Invalid service record selected.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM vehicle_service_history
            WHERE id = :record_id
                AND vehicle_id IN (SELECT id FROM vehicles WHERE owner_id = :owner_id)");
        $stmt->execute(['record_id' => $recordId, 'owner_id' => $ownerId]);

        flash_set('success', 'Service record deleted successfully.');
        header('Location: dashboard.php#maintenance');
        exit;
    }

    if ($action === 'update_service_record') {
        $recordId = (int) ($_POST['record_id'] ?? 0);
        $serviceDate = trim($_POST['service_date'] ?? '');
        $serviceType = trim($_POST['service_type'] ?? '');
        $cost = (float) ($_POST['cost'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($recordId <= 0 || $serviceDate === '' || $serviceType === '') {
            flash_set('error', 'Please provide the service date and service type.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $checkStmt = $pdo->prepare("SELECT vh.id FROM vehicle_service_history vh
            JOIN vehicles v ON v.id = vh.vehicle_id
            WHERE vh.id = :record_id AND v.owner_id = :owner_id");
        $checkStmt->execute(['record_id' => $recordId, 'owner_id' => $ownerId]);

        if (!$checkStmt->fetch()) {
            flash_set('error', 'Unable to find that service record.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $serviceCost = $cost > 0 ? $cost : null;

        $updateStmt = $pdo->prepare("UPDATE vehicle_service_history
            SET service_date = :service_date,
                service_type = :service_type,
                cost = :cost,
                notes = :notes
            WHERE id = :record_id");

        $updateStmt->execute([
            'service_date' => $serviceDate,
            'service_type' => $serviceType,
            'cost' => $serviceCost,
            'notes' => $notes,
            'record_id' => $recordId,
        ]);

        flash_set('success', 'Service record updated successfully.');
        header('Location: dashboard.php#maintenance');
        exit;
    }

    if ($action === 'add_service_record') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $serviceDate = trim($_POST['service_date'] ?? '');
        $serviceType = trim($_POST['service_type'] ?? '');
        $cost = (float) ($_POST['cost'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($vehicleId <= 0 || $serviceDate === '' || $serviceType === '') {
            flash_set('error', 'Please provide the service date and service type.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $checkStmt = $pdo->prepare("SELECT id FROM vehicles WHERE id = :id AND owner_id = :owner_id");
        $checkStmt->execute(['id' => $vehicleId, 'owner_id' => $ownerId]);

        if (!$checkStmt->fetch()) {
            flash_set('error', 'Unable to find that vehicle for maintenance history.');
            header('Location: dashboard.php#maintenance');
            exit;
        }

        $serviceCost = $cost > 0 ? $cost : null;

        $insertStmt = $pdo->prepare("INSERT INTO vehicle_service_history (vehicle_id, service_date, service_type, cost, notes)
            VALUES (:vehicle_id, :service_date, :service_type, :cost, :notes)");

        $insertStmt->execute([
            'vehicle_id' => $vehicleId,
            'service_date' => $serviceDate,
            'service_type' => $serviceType,
            'cost' => $serviceCost,
            'notes' => $notes,
        ]);

        flash_set('success', 'Service record added successfully.');
        header('Location: dashboard.php#maintenance');
        exit;
    }

    $brand = trim($_POST['brand'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $vehicleType = trim($_POST['vehicle_type'] ?? '');
    $year = (int) ($_POST['year'] ?? 0);
    $plateNumber = trim($_POST['plate_number'] ?? '');
    $pricePerDay = (int) ($_POST['price_per_day'] ?? 0);
    $mileage = (int) ($_POST['mileage'] ?? 0);
    $fuelType = trim($_POST['fuel_type'] ?? 'Petrol');
    $transmission = trim($_POST['transmission'] ?? 'Automatic');
    $vehicleCondition = trim($_POST['vehicle_condition'] ?? 'Excellent');
    $location = trim($_POST['location'] ?? 'Dodoma');
    $description = trim($_POST['description'] ?? '');
    $status = trim($_POST['status'] ?? 'Available');

    $allowedVehicleTypes = ['Sedan', 'SUV', 'Hatchback', 'Van', 'Pickup'];
    $allowedStatuses = ['Available', 'Booked', 'Maintenance'];

    if ($brand === '' || $model === '' || $plateNumber === '' || $location === '') {
        flash_set('error', 'Please fill in all required vehicle details.');
        header('Location: dashboard.php#vehicle-form');
        exit;
    }

    if (!in_array($vehicleType, $allowedVehicleTypes, true)) {
        flash_set('error', 'Invalid vehicle type selected.');
        header('Location: dashboard.php#vehicle-form');
        exit;
    }

    if ($year < 1900 || $year > date('Y') + 1 || $pricePerDay < 1000 || $pricePerDay % 1000 !== 0) {
        flash_set('error', 'Please enter a daily rate in multiples of TZS 1,000, for example TZS 40,000.');
        header('Location: dashboard.php#vehicle-form');
        exit;
    }

    if (!in_array($status, $allowedStatuses, true)) {
        flash_set('error', 'Invalid vehicle status selected.');
        header('Location: dashboard.php#vehicle-form');
        exit;
    }

    $coverImage = 'car-placeholder.jpg';

    if ($action === 'update') {
        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);

        if ($vehicleId <= 0) {
            flash_set('error', 'Invalid vehicle selected for update.');
            header('Location: dashboard.php#my-vehicles');
            exit;
        }

        $existingStmt = $pdo->prepare("SELECT cover_image FROM vehicles WHERE id = :id AND owner_id = :owner_id");
        $existingStmt->execute(['id' => $vehicleId, 'owner_id' => $ownerId]);
        $existingVehicle = $existingStmt->fetch(PDO::FETCH_ASSOC);

        if (!$existingVehicle) {
            flash_set('error', 'Unable to find the vehicle you are trying to update.');
            header('Location: dashboard.php#my-vehicles');
            exit;
        }

        $coverImage = $existingVehicle['cover_image'] ?: 'car-placeholder.jpg';
    }

    if (isset($_FILES['cover_image']) && is_array($_FILES['cover_image'])) {
        $uploadedCoverImage = uploadVehicleCoverImage($_FILES['cover_image']);
        if ($uploadedCoverImage !== '') {
            $coverImage = $uploadedCoverImage;
        }
    }

    $galleryImages = [];
    if (isset($_FILES['gallery_images']) && is_array($_FILES['gallery_images'])) {
        $galleryImages = uploadVehicleGalleryImages($_FILES['gallery_images']);
    }

    if ($action === 'update') {
        $stmt = $pdo->prepare("UPDATE vehicles
            SET brand = :brand,
                model = :model,
                vehicle_type = :vehicle_type,
                year = :year,
                plate_number = :plate_number,
                price_per_day = :price_per_day,
                mileage = :mileage,
                fuel_type = :fuel_type,
                transmission = :transmission,
                vehicle_condition = :vehicle_condition,
                location = :location,
                description = :description,
                cover_image = :cover_image,
                status = :status
            WHERE id = :id AND owner_id = :owner_id");

        $stmt->execute([
            'brand' => $brand,
            'model' => $model,
            'vehicle_type' => $vehicleType,
            'year' => $year,
            'plate_number' => $plateNumber,
            'price_per_day' => $pricePerDay,
            'mileage' => $mileage,
            'fuel_type' => $fuelType,
            'transmission' => $transmission,
            'vehicle_condition' => $vehicleCondition,
            'location' => $location,
            'description' => $description,
            'cover_image' => $coverImage,
            'status' => $status,
            'id' => $vehicleId,
            'owner_id' => $ownerId,
        ]);

        if ($galleryImages !== []) {
            $galleryStmt = $pdo->prepare("INSERT INTO vehicle_images (vehicle_id, image_path) VALUES (:vehicle_id, :image_path)");
            foreach ($galleryImages as $galleryImage) {
                $galleryStmt->execute([
                    'vehicle_id' => $vehicleId,
                    'image_path' => $galleryImage,
                ]);
            }
        }

        flash_set('success', 'Vehicle updated successfully.');
        header('Location: dashboard.php#my-vehicles');
        exit;
    }

    $insertVehicleSql = "INSERT INTO vehicles (
        owner_id,
        brand,
        model,
        vehicle_type,
        year,
        plate_number,
        price_per_day,
        mileage,
        fuel_type,
        transmission,
        vehicle_condition,
        location,
        description,
        cover_image,
        status
    ) VALUES (
        :owner_id,
        :brand,
        :model,
        :vehicle_type,
        :year,
        :plate_number,
        :price_per_day,
        :mileage,
        :fuel_type,
        :transmission,
        :vehicle_condition,
        :location,
        :description,
        :cover_image,
        :status
    )";
    if (DB_DRIVER === 'pgsql') {
        $insertVehicleSql .= ' RETURNING id';
    }
    $stmt = $pdo->prepare($insertVehicleSql);

    $stmt->execute([
        'owner_id' => $ownerId,
        'brand' => $brand,
        'model' => $model,
        'vehicle_type' => $vehicleType,
        'year' => $year,
        'plate_number' => $plateNumber,
        'price_per_day' => $pricePerDay,
        'mileage' => $mileage,
        'fuel_type' => $fuelType,
        'transmission' => $transmission,
        'vehicle_condition' => $vehicleCondition,
        'location' => $location,
        'description' => $description,
        'cover_image' => $coverImage,
        'status' => $status,
    ]);

    $vehicleId = DB_DRIVER === 'pgsql'
        ? (int) $stmt->fetchColumn()
        : (int) $pdo->lastInsertId();

    if ($galleryImages !== []) {
        $galleryStmt = $pdo->prepare("INSERT INTO vehicle_images (vehicle_id, image_path) VALUES (:vehicle_id, :image_path)");
        foreach ($galleryImages as $galleryImage) {
            $galleryStmt->execute([
                'vehicle_id' => $vehicleId,
                'image_path' => $galleryImage,
            ]);
        }
    }

    flash_set('success', 'Vehicle added successfully.');
    header('Location: dashboard.php#my-vehicles');
    exit;
} catch (RuntimeException $e) {
    flash_set('error', $e->getMessage());
    header('Location: dashboard.php#vehicle-form');
    exit;
}
