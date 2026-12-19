<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $pid = (int)($_GET['property_id'] ?? 0);
    if ($pid > 0) {
        $stmt = $pdo->prepare("SELECT b.*, p.name AS property_name FROM bookings_quotes b JOIN properties p ON p.id=b.property_id WHERE b.property_id=? ORDER BY b.id DESC");
        $stmt->execute([$pid]);
    } else {
        $stmt = $pdo->query("SELECT b.*, p.name AS property_name FROM bookings_quotes b JOIN properties p ON p.id=b.property_id ORDER BY b.id DESC");
    }
    echo json_encode(['status' => 'ok', 'data' => $stmt->fetchAll()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = getJsonBody();
    $pid = (int)($d['property_id'] ?? 0);
    $mode = $d['mode'] ?? 'room';

    if ($mode === 'venue') {
        // Time-slot overlap check
        $date = $d['event_date'] ?? '';
        $start = $d['start_time'] ?? '';
        $end = $d['end_time'] ?? '';
        $chk = $pdo->prepare("SELECT id FROM booked_slots WHERE property_id=? AND slot_date=? AND NOT (end_time <= ? OR start_time >= ?)");
        $chk->execute([$pid, $date, $start, $end]);
        if ($chk->fetch()) {
            http_response_code(409);
            echo json_encode(['error' => 'Selected time-slot is already booked. Please choose another time or date.']);
            exit;
        }
    }

    if ($mode === 'room') {
        // Available room check
        $rooms = max(1, (int)($d['rooms_count'] ?? 1));
        $pStmt = $pdo->prepare("SELECT total_rooms, booked_rooms FROM properties WHERE id=?");
        $pStmt->execute([$pid]);
        $prop = $pStmt->fetch();
        if (!$prop || ($prop['total_rooms'] - $prop['booked_rooms']) < $rooms) {
            http_response_code(409);
            echo json_encode(['error' => 'Not enough rooms available.']);
            exit;
        }
        $pdo->prepare("UPDATE properties SET booked_rooms = booked_rooms + ? WHERE id=?")->execute([$rooms, $pid]);
    }

    // Property ka current commission setting database se nikalein
    $cStmt = $pdo->prepare("SELECT commission_type, commission_value FROM properties WHERE id = ?");
    $cStmt->execute([$pid]);
    $commSetting = $cStmt->fetch();

    $estimatedTotal = max(0, (int)($d['estimated_total'] ?? 0));
    $commType = $commSetting['commission_type'] ?? 'percent';
    $commVal = (float)($commSetting['commission_value'] ?? 10);

    // Admin Commission & Vendor Payout calculate karein
    if ($commType === 'fixed') {
        $adminCommission = (int)min($estimatedTotal, round($commVal));
    } else {
        $adminCommission = (int)round($estimatedTotal * ($commVal / 100));
    }
    $vendorPayout = max(0, $estimatedTotal - $adminCommission);

    $ins = $pdo->prepare("INSERT INTO bookings_quotes (property_id, mode, customer_phone, check_in, check_out, rooms_count, adults, children, event_date, start_time, end_time, guests, selected_menu, selected_addons_json, custom_requirement, estimated_total, admin_commission, vendor_payout) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $ins->execute([
        $pid,
        $mode,
        $d['customer_phone'] ?? '',
        $d['check_in'] ?? null,
        $d['check_out'] ?? null,
        (int)($d['rooms_count'] ?? 0),
        (int)($d['adults'] ?? 0),
        (int)($d['children'] ?? 0),
        $d['event_date'] ?? null,
        $d['start_time'] ?? null,
        $d['end_time'] ?? null,
        (int)($d['guests'] ?? 0),
        $d['selected_menu'] ?? '',
        json_encode($d['selected_addons'] ?? []),
        $d['custom_requirement'] ?? '',
        $estimatedTotal,
        $adminCommission,
        $vendorPayout
    ]);

    echo json_encode([
        'status' => 'ok',
        'booking_id' => $pdo->lastInsertId(),
        'admin_commission' => $adminCommission,
        'vendor_payout' => $vendorPayout
    ]);
    exit;
}