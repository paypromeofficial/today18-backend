<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Security;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AdminController
{
    public function savePriceRule(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $db = Database::getConnection();

        $adminId = (int) ($data['admin_id'] ?? 1);
        $ruleType = (string) $data['rule_type'];
        $amount = (float) $data['amount_value'];
        $maxCap = isset($data['max_cap']) ? (float) $data['max_cap'] : null;
        $start = (string) $data['start_date'];
        $end = (string) $data['end_date'];

        $stmt = $db->prepare('INSERT INTO price_rules (rule_type, amount_value, max_cap, start_date, end_date, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$ruleType, $amount, $maxCap, $start, $end, $adminId]);

        $log = $db->prepare('INSERT INTO audit_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
        $log->execute([
            $adminId,
            'PRICE_RULE_UPDATED',
            "Type: {$ruleType}, Value: {$amount}, Cap: {$maxCap}, Dates: {$start} to {$end}",
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
        ]);

        $response->getBody()->write(json_encode(['message' => 'Price rule scheduled and logged.']));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function setHeroAdOverride(Request $request, Response $response, array $args): Response
    {
        $adId = (int) $args['id'];
        $data = (array) $request->getParsedBody();
        $isFree = ((int) ($data['is_free_override'] ?? 0)) === 1 ? 1 : 0;
        $charge = $isFree ? 0.00 : (float) ($data['ad_charge_amount'] ?? 0);
        $approved = ((int) ($data['is_admin_approved'] ?? 1)) === 1 ? 1 : 0;
        $start = (string) ($data['start_date'] ?? date('Y-m-d'));
        $end = (string) ($data['end_date'] ?? date('Y-m-d', strtotime('+30 days')));

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE hero_ads SET is_free_override=?, ad_charge_amount=?, is_admin_approved=?, start_date=?, end_date=? WHERE id=?');
        $stmt->execute([$isFree, $charge, $approved, $start, $end, $adId]);

        $response->getBody()->write(json_encode(['message' => 'Hero Ad updated by Admin.']));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function setVenueFeaturedOverride(Request $request, Response $response, array $args): Response
    {
        $venueId = (int) $args['id'];
        $data = (array) $request->getParsedBody();
        $isFeatured = ((int) ($data['is_featured'] ?? 1)) === 1 ? 1 : 0;
        $isFree = ((int) ($data['featured_is_free_override'] ?? 0)) === 1 ? 1 : 0;
        $charge = $isFree ? 0.00 : (float) ($data['featured_charge_amount'] ?? 0);
        $start = (string) ($data['featured_start_date'] ?? date('Y-m-d'));
        $end = (string) ($data['featured_end_date'] ?? date('Y-m-d', strtotime('+30 days')));
        $approved = ((int) ($data['is_admin_approved'] ?? 1)) === 1 ? 1 : 0;

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE venues SET is_featured=?, featured_is_free_override=?, featured_charge_amount=?, featured_start_date=?, featured_end_date=?, is_admin_approved=? WHERE id=?');
        $stmt->execute([$isFeatured, $isFree, $charge, $start, $end, $approved, $venueId]);

        $response->getBody()->write(json_encode(['message' => 'Venue Featured/Approval updated by Admin.']));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function sendCityBroadcast(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $city = Security::sanitize((string) ($data['city'] ?? ''));
        $title = Security::sanitize((string) ($data['title'] ?? ''));
        $body = Security::sanitize((string) ($data['body'] ?? ''));

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT fcm_token FROM users WHERE city = ? AND fcm_token IS NOT NULL');
        $stmt->execute([$city]);
        $tokens = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $response->getBody()->write(json_encode([
            'message' => "Broadcast queued for {$city}.",
            'recipients' => count($tokens),
            'title' => $title,
            'body' => $body
        ]));
        return $response->withHeader('Content-Type', 'application/json');
    }
}