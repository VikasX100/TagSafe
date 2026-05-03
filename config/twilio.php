<?php
declare(strict_types=1);

if (!function_exists('twilioGetConfig')) {
    function twilioReadConfigValue(string $key, array $localOverrides = []): string
    {
        $value = getenv($key);
        if ($value !== false && trim((string) $value) !== '') {
            return trim((string) $value);
        }

        $serverValue = $_SERVER[$key] ?? '';
        if (is_string($serverValue) && trim($serverValue) !== '') {
            return trim($serverValue);
        }

        $envValue = $_ENV[$key] ?? '';
        if (is_string($envValue) && trim($envValue) !== '') {
            return trim($envValue);
        }

        $map = [
            'TWILIO_ACCOUNT_SID' => 'account_sid',
            'TWILIO_AUTH_TOKEN' => 'auth_token',
            'TWILIO_PHONE_NUMBER' => 'phone_number',
        ];

        $localKey = $map[$key] ?? '';
        if ($localKey !== '' && isset($localOverrides[$localKey])) {
            return trim((string) $localOverrides[$localKey]);
        }

        return '';
    }

    function twilioGetConfig(): array
    {
        $localOverrides = [];
        $localFile = __DIR__ . '/twilio.local.php';
        if (is_file($localFile)) {
            $loaded = require $localFile;
            if (is_array($loaded)) {
                $localOverrides = $loaded;
            }
        }

        return [
            'account_sid' => twilioReadConfigValue('TWILIO_ACCOUNT_SID', $localOverrides),
            'auth_token' => twilioReadConfigValue('TWILIO_AUTH_TOKEN', $localOverrides),
            'phone_number' => twilioReadConfigValue('TWILIO_PHONE_NUMBER', $localOverrides),
        ];
    }
}

if (!function_exists('normalizePhoneNumber')) {
    function normalizePhoneNumber(string $phone): ?string
    {
        $phone = trim($phone);
        if ($phone === '') {
            return null;
        }

        $phone = preg_replace('/[\s\-\(\)\.]/', '', $phone) ?? '';
        if (strpos($phone, '00') === 0) {
            $phone = '+' . substr($phone, 2);
        }

        if ($phone !== '' && $phone[0] !== '+') {
            $phone = '+' . $phone;
        }

        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $phone)) {
            return null;
        }

        return $phone;
    }
}

if (!function_exists('twilioIsConfigured')) {
    function twilioIsConfigured(array $config): bool
    {
        if (!isset($config['account_sid'], $config['auth_token'], $config['phone_number'])) {
            return false;
        }

        if (!preg_match('/^AC[a-zA-Z0-9]{32}$/', (string) $config['account_sid'])) {
            return false;
        }

        if (strlen((string) $config['auth_token']) < 16) {
            return false;
        }

        return normalizePhoneNumber((string) $config['phone_number']) !== null;
    }
}

if (!function_exists('appBaseUrl')) {
    function appBaseUrl(): string
    {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $dir = str_replace('\\', '/', dirname($scriptName));
        $dir = rtrim($dir, '/');
        if ($dir === '.' || $dir === '/') {
            $dir = '';
        }

        return $scheme . '://' . $host . $dir;
    }
}

if (!function_exists('mapTwilioCallStatus')) {
    function mapTwilioCallStatus(string $twilioStatus): string
    {
        $status = strtolower(trim($twilioStatus));

        return match ($status) {
            'queued' => 'queued',
            'initiated' => 'initiated',
            'ringing' => 'ringing',
            'in-progress' => 'in-progress',
            'completed' => 'completed',
            'busy' => 'busy',
            'no-answer' => 'no-answer',
            'failed' => 'failed',
            'canceled' => 'canceled',
            default => 'failed',
        };
    }
}

if (!function_exists('isFinalCallStatus')) {
    function isFinalCallStatus(string $status): bool
    {
        return in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true);
    }
}

if (!function_exists('twilioPostForm')) {
    function twilioPostForm(string $url, string $accountSid, string $authToken, array $formData): array
    {
        $body = http_build_query($formData, '', '&', PHP_QUERY_RFC3986);
        $authorization = 'Basic ' . base64_encode($accountSid . ':' . $authToken);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return [
                    'ok' => false,
                    'status_code' => 0,
                    'body' => '',
                    'error' => 'Unable to initialize curl.',
                ];
            }

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $authorization,
                    'Content-Type: application/x-www-form-urlencoded',
                ],
                CURLOPT_POSTFIELDS => $body,
            ]);

            $responseBody = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($responseBody === false) {
                return [
                    'ok' => false,
                    'status_code' => $httpCode,
                    'body' => '',
                    'error' => $curlErr !== '' ? $curlErr : 'Twilio request failed.',
                ];
            }

            return [
                'ok' => $httpCode >= 200 && $httpCode < 300,
                'status_code' => $httpCode,
                'body' => (string) $responseBody,
                'error' => '',
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: {$authorization}\r\n" .
                    "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 20,
                'ignore_errors' => true,
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        $headers = $http_response_header ?? [];

        $httpCode = 0;
        foreach ($headers as $headerLine) {
            if (preg_match('#HTTP/\S+\s+(\d{3})#', $headerLine, $matches)) {
                $httpCode = (int) $matches[1];
                break;
            }
        }

        if ($responseBody === false) {
            return [
                'ok' => false,
                'status_code' => $httpCode,
                'body' => '',
                'error' => 'Twilio request failed via HTTP stream.',
            ];
        }

        return [
            'ok' => $httpCode >= 200 && $httpCode < 300,
            'status_code' => $httpCode,
            'body' => (string) $responseBody,
            'error' => '',
        ];
    }
}

if (!function_exists('twilioCreateCall')) {
    function twilioCreateCall(array $config, array $payload): array
    {
        $sid = (string) ($config['account_sid'] ?? '');
        $token = (string) ($config['auth_token'] ?? '');

        $endpoint = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Calls.json';
        $response = twilioPostForm($endpoint, $sid, $token, $payload);

        $json = [];
        if ($response['body'] !== '') {
            $decoded = json_decode($response['body'], true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        if ($response['ok'] && !empty($json['sid'])) {
            return [
                'ok' => true,
                'sid' => (string) $json['sid'],
                'status' => (string) ($json['status'] ?? 'queued'),
                'error' => '',
                'http_code' => (int) $response['status_code'],
                'raw' => $json,
            ];
        }

        $errorMessage = (string) ($json['message'] ?? $response['error'] ?? 'Unable to place call via Twilio.');

        return [
            'ok' => false,
            'sid' => '',
            'status' => '',
            'error' => $errorMessage,
            'http_code' => (int) $response['status_code'],
            'raw' => $json,
        ];
    }
}

if (!function_exists('mapTwilioMessageStatus')) {
    function mapTwilioMessageStatus(string $twilioStatus): string
    {
        $status = strtolower(trim($twilioStatus));

        return match ($status) {
            'queued', 'accepted', 'sending', 'scheduled' => 'queued',
            'sent', 'receiving', 'received', 'read', 'partially_delivered' => 'sent',
            'delivered' => 'delivered',
            'undelivered' => 'undelivered',
            'failed', 'canceled' => 'failed',
            default => 'failed',
        };
    }
}

if (!function_exists('isFinalMessageStatus')) {
    function isFinalMessageStatus(string $status): bool
    {
        return in_array($status, ['delivered', 'undelivered', 'failed'], true);
    }
}

if (!function_exists('twilioCreateMessage')) {
    function twilioCreateMessage(array $config, array $payload): array
    {
        $sid = (string) ($config['account_sid'] ?? '');
        $token = (string) ($config['auth_token'] ?? '');

        $endpoint = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
        $response = twilioPostForm($endpoint, $sid, $token, $payload);

        $json = [];
        if ($response['body'] !== '') {
            $decoded = json_decode($response['body'], true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }

        if ($response['ok'] && !empty($json['sid'])) {
            return [
                'ok' => true,
                'sid' => (string) $json['sid'],
                'status' => (string) ($json['status'] ?? 'queued'),
                'error' => '',
                'http_code' => (int) $response['status_code'],
                'raw' => $json,
            ];
        }

        $errorMessage = (string) ($json['message'] ?? $response['error'] ?? 'Unable to send SMS via Twilio.');

        return [
            'ok' => false,
            'sid' => '',
            'status' => '',
            'error' => $errorMessage,
            'http_code' => (int) $response['status_code'],
            'raw' => $json,
        ];
    }
}
