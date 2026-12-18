<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Security;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AuthController
{
    public function verifyOtp(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $mobile = (string) ($data['mobile'] ?? '');
        $otp = (string) ($data['otp'] ?? '');

        if (!Security::isValidIndianMobile($mobile)) {
            return $this->json($response, ['error' => 'Enter a valid 10-digit Indian mobile number.'], 422);
        }

        $demoMode = ($_ENV['DEMO_OTP_MODE'] ?? 'false') === 'true';
        if (!$demoMode || $otp !== ($_ENV['DEMO_OTP_CODE'] ?? '123456')) {
            return $this->json($response, ['error' => 'Invalid OTP.'], 401);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT id, full_name, role, city FROM users WHERE mobile = ? LIMIT 1');
        $stmt->execute([$mobile]);
        $user = $stmt->fetch();

        if (!$user) {
            $insert = $db->prepare('INSERT INTO users (full_name, mobile, city, role) VALUES (?, ?, ?, ?)');
            $insert->execute(['Today18 User', $mobile, 'Hanumangarh', 'customer']);
            $userId = (int) $db->lastInsertId();
            $role = 'customer';
        } else {
            $userId = (int) $user['id'];
            $role = $user['role'];
        }

        $token = Security::generateJwt($userId, $role);
        return $this->json($response, [
            'message' => 'Login successful.',
            'token' => $token,
            'role' => $role
        ]);
    }

    public function loginWithUserId(Request $request, Response $response): Response
    {
        $data = (array) $request->getParsedBody();
        $userIdStr = Security::sanitize((string) ($data['user_id'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userIdStr]);
        $user = $stmt->fetch();

        if (!$user) {
            return $this->json($response, [
                'error' => 'Invalid login credentials. Attempt 1 failed — 2 attempts remaining.',
                'force_otp' => false
            ], 401);
        }

        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            return $this->json($response, [
                'error' => 'Password login is locked for 30 minutes. Please use Mobile OTP.',
                'force_otp' => true
            ], 429);
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) $user['failed_attempts'] + 1;
            if ($attempts >= 3) {
                $lockUntil = date('Y-m-d H:i:s', time() + 1800);
                $upd = $db->prepare('UPDATE users SET failed_attempts = 0, locked_until = ? WHERE id = ?');
                $upd->execute([$lockUntil, $user['id']]);
                return $this->json($response, [
                    'error' => 'Attempt 3 failed. Password login locked for 30 minutes. Switching to Mobile OTP.',
                    'force_otp' => true
                ], 429);
            }

            $remaining = 3 - $attempts;
            $upd = $db->prepare('UPDATE users SET failed_attempts = ? WHERE id = ?');
            $upd->execute([$attempts, $user['id']]);

            return $this->json($response, [
                'error' => "Invalid login credentials. Attempt {$attempts} failed — {$remaining} attempt(s) remaining.",
                'force_otp' => false
            ], 401);
        }

        $reset = $db->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
        $reset->execute([$user['id']]);

        $token = Security::generateJwt((int) $user['id'], $user['role']);
        return $this->json($response, ['message' => 'Login successful.', 'token' => $token, 'role' => $user['role']]);
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}