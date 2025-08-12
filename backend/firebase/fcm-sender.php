<?php
/**
 * JeepNi Firebase Cloud Messaging Sender
 * Uses Firebase Admin SDK for secure push notification sending
 */

class FCMSender {
    private $serviceAccountPath;
    private $accessToken;
    private $projectId;

    public function __construct() {
        $this->serviceAccountPath = __DIR__ . '/../../attached_assets/jeepni-6b6fb-firebase-adminsdk-fbsvc-dfceaa5ad5_1754637525466.json';
        $this->projectId = 'jeepni-6b6fb';
        
        if (!file_exists($this->serviceAccountPath)) {
            throw new Exception('Firebase service account file not found');
        }
    }

    /**
     * Get OAuth 2.0 access token for FCM v1 API
     */
    private function getAccessToken() {
        if ($this->accessToken) {
            return $this->accessToken;
        }

        $serviceAccount = json_decode(file_get_contents($this->serviceAccountPath), true);
        
        // Create JWT token
        $header = json_encode(['typ' => 'JWT', 'alg' => 'RS256']);
        $now = time();
        $payload = json_encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600
        ]);

        $headerEncoded = $this->base64UrlEncode($header);
        $payloadEncoded = $this->base64UrlEncode($payload);
        $signature = '';

        openssl_sign(
            $headerEncoded . '.' . $payloadEncoded,
            $signature,
            $serviceAccount['private_key'],
            'sha256WithRSAEncryption'
        );

        $jwt = $headerEncoded . '.' . $payloadEncoded . '.' . $this->base64UrlEncode($signature);

        // Exchange JWT for access token
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://oauth2.googleapis.com/token',
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt
            ])
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception("Failed to get access token: $response");
        }

        $tokenData = json_decode($response, true);
        $this->accessToken = $tokenData['access_token'];
        
        return $this->accessToken;
    }

    /**
     * Send FCM notification using v1 API
     */
    public function sendNotification($fcmTokens, $title, $message, $data = []) {
        if (empty($fcmTokens)) {
            return ['success' => false, 'error' => 'No FCM tokens provided'];
        }

        $accessToken = $this->getAccessToken();
        $successCount = 0;
        $failures = [];

        // Send to each token individually (FCM v1 API requirement)
        foreach ($fcmTokens as $token) {
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body' => $message,
                        'image' => 'https://jeepni.replit.app/assets/images/jeepni-icon.png'
                    ],
                    'data' => array_merge([
                        'type' => 'jeepni_notification',
                        'timestamp' => (string)time(),
                        'click_action' => 'FLUTTER_NOTIFICATION_CLICK'
                    ], $data),
                    'webpush' => [
                        'headers' => [
                            'TTL' => '300'
                        ],
                        'notification' => [
                            'title' => $title,
                            'body' => $message,
                            'icon' => '/assets/images/jeepni-icon.png',
                            'badge' => '/assets/images/jeepni-badge.png',
                            'tag' => $data['type'] ?? 'jeepni',
                            'requireInteraction' => isset($data['persistent']) && $data['persistent'] === 'true'
                        ],
                        'fcm_options' => [
                            'link' => $this->getNotificationLink($data)
                        ]
                    ]
                ]
            ];

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send",
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json'
                ],
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_TIMEOUT => 30
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200) {
                $successCount++;
            } else {
                $failures[] = [
                    'token' => substr($token, 0, 20) . '...',
                    'error' => $response,
                    'http_code' => $httpCode
                ];
            }
        }

        return [
            'success' => $successCount > 0,
            'total_tokens' => count($fcmTokens),
            'success_count' => $successCount,
            'failure_count' => count($failures),
            'failures' => $failures
        ];
    }

    /**
     * Send notification to topic (for broadcasting)
     */
    public function sendToTopic($topic, $title, $message, $data = []) {
        $accessToken = $this->getAccessToken();

        $payload = [
            'message' => [
                'topic' => $topic,
                'notification' => [
                    'title' => $title,
                    'body' => $message
                ],
                'data' => array_merge([
                    'type' => 'jeepni_notification',
                    'timestamp' => (string)time()
                ], $data)
            ]
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send",
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'success' => $httpCode === 200,
            'response' => json_decode($response, true),
            'http_code' => $httpCode
        ];
    }

    private function getNotificationLink($data) {
        $baseUrl = 'https://jeepni.replit.app';
        
        switch ($data['type'] ?? '') {
            case 'capacity_alert':
                return $baseUrl . '/secure-passenger-dashboard.html';
            case 'prediction_alert':
                return $baseUrl . '/secure-driver-dashboard.html';
            case 'trip_update':
                return $baseUrl . '/secure-driver-dashboard.html';
            default:
                return $baseUrl;
        }
    }

    private function base64UrlEncode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
?>