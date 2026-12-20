<?php
header("Access-Control-Allow-Origin: https://today18.com");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "POST method required."]);
    exit;
}

require_once __DIR__ . '/config.php';

$owner_name     = trim($_POST['owner_name'] ?? '');
$mobile         = preg_replace('/\D/', '', $_POST['mobile'] ?? '');
$email          = trim($_POST['email'] ?? '');
$password       = trim($_POST['password'] ?? '');
$alt_contacts = [];
if (!empty($_POST['alt_mobiles']) && is_array($_POST['alt_mobiles'])) {
    $names = $_POST['alt_names'] ?? [];
    foreach ($_POST['alt_mobiles'] as $i => $m) {
        $num = preg_replace('/\D/', '', $m);
        $nm  = trim($names[$i] ?? '');
        if ($num !== '') {
            $alt_contacts[] = $nm !== '' ? ($nm . ' - ' . $num) : $num;
        }
    }
}
$manager_mobile = !empty($alt_contacts)
    ? implode(', ', array_slice($alt_contacts, 0, 11))
    : preg_replace('/\D/', '', $_POST['manager_mobile'] ?? '');
$referred_by    = trim($_POST['referred_by'] ?? '');

$property_name  = trim($_POST['property_name'] ?? '');
$property_type  = trim($_POST['property_type'] ?? '');
$nearby         = trim($_POST['nearby_landmark'] ?? '');
$state          = trim($_POST['state'] ?? '');
$district       = trim($_POST['district'] ?? '');
$city           = trim($_POST['city'] ?? '');
$pincode        = preg_replace('/\D/', '', $_POST['pincode'] ?? '');
$latitude       = trim($_POST['latitude'] ?? '');
$longitude      = trim($_POST['longitude'] ?? '');

$mrp_price      = intval($_POST['mrp_price'] ?? 0);
$discount_pct   = max(0, min(90, intval($_POST['discount_pct'] ?? 0)));
$total_rooms    = intval($_POST['total_rooms'] ?? 0);
$guest_capacity = intval($_POST['guest_capacity'] ?? 0);
$hall_area      = trim($_POST['hall_area'] ?? '');
$parking_info   = trim($_POST['parking_info'] ?? '');
$facilities     = isset($_POST['facilities']) ? (is_array($_POST['facilities']) ? implode(', ', $_POST['facilities']) : trim($_POST['facilities'])) : '';

$existing_owner_id = trim($_POST['owner_user_id'] ?? '');

// Basic Validation
if (empty($existing_owner_id)) {
    if (strlen($owner_name) < 2 || strlen($mobile) !== 10 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 4) {
        http_response_code(400);
        echo json_encode(["error" => "Owner name, valid 10-digit mobile, valid email, and password (min 4 chars) are required."]);
        exit;
    }
}
if (empty($property_name) || empty($property_type) || empty($state) || empty($district) || empty($city) || strlen($pincode) !== 6) {
    http_response_code(400);
    echo json_encode(["error" => "Please fill all required property and location fields (including 6-digit pin code)."]);
    exit;
}

// Main Photo Check
if (!isset($_FILES['main_photo']) || $_FILES['main_photo']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(["error" => "Please upload 1 main cover photo for the property."]);
    exit;
}

// 1. Create or reuse Property Owner account
if (!empty($existing_owner_id)) {
    $owner_user_id = $existing_owner_id;
} else {
    $stmt = $conn->prepare("SELECT user_id, role FROM users WHERE mobile = ? OR email = ? LIMIT 1");
    $stmt->bind_param("ss", $mobile, $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows > 0) {
        http_response_code(409);
        echo json_encode(["error" => "This mobile number or email is already registered. Please sign in to add another property."]);
        exit;
    }

    $owner_user_id = 'V' . rand(100000000, 999999999);
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $role = 'vendor';
    $refVal = !empty($referred_by) ? $referred_by : null;

    $insUser = $conn->prepare("INSERT INTO users (user_id, full_name, mobile, email, password_hash, role, city, referred_by, failed_attempts, is_blocked) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0)");
    $insUser->bind_param("ssssssss", $owner_user_id, $owner_name, $mobile, $email, $hash, $role, $city, $refVal);
    if (!$insUser->execute()) {
        http_response_code(500);
        echo json_encode(["error" => "Failed to create owner account."]);
        exit;
    }
}

// 2. Upload Main Photo
$uploadDir = __DIR__ . '/uploads/properties/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
$mainExt = strtolower(pathinfo($_FILES['main_photo']['name'], PATHINFO_EXTENSION));
if (!in_array($mainExt, $allowedExt)) {
    http_response_code(400);
    echo json_encode(["error" => "Main photo must be JPG, JPEG, PNG, or WEBP."]);
    exit;
}

$mainFileName = 'main_' . time() . '_' . rand(1000, 9999) . '.' . $mainExt;
$mainDest = $uploadDir . $mainFileName;
if (!move_uploaded_file($_FILES['main_photo']['tmp_name'], $mainDest)) {
    http_response_code(500);
    echo json_encode(["error" => "Failed to upload main photo."]);
    exit;
}
$mainPhotoUrl = 'uploads/properties/' . $mainFileName;

// 3. Insert Property (status = pending)
$property_code = 'P' . rand(100000, 999999);
$status = 'pending';

$insProp = $conn->prepare("INSERT INTO properties (
    property_code, owner_user_id, property_name, property_type, owner_name, manager_mobile,
    nearby_landmark, state, district, city, pincode, latitude, longitude,
    mrp_price, discount_pct, total_rooms, guest_capacity, hall_area, parking_info,
    facilities, main_photo, status
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$insProp->bind_param(
    "sssssssssssssiiiisssss",
    $property_code, $owner_user_id, $property_name, $property_type, $owner_name, $manager_mobile,
    $nearby, $state, $district, $city, $pincode, $latitude, $longitude,
    $mrp_price, $discount_pct, $total_rooms, $guest_capacity, $hall_area, $parking_info,
    $facilities, $mainPhotoUrl, $status
);

if (!$insProp->execute()) {
    http_response_code(500);
    echo json_encode(["error" => "Failed to save property details."]);
    exit;
}
$property_id = $conn->insert_id;

// 4. Upload up to 20 Gallery Photos
if (isset($_FILES['gallery_photos']) && is_array($_FILES['gallery_photos']['name'])) {
    $count = min(20, count($_FILES['gallery_photos']['name']));
    $insImg = $conn->prepare("INSERT INTO property_images (property_id, image_path) VALUES (?, ?)");

    for ($i = 0; $i < $count; $i++) {
        if ($_FILES['gallery_photos']['error'][$i] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['gallery_photos']['name'][$i], PATHINFO_EXTENSION));
            if (in_array($ext, $allowedExt)) {
                $gName = 'gal_' . $property_id . '_' . time() . '_' . $i . '.' . $ext;
                if (move_uploaded_file($_FILES['gallery_photos']['tmp_name'][$i], $uploadDir . $gName)) {
                    $gUrl = 'uploads/properties/' . $gName;
                    $insImg->bind_param("is", $property_id, $gUrl);
                    $insImg->execute();
                }
            }
        }
    }
}

echo json_encode([
    "status" => "ok",
    "message" => "Your property has been submitted and is Pending for Admin Approval.",
    "property_code" => $property_code,
    "owner_user_id" => $owner_user_id
]);
?>