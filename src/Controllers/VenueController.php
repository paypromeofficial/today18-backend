<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Security;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class VenueController
{
    public function addOrUpdateItem(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $db = Database::getConnection();

        $itemId = isset($data['id']) ? (int) $data['id'] : 0;
        $venueId = (int) ($data['venue_id'] ?? 0);
        $category = Security::sanitize((string) ($data['category'] ?? 'General'));
        $name = Security::sanitize((string) ($data['item_name'] ?? ''));
        $unitType = (string) ($data['unit_type'] ?? 'fixed');
        $price = (float) ($data['price'] ?? 0);
        $isActive = isset($data['is_active']) ? (int) $data['is_active'] : 1;

        if ($itemId > 0) {
            $stmt = $db->prepare('UPDATE rate_card_items SET category=?, item_name=?, unit_type=?, price=?, is_active=? WHERE id=? AND venue_id=?');
            $stmt->execute([$category, $name, $unitType, $price, $isActive, $itemId, $venueId]);
            $msg = 'Item updated successfully.';
        } else {
            $stmt = $db->prepare('INSERT INTO rate_card_items (venue_id, category, item_name, unit_type, price, is_active) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$venueId, $category, $name, $unitType, $price, $isActive]);
            $msg = 'New item added successfully.';
        }

        $response->getBody()->write(json_encode(['message' => $msg]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function toggleItemStatus(Request $request, Response $response, array $args): Response
    {
        $itemId = (int) $args['id'];
        $data = (array) $request->getParsedBody();
        $isActive = ((int) ($data['is_active'] ?? 0)) === 1 ? 1 : 0;

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE rate_card_items SET is_active = ? WHERE id = ?');
        $stmt->execute([$isActive, $itemId]);

        $response->getBody()->write(json_encode(['message' => 'Item status updated.', 'is_active' => $isActive]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function uploadMedia(Request $request, Response $response): Response
    {
        $files = $request->getUploadedFiles();
        $data = (array) $request->getParsedBody();
        $venueId = (int) ($data['venue_id'] ?? 0);
        $source = (($data['upload_source'] ?? 'gallery') === 'live_camera') ? 'live_camera' : 'gallery';

        if (!isset($_FILES['media']) || !Security::validateMediaUpload($_FILES['media'])) {
            $response->getBody()->write(json_encode(['error' => 'Invalid media file. Only jpg, png, webp, mp4, webm allowed.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(422);
        }

        $ext = pathinfo($_FILES['media']['name'], PATHINFO_EXTENSION);
        $filename = uniqid('t18_', true) . '.' . strtolower($ext);
        $dest = __DIR__ . '/../../public/uploads/' . $filename;
        move_uploaded_file($_FILES['media']['tmp_name'], $dest);

        $mediaType = str_starts_with((string) $_FILES['media']['type'], 'video/') ? 'video' : 'photo';
        $db = Database::getConnection();
        $stmt = $db->prepare('INSERT INTO venue_media (venue_id, media_type, upload_source, file_path) VALUES (?, ?, ?, ?)');
        $stmt->execute([$venueId, $mediaType, $source, '/uploads/' . $filename]);

        $response->getBody()->write(json_encode(['message' => 'Media uploaded.', 'file_path' => '/uploads/' . $filename]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    }

    public function deleteMedia(Request $request, Response $response, array $args): Response
    {
        $mediaId = (int) $args['id'];
        $db = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM venue_media WHERE id = ?');
        $stmt->execute([$mediaId]);

        $response->getBody()->write(json_encode(['message' => 'Media deleted successfully.']));
        return $response->withHeader('Content-Type', 'application/json');
    }
}