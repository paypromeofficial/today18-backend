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

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid JSON request."]);
    exit;
}

$action   = trim($input['action'] ?? '');
$mobile   = preg_replace('/\D/', '', $input['mobile'] ?? '');
$password = trim($input['password'] ?? '');
$MAX_ATTEMPTS = 3;

function sendLoginOtp($conn, $user) {
    $otp = strval(random_int(100000, 999999));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    $upd = $conn->prepare("UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
    $upd->bind_param("ssi", $otp, $expiresAt, $user['id']);
    $upd->execute();

    // Live SMS/Email API yahan lagayein:
    // if (!empty($user['email'])) {
    //     mail($user['email'], "Today18 Login OTP", "Your login OTP is: $otp (valid for 10 minutes).");
    // }

    return [
        "otp_sent_to" => !empty($user['email']) ? "mobile & email" : "mobile",
        "debug_otp" => $otp // Live SMS/Email API lagane ke baad is line ko hata dein
    ];
}

// -------------------- 1. USER SIGN UP (CUSTOMER ONLY, EMAIL MANDATORY) --------------------
if ($action === 'signup') {
    $full_name   = trim($input['full_name'] ?? '');
    $email       = trim($input['email'] ?? '');
    $referred_by = trim($input['referred_by'] ?? '');
    $role        = 'customer'; // Sign Up modal se sirf Customer hi register hoga

    if (strlen($full_name) < 2) {
        http_response_code(400);
        echo json_encode(["error" => "Please enter your full name."]);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["error" => "A valid email address is required."]);
        exit;
    }
    if (strlen($mobile) !== 10 || strlen($password) < 4) {
        http_response_code(400);
        echo json_encode(["error" => "Please enter a valid 10-digit mobile number and password (min 4 chars)."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE mobile = ? OR email = ? LIMIT 1");
    $stmt->bind_param("ss", $mobile, $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        http_response_code(409);
        echo json_encode(["error" => "This mobile number or email is already registered."]);
        exit;
    }

    $user_id = 'C' . rand(100000000, 999999999);
    $hash    = password_hash($password, PASSWORD_BCRYPT);
    $city    = "India";
    $refVal  = !empty($referred_by) ? $referred_by : null;

    $stmt = $conn->prepare("INSERT INTO users (user_id, full_name, mobile, email, password_hash, role, city, referred_by, failed_attempts, is_blocked) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0)");
    $stmt->bind_param("ssssssss", $user_id, $full_name, $mobile, $email, $hash, $role, $city, $refVal);

    if ($stmt->execute()) {
        echo json_encode([
            "status" => "ok",
            "message" => "Account created successfully!",
            "user" => [
                "user_id" => $user_id,
                "full_name" => $full_name,
                "mobile" => $mobile,
                "email" => $email,
                "role" => $role,
                "city" => $city
            ]
        ]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Registration failed. Please try again."]);
    }
    exit;
}

// -------------------- 2. SIGN IN (3 ATTEMPTS -> OTP) --------------------
if ($action === 'login') {
    if (strlen($mobile) !== 10 || strlen($password) < 4) {
        http_response_code(400);
        echo json_encode(["error" => "Please enter a valid 10-digit mobile number and password."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, user_id, full_name, mobile, email, password_hash, role, city, failed_attempts, is_blocked FROM users WHERE mobile = ? LIMIT 1");
    $stmt->bind_param("s", $mobile);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        http_response_code(401);
        echo json_encode(["error" => "Invalid mobile number or password."]);
        exit;
    }

    $user = $res->fetch_assoc();

    if ((int)$user['is_blocked'] === 1) {
        http_response_code(403);
        echo json_encode(["error" => "Your account has been blocked by admin. Please contact support."]);
        exit;
    }

    if ((int)$user['failed_attempts'] >= $MAX_ATTEMPTS) {
        $otpInfo = sendLoginOtp($conn, $user);
        http_response_code(403);
        echo json_encode([
            "status" => "otp_required",
            "require_otp" => true,
            "error" => "3 failed attempts reached. Please login using Mobile or Email OTP sent to your {$otpInfo['otp_sent_to']}.",
            "debug_otp" => $otpInfo['debug_otp']
        ]);
        exit;
    }

    if (!password_verify($password, $user['password_hash'])) {
        $attempts = (int)$user['failed_attempts'] + 1;
        $upd = $conn->prepare("UPDATE users SET failed_attempts = ? WHERE id = ?");
        $upd->bind_param("ii", $attempts, $user['id']);
        $upd->execute();

        if ($attempts >= $MAX_ATTEMPTS) {
            $otpInfo = sendLoginOtp($conn, $user);
            http_response_code(403);
            echo json_encode([
                "status" => "otp_required",
                "require_otp" => true,
                "error" => "3 failed attempts reached. Password login disabled; please login using Mobile or Email OTP.",
                "debug_otp" => $otpInfo['debug_otp']
            ]);
        } else {
            $left = $MAX_ATTEMPTS - $attempts;
            http_response_code(401);
            echo json_encode(["error" => "Wrong password. {$left} attempt(s) left before OTP login is required."]);
        }
        exit;
    }

    $reset = $conn->prepare("UPDATE users SET failed_attempts = 0, otp_code = NULL, otp_expires_at = NULL WHERE id = ?");
    $reset->bind_param("i", $user['id']);
    $reset->execute();

    echo json_encode([
        "status" => "ok",
        "message" => "Signed in successfully!",
        "user" => [
            "user_id" => $user['user_id'],
            "full_name" => $user['full_name'],
            "mobile" => $user['mobile'],
            "email" => $user['email'],
            "role" => $user['role'],
            "city" => $user['city']
        ]
    ]);
    exit;
}

// -------------------- 3. VERIFY OTP --------------------
if ($action === 'verify_otp') {
    $otp = preg_replace('/\D/', '', $input['otp'] ?? '');
    if (strlen($mobile) !== 10 || strlen($otp) !== 6) {
        http_response_code(400);
        echo json_encode(["error" => "Please enter a valid 10-digit mobile number and 6-digit OTP."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, user_id, full_name, mobile, email, role, city, otp_code, otp_expires_at, is_blocked FROM users WHERE mobile = ? LIMIT 1");
    $stmt->bind_param("s", $mobile);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        http_response_code(404);
        echo json_encode(["error" => "Account not found."]);
        exit;
    }

    $user = $res->fetch_assoc();
    if ((int)$user['is_blocked'] === 1) {
        http_response_code(403);
        echo json_encode(["error" => "Your account has been blocked by admin."]);
        exit;
    }
    if (empty($user['otp_code']) || $user['otp_code'] !== $otp) {
        http_response_code(401);
        echo json_encode(["error" => "Invalid OTP. Please check and try again."]);
        exit;
    }
    if (strtotime($user['otp_expires_at']) < time()) {
        $otpInfo = sendLoginOtp($conn, $user);
        http_response_code(401);
        echo json_encode([
            "error" => "OTP expired. A new OTP has been sent.",
            "debug_otp" => $otpInfo['debug_otp']
        ]);
        exit;
    }

    $reset = $conn->prepare("UPDATE users SET failed_attempts = 0, otp_code = NULL, otp_expires_at = NULL WHERE id = ?");
    $reset->bind_param("i", $user['id']);
    $reset->execute();

    echo json_encode([
        "status" => "ok",
        "message" => "OTP verified! Signed in successfully.",
        "user" => [
            "user_id" => $user['user_id'],
            "full_name" => $user['full_name'],
            "mobile" => $user['mobile'],
            "email" => $user['email'],
            "role" => $user['role'],
            "city" => $user['city']
        ]
    ]);
    exit;
}

http_response_code(400);
echo json_encode(["error" => "Invalid action."]);
?>