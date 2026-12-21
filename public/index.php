<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\QuotationController;
use App\Controllers\VenueController;
use App\Database;
use Dotenv\Dotenv;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->load();

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->add(new \App\Middleware\CorsMiddleware());

// Auth Routes
$app->post('/api/auth/otp-verify', [AuthController::class, 'verifyOtp']);
$app->post('/api/auth/login-userid', [AuthController::class, 'loginWithUserId']);

// Venue Rate Card & Media Routes
$app->post('/api/venue/item', [VenueController::class, 'addOrUpdateItem']);
$app->patch('/api/venue/item/{id}/toggle', [VenueController::class, 'toggleItemStatus']);
$app->post('/api/venue/media', [VenueController::class, 'uploadMedia']);
$app->delete('/api/venue/media/{id}', [VenueController::class, 'deleteMedia']);

// Quotations & Payment Ledger Routes
$app->post('/api/quotations', [QuotationController::class, 'createQuotation']);
$app->post('/api/quotations/payment', [QuotationController::class, 'submitPayment']);

// Existing Admin Power Routes
$app->post('/api/admin/price-rules', [AdminController::class, 'savePriceRule']);
$app->patch('/api/admin/hero-ads/{id}', [AdminController::class, 'setHeroAdOverride']);
$app->patch('/api/admin/venues/{id}/featured', [AdminController::class, 'setVenueFeaturedOverride']);
$app->post('/api/admin/broadcast', [AdminController::class, 'sendCityBroadcast']);

// 1. Admin Dashboard Summary Stats
$app->get('/api/admin/stats', function ($request, $response) {
    $db = Database::getConnection();
    $stats = [
        'total_users' => 0,
        'total_partners' => 0,
        'total_properties' => 0,
        'approved_properties' => 0,
    ];
    try {
        $stats['total_users'] = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $stats['total_partners'] = (int) $db->query("SELECT COUNT(*) FROM users WHERE role != 'customer'")->fetchColumn();
    } catch (\Throwable $e) {}
    try {
        $stats['total_properties'] = (int) $db->query("SELECT COUNT(*) FROM properties")->fetchColumn();
        $stats['approved_properties'] = (int) $db->query("SELECT COUNT(*) FROM properties WHERE is_approved_on_home = 1")->fetchColumn();
    } catch (\Throwable $e) {}

    $response->getBody()->write(json_encode(['status' => 'ok', 'data' => $stats]));
    return $response->withHeader('Content-Type', 'application/json');
});

// 2. All Properties List
$app->get('/api/properties', function ($request, $response) {
    $db = Database::getConnection();
    $stmt = $db->query("SELECT * FROM properties ORDER BY id DESC");
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $data = array_map(function ($p) {
        return [
            'id' => $p['id'],
            'name' => $p['name'] ?? '',
            'type' => $p['type'] ?? '',
            'city' => $p['city'] ?? '',
            'pincode' => $p['pincode'] ?? '',
            'plan_type' => $p['plan_type'] ?? 'free',
            'commission_type' => $p['commission_type'] ?? 'percent',
            'commission_value' => $p['commission_value'] ?? 10,
            'isApprovedOnHome' => !empty($p['is_approved_on_home']),
            'isFeatured' => !empty($p['is_featured']),
        ];
    }, $rows);

    $response->getBody()->write(json_encode(['status' => 'ok', 'data' => $data]));
    return $response->withHeader('Content-Type', 'application/json');
});

// 3. Save Property Approval / Commission
$app->post('/api/admin', function ($request, $response) {
    $d = (array) $request->getParsedBody();
    $pid = (int)($d['property_id'] ?? 0);
    $approved = !empty($d['is_approved_on_home']) ? 1 : 0;
    $featured = !empty($d['is_featured']) ? 1 : 0;
    $plan = ($d['plan_type'] ?? 'free') === 'paid' ? 'paid' : 'free';
    $commType = ($d['commission_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
    $commValue = max(0, (float)($d['commission_value'] ?? 10));

    $db = Database::getConnection();
    $stmt = $db->prepare("
        UPDATE properties 
        SET is_approved_on_home = ?, is_featured = ?, plan_type = ?, commission_type = ?, commission_value = ? 
        WHERE id = ?
    ");
    $stmt->execute([$approved, $featured, $plan, $commType, $commValue, $pid]);

    $response->getBody()->write(json_encode([
        'status' => 'ok',
        'message' => 'Property settings updated successfully'
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});

// 4. All Users List
$app->get('/api/admin/users', function ($request, $response) {
    $db = Database::getConnection();
    $stmt = $db->query("SELECT id, full_name, mobile, user_id, city, role, created_at FROM users ORDER BY id DESC");
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $response->getBody()->write(json_encode(['status' => 'ok', 'data' => $rows]));
    return $response->withHeader('Content-Type', 'application/json');
});

// 5. Update User Role
$app->post('/api/admin/users/role', function ($request, $response) {
    $d = (array) $request->getParsedBody();
    $id = (int)($d['id'] ?? 0);
    $role = trim((string)($d['role'] ?? 'customer'));

    $db = Database::getConnection();
    $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->execute([$role, $id]);

    $response->getBody()->write(json_encode(['status' => 'ok', 'message' => 'User role updated']));
    return $response->withHeader('Content-Type', 'application/json');
});

// 6. All Partners / Vendors List (non-customer roles)
$app->get('/api/admin/partners', function ($request, $response) {
    $db = Database::getConnection();
    $stmt = $db->query("SELECT id, full_name, mobile, user_id, city, role, created_at FROM users WHERE role != 'customer' ORDER BY id DESC");
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $response->getBody()->write(json_encode(['status' => 'ok', 'data' => $rows]));
    return $response->withHeader('Content-Type', 'application/json');
});
// --- ADS & CHARGES ADMIN ROUTES ---
$adsFile = __DIR__ . '/ads_data.json';

$app->get('/api/admin/ads', function ($request, $response) use ($adsFile) {
    $ads = file_exists($adsFile) ? json_decode(file_get_contents($adsFile), true) : [];
    $response->getBody()->write(json_encode(is_array($ads) ? $ads : []));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/admin/ads', function ($request, $response) use ($adsFile) {
    $data = json_decode((string)$request->getBody(), true) ?: [];
    $ads = file_exists($adsFile) ? json_decode(file_get_contents($adsFile), true) : [];
    if (!is_array($ads)) $ads = [];
    $data['id'] = $data['id'] ?? time();
    $data['status'] = $data['status'] ?? 'pending';
    array_unshift($ads, $data);
    file_put_contents($adsFile, json_encode($ads, JSON_PRETTY_PRINT));
    $response->getBody()->write(json_encode(['ok' => true, 'ad' => $data]));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/admin/ads/{id}', function ($request, $response, $args) use ($adsFile) {
    $id = (string)$args['id'];
    $data = json_decode((string)$request->getBody(), true) ?: [];
    $ads = file_exists($adsFile) ? json_decode(file_get_contents($adsFile), true) : [];
    foreach ($ads as &$ad) {
        if ((string)($ad['id'] ?? '') === $id) {
            if (isset($data['status'])) $ad['status'] = $data['status'];
            if (isset($data['charge'])) $ad['charge'] = $data['charge'];
            if (isset($data['payment_status'])) $ad['payment_status'] = $data['payment_status'];
        }
    }
    file_put_contents($adsFile, json_encode($ads, JSON_PRETTY_PRINT));
    $response->getBody()->write(json_encode(['ok' => true]));
    return $response->withHeader('Content-Type', 'application/json');
});

// --- DISTRICT COORDINATORS ROUTES ---
$dcFile = __DIR__ . '/coordinators_data.json';

$app->get('/api/admin/coordinators', function ($request, $response) use ($dcFile) {
    $rows = file_exists($dcFile) ? json_decode(file_get_contents($dcFile), true) : [];
    $response->getBody()->write(json_encode(is_array($rows) ? $rows : []));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/admin/coordinators', function ($request, $response) use ($dcFile) {
    $data = json_decode((string)$request->getBody(), true) ?: [];
    $rows = file_exists($dcFile) ? json_decode(file_get_contents($dcFile), true) : [];
    if (!is_array($rows)) $rows = [];
    $data['id'] = $data['id'] ?? time();
    $data['ref_code'] = $data['ref_code'] ?? ('DC' . rand(1000, 9999));
    $data['status'] = $data['status'] ?? 'active';
    array_unshift($rows, $data);
    file_put_contents($dcFile, json_encode($rows, JSON_PRETTY_PRINT));
    $response->getBody()->write(json_encode(['ok' => true, 'coordinator' => $data]));
    return $response->withHeader('Content-Type', 'application/json');
});

// Coordinator Login Route
$app->post('/api/coordinator/login', function ($request, $response) use ($dcFile) {
    $data = json_decode((string)$request->getBody(), true) ?: [];
    $contact = trim((string)($data['contact'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $rows = file_exists($dcFile) ? json_decode(file_get_contents($dcFile), true) : [];
    foreach ((is_array($rows) ? $rows : []) as $c) {
        if (strcasecmp(trim((string)($c['contact'] ?? '')), $contact) === 0 && (string)($c['password'] ?? '') === $password) {
            unset($c['password']);
            $response->getBody()->write(json_encode(['ok' => true, 'coordinator' => $c]));
            return $response->withHeader('Content-Type', 'application/json');
        }
    }
    $response->getBody()->write(json_encode(['ok' => false, 'message' => 'Invalid credentials']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();