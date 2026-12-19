<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST method required.']);
    exit;
}

$d = getJsonBody();
$action = $d['action'] ?? '';
$mobile = preg_replace('/\D/', '', $d['mobile'] ?? '');
$password = trim($d['password'] ?? '');

if (strlen($mobile) !== 10 || strlen($password) < 4) {
    http_response_code(400);
    echo json_encode(['error' => 'Please enter a valid 10-digit mobile number and password (min 4 characters).']);
    exit;
}

if ($action === 'signup') {
    $fullName = trim($d['full_name'] ?? '');
    $role = in_array($d['role'] ?? 'customer', ['customer', 'vendor']) ? $d['role'] : 'customer';
    $city = trim($d['city'] ?? 'India');

    if ($fullName === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Full name is required.']);
        exit;
    }

    $chk = $pdo->prepare("SELECT id FROM users WHERE mobile = ?");
    $chk->execute([$mobile]);
    if ($chk->fetch()) {
        http_response_code(409);
        echo json_encode(['error' => 'This mobile number is already registered. Please sign in.']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $userIdCode = strtoupper(substr($role, 0, 1)) . time();

    $ins = $pdo->prepare("
        INSERT INTO users (user_id, full_name, mobile, password_hash, role, city)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([$userIdCode, $fullName, $mobile, $hash, $role, $city]);

    echo json_encode([
        'status' => 'ok',
        'message' => 'Account created successfully!',
        'user' => [
            'id' => $pdo->lastInsertId(),
            'user_id' => $userIdCode,
            'name' => $fullName,
            'mobile' => $mobile,
            'role' => $role
        ]
    ]);
    exit;
}

if ($action === 'login') {
    $stmt = $pdo->prepare("SELECT id, user_id, full_name, mobile, password_hash, role, is_blocked FROM users WHERE mobile = ?");
    $stmt->execute([$mobile]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid mobile number or password.']);
        exit;
    }

    if ((int)$user['is_blocked'] === 1) {
        http_response_code(403);
        echo json_encode(['error' => 'Your account has been blocked. Please contact support.']);
        exit;
    }

    echo json_encode([
        'status' => 'ok',
        'message' => 'Signed in successfully!',
        'user' => [
            'id' => $user['id'],
            'user_id' => $user['user_id'],
            'name' => $user['full_name'],
            'mobile' => $user['mobile'],
            'role' => $user['role']
        ]
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action.']);