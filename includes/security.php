<?php
declare(strict_types=1);

if (!function_exists('securityStartSession')) {
    function securityStartSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

if (!function_exists('securityApplyHeaders')) {
    function securityApplyHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (!function_exists('securityUserAgentHash')) {
    function securityUserAgentHash(): string
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return hash('sha256', $ua);
    }
}

if (!function_exists('securityIpPrefix')) {
    function securityIpPrefix(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);
            return implode(':', array_slice($parts, 0, 4));
        }

        $parts = explode('.', $ip);
        return implode('.', array_slice($parts, 0, 3));
    }
}

if (!function_exists('securityIsLoopbackPrefix')) {
    function securityIsLoopbackPrefix(string $prefix): bool
    {
        return in_array($prefix, ['127.0.0', '::1', '0:0:0:0'], true);
    }
}

if (!function_exists('securityInitSessionMeta')) {
    function securityInitSessionMeta(): void
    {
        if (!isset($_SESSION['_sec_init'])) {
            $_SESSION['_sec_init'] = time();
            $_SESSION['_sec_last'] = time();
            $_SESSION['_sec_ua'] = securityUserAgentHash();
            $_SESSION['_sec_ip'] = securityIpPrefix();
        }
    }
}

if (!function_exists('securityDestroySession')) {
    function securityDestroySession(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
    }
}

if (!function_exists('securityEnforceSession')) {
    function securityEnforceSession(int $idleSeconds = 1800): bool
    {
        securityInitSessionMeta();

        $now = time();
        $last = (int) ($_SESSION['_sec_last'] ?? $now);
        $ua = (string) ($_SESSION['_sec_ua'] ?? '');
        $ip = (string) ($_SESSION['_sec_ip'] ?? '');
        $currentIpPrefix = securityIpPrefix();

        $expired = ($now - $last) > $idleSeconds;
        $uaMismatch = $ua !== '' && !hash_equals($ua, securityUserAgentHash());
        $ipMismatch = $ip !== '' && !hash_equals($ip, $currentIpPrefix);

        // Local dev can toggle loopback between IPv4 and IPv6 (::1 vs 127.0.0.1).
        if ($ipMismatch && securityIsLoopbackPrefix($ip) && securityIsLoopbackPrefix($currentIpPrefix)) {
            $ipMismatch = false;
        }

        if ($expired || $uaMismatch || $ipMismatch) {
            securityDestroySession();
            return false;
        }

        $_SESSION['_sec_last'] = $now;
        return true;
    }
}

if (!function_exists('securityRequireLogin')) {
    function securityRequireLogin(string $redirectPath = 'login.php'): void
    {
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . $redirectPath);
            exit;
        }

        if (!securityEnforceSession()) {
            $separator = strpos($redirectPath, '?') === false ? '?' : '&';
            header('Location: ' . $redirectPath . $separator . 'expired=1');
            exit;
        }
    }
}

if (!function_exists('securityRequireAdmin')) {
    function securityRequireAdmin(string $redirectPath = '../login.php'): void
    {
        securityRequireLogin($redirectPath);

        if ((string) ($_SESSION['role'] ?? '') !== 'admin') {
            http_response_code(403);
            exit('Access denied.');
        }
    }
}

if (!function_exists('securityCsrfKey')) {
    function securityCsrfKey(string $formName): string
    {
        return '_csrf_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $formName);
    }
}

if (!function_exists('securityGetCsrfToken')) {
    function securityGetCsrfToken(string $formName = 'default'): string
    {
        $key = securityCsrfKey($formName);
        $token = (string) ($_SESSION[$key] ?? '');

        if ($token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[$key] = $token;
        }

        return $token;
    }
}

if (!function_exists('securityVerifyCsrfToken')) {
    function securityVerifyCsrfToken(string $token, string $formName = 'default'): bool
    {
        $key = securityCsrfKey($formName);
        $validToken = (string) ($_SESSION[$key] ?? '');

        if ($token === '' || $validToken === '') {
            return false;
        }

        return hash_equals($validToken, $token);
    }
}

if (!function_exists('securityHtmlEscape')) {
    function securityHtmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
