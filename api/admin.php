<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$d = getJsonBody();
$pid = (int)($d['property_id'] ?? 0);
$approved = !empty($d['is_approved_on_home']) ? 1 : 0;
$featured = !empty($d['is_featured']) ? 1 : 0;
$plan = ($d['plan_type'] ?? 'free') === 'paid' ? 'paid' : 'free';

// Commission controls (Admin kisi ko bhi kam/zyada ya 0% kar sakta hai)
$commType = ($d['commission_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
$commValue = max(0, (float)($d['commission_value'] ?? 10));

$stmt = $pdo->prepare("
    UPDATE properties 
    SET is_approved_on_home = ?, 
        is_featured = ?, 
        plan_type = ?, 
        commission_type = ?, 
        commission_value = ? 
    WHERE id = ?
");
$stmt->execute([$approved, $featured, $plan, $commType, $commValue, $pid]);

echo json_encode([
    'status' => 'ok',
    'message' => 'Approval & commission settings updated successfully'
]);