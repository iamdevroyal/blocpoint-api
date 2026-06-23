<?php

namespace App\Modules\Notification\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Push notification service via Firebase Cloud Messaging (FCM HTTP v1 API).
 */
class PushService
{
    private string $projectId;
    private string $serviceAccountKey;

    public function __construct()
    {
        $this->projectId         = config('services.fcm.project_id', '');
        $this->serviceAccountKey = config('services.fcm.service_account_key', '');
    }

    /**
     * Send a push notification to a device token.
     *
     * @param  string      $deviceToken  FCM device token
     * @param  string      $title        Notification title
     * @param  string      $body         Notification body
     * @param  array       $data         Custom key-value payload
     * @return array       ['success' => bool, 'message_id' => string|null]
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): array
    {
        if (empty($this->projectId)) {
            Log::info('FCM (dev mode)', ['token' => substr($deviceToken, 0, 12) . '...', 'title' => $title]);
            return ['success' => true, 'message_id' => 'FCM-DEV-' . uniqid()];
        }

        try {
            $response = Http::withToken($this->getAccessToken())
                ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send", [
                    'message' => [
                        'token'        => $deviceToken,
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'data' => $data,
                    ],
                ]);

            return [
                'success'    => $response->successful(),
                'message_id' => $response->json('name'),
            ];
        } catch (\Exception $e) {
            Log::error('FCM error', ['error' => $e->getMessage()]);
            return ['success' => false, 'message_id' => null];
        }
    }

    /**
     * Get an OAuth2 access token for FCM (placeholder — requires Google OAuth2 flow).
     *
     * @return string
     */
    private function getAccessToken(): string
    {
        // In production, implement Google OAuth2 service account token exchange.
        // For now, return the service account key as a static bearer token.
        return $this->serviceAccountKey;
    }
}
