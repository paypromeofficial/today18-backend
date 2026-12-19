<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$d = getJsonBody();
$action = $d['action'] ?? '';
$mobile = preg_replace('/\D/', '', $d['mobile'] ?? '');
$password = trim($d['password'] ?? '');

if (strlen($mobile) !== 10 || strlen($password) < 4) {
    http_response_code(400);
    echo json_encode(['error' => '10-digit mobile number aur kam se kam 4 character ka password dalein.']);
    exit;
}

// 1. SIGN UP (Naya account database mein banayein)
if ($action === 'signup') {
    $fullName = trim($d['full_name'] ?? '');
    $role = in_array($d['role'] ?? 'customer', ['customer', 'vendor']) ? $d['role'] : 'customer';
    $city = trim($d['city'] ?? 'India');

    if ($fullName === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Full name zaroori hai.']);
        exit;
    }

    // Check karein ki mobile pehle se registered hai ya nahi
    $chk = $pdo->prepare("SELECT id FROM users WHERE mobile = ?");
    $chk->execute([$mobile]);
    if ($chk->fetch()) {
        http_response_code(409);
        echo json_encode(['error' => 'Ye mobile number pehle se registered hai. Kripya Sign In karein.']);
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
        'message' => 'Account ban gaya hai!',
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

// 2. SIGN IN (Database se verify karein)
if ($action === 'login') {
    $stmt = $pdo->prepare("SELECT id, user_id, full_name, mobile, password_hash, role, is_blocked FROM users WHERE mobile = ?");
    $stmt->execute([$mobile]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Galat mobile number ya password.']);
        exit;
    }

    if ((int)$user['is_blocked'] === 1) {
        http_response_code(403);
        echo json_encode(['error' => 'Aapka account block kiya gaya hai. Support se sampark karein.']);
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
echo json_encode(['error' => 'Invalid action']);