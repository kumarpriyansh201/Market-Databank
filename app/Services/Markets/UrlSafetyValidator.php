<?php

namespace App\Services\Markets;

class UrlSafetyValidator
{
    public static function isSafeExternalUrl(?string $url): bool
    {
        if (!is_string($url) || trim($url) === '') {
            return false;
        }

        $url = trim($url);
        if (strlen($url) > 1000 || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || in_array($host, ['localhost', 'localhost.localdomain', '0.0.0.0'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        // Block literal private / loopback / reserved IPs (SSRF protection).
        $ipHost = trim($host, '[]');
        if (filter_var($ipHost, FILTER_VALIDATE_IP)) {
            $isPublic = filter_var(
                $ipHost,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );

            return $isPublic !== false;
        }

        return true;
    }

    public static function sanitizeImageUrl(?string $url): ?string
    {
        if (!self::isSafeExternalUrl($url)) {
            return null;
        }

        $scheme = strtolower((string) parse_url(trim((string) $url), PHP_URL_SCHEME));

        return $scheme === 'https' ? trim((string) $url) : null;
    }
}
