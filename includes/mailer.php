<?php
declare(strict_types=1);

if (!function_exists('mailerLoadLocalConfig')) {
    function mailerLoadLocalConfig(): array
    {
        $localFile = __DIR__ . '/../config/smtp.local.php';
        if (!is_file($localFile)) {
            return [];
        }

        $loaded = require $localFile;
        return is_array($loaded) ? $loaded : [];
    }
}

if (!function_exists('mailerReadConfigValue')) {
    function mailerReadConfigValue(string $envKey, string $localKey, array $localConfig, string $default = ''): string
    {
        $value = getenv($envKey);
        if ($value !== false && trim((string) $value) !== '') {
            return trim((string) $value);
        }

        $serverValue = $_SERVER[$envKey] ?? '';
        if (is_string($serverValue) && trim($serverValue) !== '') {
            return trim($serverValue);
        }

        $envValue = $_ENV[$envKey] ?? '';
        if (is_string($envValue) && trim($envValue) !== '') {
            return trim($envValue);
        }

        if (isset($localConfig[$localKey]) && trim((string) $localConfig[$localKey]) !== '') {
            return trim((string) $localConfig[$localKey]);
        }

        return $default;
    }
}

if (!function_exists('mailerSmtpRead')) {
    function mailerSmtpRead($socket): array
    {
        $response = '';
        $code = 0;

        while (!feof($socket)) {
            $line = fgets($socket, 515);
            if ($line === false) {
                break;
            }

            $response .= $line;
            if (preg_match('/^(\d{3})([\s-])/', $line, $matches)) {
                $code = (int) $matches[1];
                if ($matches[2] === ' ') {
                    break;
                }
            }
        }

        return ['code' => $code, 'response' => $response];
    }
}

if (!function_exists('mailerSmtpWrite')) {
    function mailerSmtpWrite($socket, string $command): bool
    {
        $written = fwrite($socket, $command . "\r\n");
        return $written !== false;
    }
}

if (!function_exists('mailerExpectCode')) {
    function mailerExpectCode(array $result, array $acceptedCodes): bool
    {
        return in_array((int) ($result['code'] ?? 0), $acceptedCodes, true);
    }
}

if (!function_exists('mailerFormatAddress')) {
    function mailerFormatAddress(string $name, string $email): string
    {
        $safeName = trim(preg_replace('/[\r\n]+/', ' ', $name) ?? '');
        $safeEmail = trim(preg_replace('/[\r\n]+/', '', $email) ?? '');

        if ($safeName === '') {
            return $safeEmail;
        }

        return sprintf('"%s" <%s>', addcslashes($safeName, '"\\'), $safeEmail);
    }
}

if (!function_exists('mailerDotStuff')) {
    function mailerDotStuff(string $message): string
    {
        $message = str_replace(["\r\n", "\r"], "\n", $message);
        $message = str_replace("\n.", "\n..", $message);
        return str_replace("\n", "\r\n", $message);
    }
}

if (!function_exists('appSendEmail')) {
    function appSendEmail(string $to, string $subject, string $plainBody): array
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid recipient email.'];
        }

        $localConfig = mailerLoadLocalConfig();

        $host = mailerReadConfigValue('SMTP_HOST', 'host', $localConfig);
        $portRaw = mailerReadConfigValue('SMTP_PORT', 'port', $localConfig, '587');
        $port = (int) $portRaw;
        if ($port < 1 || $port > 65535) {
            $port = 587;
        }

        $username = mailerReadConfigValue('SMTP_USERNAME', 'username', $localConfig);
        $password = mailerReadConfigValue('SMTP_PASSWORD', 'password', $localConfig);
        $fromAddress = mailerReadConfigValue('SMTP_FROM_ADDRESS', 'from_address', $localConfig);
        if ($fromAddress === '') {
            $fromAddress = mailerReadConfigValue('MAIL_FROM_ADDRESS', 'mail_from_address', $localConfig);
        }

        $fromName = mailerReadConfigValue('SMTP_FROM_NAME', 'from_name', $localConfig, 'TagSafe');
        if ($fromName === 'TagSafe') {
            $altFromName = mailerReadConfigValue('MAIL_FROM_NAME', 'mail_from_name', $localConfig);
            if ($altFromName !== '') {
                $fromName = $altFromName;
            }
        }

        $secure = strtolower(mailerReadConfigValue('SMTP_SECURE', 'secure', $localConfig, 'tls'));
        if (!in_array($secure, ['tls', 'ssl', 'none'], true)) {
            $secure = 'tls';
        }

        if ($host === '' || $username === '' || $password === '' || $fromAddress === '') {
            return [
                'ok' => false,
                'error' => 'SMTP settings are missing. Set SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD, SMTP_FROM_ADDRESS (or use config/smtp.local.php).',
            ];
        }

        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid SMTP_FROM_ADDRESS.'];
        }

        $transportHost = $host;
        if ($secure === 'ssl') {
            $transportHost = 'ssl://' . $host;
        }

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $transportHost . ':' . $port,
            $errno,
            $errstr,
            20,
            STREAM_CLIENT_CONNECT
        );

        if ($socket === false) {
            return ['ok' => false, 'error' => 'SMTP connection failed: ' . $errstr];
        }

        stream_set_timeout($socket, 20);

        try {
            $greeting = mailerSmtpRead($socket);
            if (!mailerExpectCode($greeting, [220])) {
                return ['ok' => false, 'error' => 'SMTP greeting failed.'];
            }

            if (!mailerSmtpWrite($socket, 'EHLO localhost')) {
                return ['ok' => false, 'error' => 'SMTP EHLO write failed.'];
            }
            $ehlo = mailerSmtpRead($socket);
            if (!mailerExpectCode($ehlo, [250])) {
                return ['ok' => false, 'error' => 'SMTP EHLO rejected.'];
            }

            if ($secure === 'tls') {
                if (!mailerSmtpWrite($socket, 'STARTTLS')) {
                    return ['ok' => false, 'error' => 'SMTP STARTTLS write failed.'];
                }
                $startTls = mailerSmtpRead($socket);
                if (!mailerExpectCode($startTls, [220])) {
                    return ['ok' => false, 'error' => 'SMTP STARTTLS rejected.'];
                }

                $cryptoEnabled = @stream_socket_enable_crypto(
                    $socket,
                    true,
                    STREAM_CRYPTO_METHOD_TLS_CLIENT
                );
                if ($cryptoEnabled !== true) {
                    return ['ok' => false, 'error' => 'SMTP TLS handshake failed.'];
                }

                if (!mailerSmtpWrite($socket, 'EHLO localhost')) {
                    return ['ok' => false, 'error' => 'SMTP EHLO after TLS write failed.'];
                }
                $ehloTls = mailerSmtpRead($socket);
                if (!mailerExpectCode($ehloTls, [250])) {
                    return ['ok' => false, 'error' => 'SMTP EHLO after TLS rejected.'];
                }
            }

            if (!mailerSmtpWrite($socket, 'AUTH LOGIN')) {
                return ['ok' => false, 'error' => 'SMTP AUTH write failed.'];
            }
            $auth = mailerSmtpRead($socket);
            if (!mailerExpectCode($auth, [334])) {
                return ['ok' => false, 'error' => 'SMTP AUTH LOGIN rejected.'];
            }

            if (!mailerSmtpWrite($socket, base64_encode($username))) {
                return ['ok' => false, 'error' => 'SMTP username write failed.'];
            }
            $userResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($userResp, [334])) {
                return ['ok' => false, 'error' => 'SMTP username rejected.'];
            }

            if (!mailerSmtpWrite($socket, base64_encode($password))) {
                return ['ok' => false, 'error' => 'SMTP password write failed.'];
            }
            $passResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($passResp, [235])) {
                return ['ok' => false, 'error' => 'SMTP authentication failed.'];
            }

            if (!mailerSmtpWrite($socket, 'MAIL FROM:<' . $fromAddress . '>')) {
                return ['ok' => false, 'error' => 'SMTP MAIL FROM write failed.'];
            }
            $fromResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($fromResp, [250])) {
                return ['ok' => false, 'error' => 'SMTP MAIL FROM rejected.'];
            }

            if (!mailerSmtpWrite($socket, 'RCPT TO:<' . $to . '>')) {
                return ['ok' => false, 'error' => 'SMTP RCPT TO write failed.'];
            }
            $toResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($toResp, [250, 251])) {
                return ['ok' => false, 'error' => 'SMTP RCPT TO rejected.'];
            }

            if (!mailerSmtpWrite($socket, 'DATA')) {
                return ['ok' => false, 'error' => 'SMTP DATA write failed.'];
            }
            $dataResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($dataResp, [354])) {
                return ['ok' => false, 'error' => 'SMTP DATA rejected.'];
            }

            $headers = [
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'From: ' . mailerFormatAddress($fromName, $fromAddress),
                'To: ' . $to,
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'Date: ' . date('r'),
            ];
            $messageData = implode("\r\n", $headers) . "\r\n\r\n" . mailerDotStuff($plainBody);

            if (!mailerSmtpWrite($socket, $messageData . "\r\n.")) {
                return ['ok' => false, 'error' => 'SMTP message body write failed.'];
            }
            $sendResp = mailerSmtpRead($socket);
            if (!mailerExpectCode($sendResp, [250])) {
                return ['ok' => false, 'error' => 'SMTP message not accepted.'];
            }

            mailerSmtpWrite($socket, 'QUIT');
            mailerSmtpRead($socket);

            return ['ok' => true, 'error' => ''];
        } finally {
            fclose($socket);
        }
    }
}
