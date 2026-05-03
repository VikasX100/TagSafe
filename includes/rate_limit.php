<?php
declare(strict_types=1);

if (!function_exists('rateLimitStoragePath')) {
    function rateLimitStoragePath(): string
    {
        return __DIR__ . '/../storage/rate_limits';
    }
}

if (!function_exists('rateLimitBucketFile')) {
    function rateLimitBucketFile(string $bucket): string
    {
        $hash = hash('sha256', $bucket);
        return rateLimitStoragePath() . '/' . $hash . '.json';
    }
}

if (!function_exists('rateLimitCheck')) {
    function rateLimitCheck(string $bucket, int $maxRequests, int $windowSeconds): array
    {
        if ($maxRequests < 1) {
            $maxRequests = 1;
        }
        if ($windowSeconds < 1) {
            $windowSeconds = 1;
        }

        $dir = rateLimitStoragePath();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $file = rateLimitBucketFile($bucket);
        $now = time();
        $windowStart = $now - $windowSeconds;
        $timestamps = [];

        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return [
                'allowed' => true,
                'retry_after' => 0,
                'remaining' => $maxRequests,
            ];
        }

        try {
            if (!flock($fh, LOCK_EX)) {
                return [
                    'allowed' => true,
                    'retry_after' => 0,
                    'remaining' => $maxRequests,
                ];
            }

            $raw = stream_get_contents($fh);
            if ($raw !== false && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $value) {
                        $ts = (int) $value;
                        if ($ts > 0 && $ts >= $windowStart) {
                            $timestamps[] = $ts;
                        }
                    }
                }
            }

            $allowed = count($timestamps) < $maxRequests;
            $retryAfter = 0;

            if ($allowed) {
                $timestamps[] = $now;
            } else {
                sort($timestamps);
                $oldest = (int) $timestamps[0];
                $retryAfter = max(1, ($oldest + $windowSeconds) - $now);
            }

            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($timestamps));
            fflush($fh);
            flock($fh, LOCK_UN);

            $remaining = max(0, $maxRequests - count($timestamps));

            return [
                'allowed' => $allowed,
                'retry_after' => $retryAfter,
                'remaining' => $remaining,
            ];
        } finally {
            fclose($fh);
        }
    }
}
