<?php
declare(strict_types=1);

namespace App\Services;

class NotificationService
{
    public static function sendFcm(array $tokens, string $title, string $body): array
    {
        if (empty($tokens)) {
            return ['sent' => 0, 'status' => 'no_tokens'];
        }

        $serverKey = $_ENV['FCM_SERVER_KEY'] ?? '';
        if ($serverKey === '' || $serverKey === 'YOUR_FIREBASE_FCM_SERVER_KEY') {
            return ['sent' => count($tokens), 'status' => 'demo_mode'];
        }

        $payload = [
            'registration_ids' => $tokens,
            'notification' => [
                'title' => $title,
                'body' => $body,
                'sound' => 'default'
            ]
        ];

        $ch = curl_init('https://fcm.googleapis.com/fcm/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: key=' . $serverKey,
                'Content-Type: application/json'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 10
        ]);

        $result = curl_exec($ch);
        curl_close($ch);

        return ['sent' => count($tokens), 'response' => $result];
    }

    public static function sendEmailOtp(string $email, string $otp): bool
    {
        $subject = 'Today18.com Login OTP';
        $message = "Your Today18.com verification OTP is: {$otp}\nDo not share this code with anyone.";
        $headers = 'From: no-reply@today18.com' . "\r\n";

        // Demo mode avoids mail() failure on local Windows machines
        if (($_ENV['DEMO_OTP_MODE'] ?? 'true') === 'true') {
            return true;
        }

        return mail($email, $subject, $message, $headers);
    }
}