<?php

function fcmBase64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function getFcmAccessToken(string $serviceAccountPath): string
{
    if (!is_file($serviceAccountPath)) {
        throw new RuntimeException('File service account JSON tidak ditemukan: ' . $serviceAccountPath);
    }

    $json = json_decode((string) file_get_contents($serviceAccountPath), true);
    if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
        throw new RuntimeException('Format service account JSON tidak valid.');
    }

    $now = time();
    $header = fcmBase64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = fcmBase64UrlEncode((string) json_encode([
        'iss' => $json['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ]));

    $signingInput = $header . '.' . $claims;
    $signature = '';
    $signed = openssl_sign($signingInput, $signature, $json['private_key'], OPENSSL_ALGO_SHA256);
    if (!$signed) {
        throw new RuntimeException('Gagal menandatangani JWT dengan OpenSSL.');
    }

    $jwt = $signingInput . '.' . fcmBase64UrlEncode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        throw new RuntimeException('Gagal request OAuth2 token: ' . $curlErr);
    }

    $data = json_decode($response, true);
    if ($httpCode >= 400 || empty($data['access_token'])) {
        throw new RuntimeException('OAuth2 token ditolak (' . $httpCode . '): ' . $response);
    }

    return (string) $data['access_token'];
}

function sendPushNotificationToAllUsers(string $title, string $body, string $type = 'info'): array
{
    $projectId = 'pilah-in666';
    $serviceAccountDir = 'C:/xampp/secrets';
    $files = glob($serviceAccountDir . '/*.json') ?: [];
    $serviceAccountPath = $files[0] ?? '';

    try {
        $accessToken = getFcmAccessToken($serviceAccountPath);
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        $payload = [
            'message' => [
                'topic' => 'all_users',
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'data' => [
                    'type' => $type,
                    'route' => '/notifications',
                ],
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => [
                        'channel_id' => 'pilahin_reminders_channel',
                    ],
                ],
            ],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => (string) json_encode($payload),
            CURLOPT_TIMEOUT => 15,
        ]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            return [
                'success' => false,
                'message' => 'Gagal kirim ke FCM: ' . $curlErr,
            ];
        }

        if ($httpCode >= 400) {
            return [
                'success' => false,
                'message' => 'FCM HTTP ' . $httpCode . ': ' . $response,
            ];
        }

        return [
            'success' => true,
            'message' => 'Push notification terkirim ke topik all_users.',
        ];
    } catch (Throwable $e) {
        return [
            'success' => false,
            'message' => $e->getMessage(),
        ];
    }
}