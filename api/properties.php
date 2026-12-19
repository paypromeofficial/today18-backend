<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $type = trim($_GET['type'] ?? 'all');
    $q = trim($_GET['q'] ?? '');
    $includeAll = isset($_GET['all']) && $_GET['all'] === '1'; // Admin/Vendor ke liye

    $sql = "SELECT * FROM properties WHERE 1=1";
    $params = [];

    if (!$includeAll) {
        $sql .= " AND is_approved_on_home = 1";
    }
    if ($type !== 'all' && $type !== '') {
        $sql .= " AND type = ?";
        $params[] = $type;
    }
    if ($q !== '') {
        $sql .= " AND (city LIKE ? OR pincode LIKE ? OR address LIKE ? OR name LIKE ?)";
        $like = "%$q%";
        array_push($params, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY is_featured DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $props = $stmt->fetchAll();

    foreach ($props as &$p) {
        $p['facilities'] = $p['facilities_json'] ? json_decode($p['facilities_json'], true) : [];
        $p['discountPct'] = (int)$p['discount_pct'];
        $p['mrp'] = (int)$p['mrp'];
        $p['totalRooms'] = (int)$p['total_rooms'];
        $p['bookedRooms'] = (int)$p['booked_rooms'];
        $p['isApprovedOnHome'] = (bool)$p['is_approved_on_home'];
        $p['isFeatured'] = (bool)$p['is_featured'];

        $sm = $pdo->prepare("SELECT id, category, name, price FROM services_menus WHERE property_id = ?");
        $sm->execute([$p['id']]);
        $items = $sm->fetchAll();
        $p['vegMenu'] = array_values(array_filter($items, fn($i) => $i['category'] === 'veg_menu'));
        $p['nonVegMenu'] = array_values(array_filter($items, fn($i) => $i['category'] === 'nonveg_menu'));
        $p['addons'] = array_values(array_filter($items, fn($i) => $i['category'] === 'addon'));

        $sl = $pdo->prepare("SELECT id, slot_date AS date, start_time, end_time, status, note FROM booked_slots WHERE property_id = ? ORDER BY slot_date ASC, start_time ASC");
        $sl->execute([$p['id']]);
        $p['slots'] = $sl->fetchAll();
    }

    echo json_encode(['status' => 'ok', 'data' => $props]);
    exit;
}

if ($method === 'POST') {
    $d = getJsonBody();
    $stmt = $pdo->prepare("INSERT INTO properties (owner_name, owner_phone, mode, type, name, city, pincode, address, image_url, mrp, discount_pct, total_rooms, booked_rooms, hall_area, capacity, parking, facilities_json, plan_type, is_approved_on_home, is_featured) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0)");
    $stmt->execute([
        $d['owner_name'] ?? 'Owner',
        $d['owner_phone'] ?? '',
        $d['mode'] ?? 'room',
        $d['type'] ?? 'Hotel Room',
        $d['name'] ?? '',
        $d['city'] ?? '',
        $d['pincode'] ?? '',
        $d['address'] ?? '',
        $d['image_url'] ?? '',
        (int)($d['mrp'] ?? 0),
        (int)($d['discount_pct'] ?? 0),
        (int)($d['total_rooms'] ?? 0),
        (int)($d['booked_rooms'] ?? 0),
        $d['hall_area'] ?? '',
        (int)($d['capacity'] ?? 0),
        $d['parking'] ?? '',
        json_encode($d['facilities'] ?? []),
        $d['plan_type'] ?? 'free'
    ]);
    echo json_encode(['status' => 'ok', 'id' => $pdo->lastInsertId()]);
    exit;
}