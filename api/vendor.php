<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

// Multipart FormData (Gallery Upload ke liye) ya JSON body dono handle karein
$isMultipart = !empty($_POST) || !empty($_FILES);
$d = $isMultipart ? $_POST : getJsonBody();

$action = $d['action'] ?? '';
$pid = (int)($d['property_id'] ?? 0);

if ($pid <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Valid property_id required']);
    exit;
}

// 1. Pricing, Discount % & Room Inventory Update
if ($action === 'update_inventory') {
    $stmt = $pdo->prepare("UPDATE properties SET mrp=?, discount_pct=?, total_rooms=?, booked_rooms=? WHERE id=?");
    $stmt->execute([
        (int)($d['mrp'] ?? 0),
        (int)($d['discount_pct'] ?? 0),
        (int)($d['total_rooms'] ?? 0),
        (int)($d['booked_rooms'] ?? 0),
        $pid
    ]);
    echo json_encode(['status' => 'ok', 'message' => 'Inventory & discount updated']);
    exit;
}

// 2. Add Veg/Non-Veg Menu or Add-on Service
if ($action === 'add_service') {
    $stmt = $pdo->prepare("INSERT INTO services_menus (property_id, category, name, price) VALUES (?,?,?,?)");
    $stmt->execute([
        $pid,
        $d['category'] ?? 'addon',
        $d['name'] ?? '',
        (int)($d['price'] ?? 0)
    ]);
    echo json_encode(['status' => 'ok', 'id' => $pdo->lastInsertId(), 'message' => 'Service/Menu added']);
    exit;
}

// 3. Block Date & Time-Slot (Banquet Hall / Marriage Palace)
if ($action === 'add_slot') {
    $stmt = $pdo->prepare("INSERT INTO booked_slots (property_id, slot_date, start_time, end_time, status, note) VALUES (?,?,?,?,?,?)");
    $stmt->execute([
        $pid,
        $d['slot_date'] ?? '',
        $d['start_time'] ?? '',
        $d['end_time'] ?? '',
        $d['status'] ?? 'booked',
        $d['note'] ?? ''
    ]);
    echo json_encode(['status' => 'ok', 'id' => $pdo->lastInsertId(), 'message' => 'Time-slot blocked']);
    exit;
}

// 4. Upload Property Photo Gallery (Max 20 Photos)
if ($action === 'upload_gallery') {
    if (empty($_FILES['photos'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Please select photos to upload']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/properties/' . $pid . '/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $savedUrls = [];
    $files = $_FILES['photos'];
    $total = min(20, count($files['name']));

    for ($i = 0; $i < $total; $i++) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
        $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) continue;

        $filename = 'img_' . time() . '_' . $i . '.' . $ext;
        $dest = $uploadDir . $filename;
        if (move_uploaded_file($files['tmp_name'][$i], $dest)) {
            $savedUrls[] = '/uploads/properties/' . $pid . '/' . $filename;
        }
    }

    if (!empty($savedUrls)) {
        $pdo->prepare("UPDATE properties SET gallery_json = ?, image_url = COALESCE(NULLIF(image_url,''), ?) WHERE id = ?")
            ->execute([json_encode($savedUrls), $savedUrls[0], $pid]);
    }

    echo json_encode([
        'status' => 'ok',
        'count' => count($savedUrls),
        'images' => $savedUrls,
        'message' => count($savedUrls) . ' photos uploaded successfully!'
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Unknown action']);