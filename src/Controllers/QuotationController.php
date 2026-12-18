<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class QuotationController
{
    public function createQuotation(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $db = Database::getConnection();

        $venueId = (int) ($data['venue_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 0);
        $eventDate = (string) ($data['event_date'] ?? '');
        $slot = (string) ($data['slot'] ?? 'full_day');
        $guests = (int) ($data['guests_count'] ?? 0);
        $itemsJson = json_encode($data['selected_items'] ?? []);
        $estimatedTotal = (float) ($data['estimated_total'] ?? 0);

        $cal = $db->prepare('SELECT status FROM venue_calendar WHERE venue_id = ? AND event_date = ? AND slot = ? LIMIT 1');
        $cal->execute([$venueId, $eventDate, $slot]);
        $slotStatus = $cal->fetchColumn();

        if ($slotStatus === 'booked') {
            $response->getBody()->write(json_encode(['error' => 'Selected date/slot is already booked. Quotation blocked.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(409);
        }

        // Rate Lock: lock active commission rule at quotation creation time
        $rule = $db->prepare('SELECT rule_type, amount_value, max_cap FROM price_rules WHERE is_active = 1 AND ? BETWEEN start_date AND end_date ORDER BY id DESC LIMIT 1');
        $rule->execute([date('Y-m-d')]);
        $activeRule = $rule->fetch();

        $lockedCommission = 0.00;
        if ($activeRule) {
            if ($activeRule['rule_type'] === 'commission_flat') {
                $lockedCommission = (float) $activeRule['amount_value'];
            } elseif ($activeRule['rule_type'] === 'commission_percent') {
                $calc = $estimatedTotal * ((float) $activeRule['amount_value'] / 100);
                $lockedCommission = ($activeRule['max_cap'] !== null) ? min($calc, (float) $activeRule['max_cap']) : $calc;
            }
        }

        $stmt = $db->prepare('INSERT INTO quotations (user_id, venue_id, event_date, slot, guests_count, selected_items_json, estimated_total, locked_commission_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $venueId, $eventDate, $slot, $guests, $itemsJson, $estimatedTotal, $lockedCommission]);

        $response->getBody()->write(json_encode([
            'message' => 'Quotation sent successfully.',
            'quotation_id' => (int) $db->lastInsertId(),
            'locked_commission' => $lockedCommission,
            'warning' => ($slotStatus === 'tentative') ? 'Inquiry is currently in progress for this date.' : null
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    }

    public function submitPayment(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $db = Database::getConnection();

        $stmt = $db->prepare('INSERT INTO payment_ledger (quotation_id, paid_by, amount, utr_number, verification_status) VALUES (?, ?, ?, ?, ?)');
        $status = (($data['paid_by'] ?? 'customer') === 'vendor_entry') ? 'verified' : 'pending';
        $stmt->execute([
            (int) $data['quotation_id'],
            (string) $data['paid_by'],
            (float) $data['amount'],
            (string) $data['utr_number'],
            $status
        ]);

        $response->getBody()->write(json_encode(['message' => 'Payment recorded.', 'status' => $status]));
        return $response->withHeader('Content-Type', 'application/json');
    }
}