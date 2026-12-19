<?php
require_once __DIR__ . '/config.php';

$pid = (int)($_POST['property_id'] ?? 0);
if ($pid <= 0 || empty($_FILES['photos'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Property ID and photos required']);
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

echo json_encode(['status' => 'ok', 'count' => count($savedUrls), 'images' => $savedUrls]);