<?php

namespace App\Domain\Notifications\Services;

use App\Domain\Auth\Models\DeviceToken;
use App\Domain\Notifications\Exceptions\InvalidDeviceTokenException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FcmPushSender implements PushSender
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function send(DeviceToken $device, string $title, string $body, array $data = []): ?string
    {
        $projectId = (string) config('notifications.fcm.project_id', '');
        $path = (string) config('notifications.fcm.service_account_path', '');

        if ($projectId === '' || $path === '' || ! is_file($path)) {
            throw new RuntimeException('fcm_not_configured');
        }

        $credentials = json_decode((string) file_get_contents($path), true);

        if (! is_array($credentials) || ! isset($credentials['client_email'], $credentials['private_key'])) {
            throw new RuntimeException('fcm_invalid_credentials');
        }

        $accessToken = $this->accessToken($credentials);

        $payload = [
            'message' => [
                'token' => $device->token,
                'notification' => [
                    'title' => mb_substr($title, 0, 60),
                    'body' => mb_substr($body, 0, 180),
                ],
                'data' => array_map(static fn ($value) => (string) $value, array_filter($data, static fn ($value) => $value !== null)),
                'android' => ['priority' => 'high'],
                'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
            ],
        ];

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->post('https://fcm.googleapis.com/v1/projects/'.$projectId.'/messages:send', $payload);

        if ($response->successful()) {
            return $response->json('name');
        }

        $status = (string) $response->json('error.details.0.errorCode', $response->json('error.status', ''));
        $message = (string) $response->json('error.message', 'fcm_send_failed');

        if (in_array($status, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true) || $response->status() === 404) {
            throw new InvalidDeviceTokenException($message);
        }

        throw new RuntimeException('fcm_send_failed: '.$message);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function accessToken(array $credentials): string
    {
        $tokenUri = (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '');
        $claims = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]) ?: '');
        $unsigned = $header.'.'.$claims;

        $signature = '';
        $signed = openssl_sign($unsigned, $signature, (string) $credentials['private_key'], OPENSSL_ALGO_SHA256);

        if (! $signed) {
            throw new RuntimeException('fcm_sign_failed');
        }

        $assertion = $unsigned.'.'.$this->base64Url($signature);

        $response = Http::asForm()->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('fcm_auth_failed');
        }

        return (string) $response->json('access_token');
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
