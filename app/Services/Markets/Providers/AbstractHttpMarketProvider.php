<?php

namespace App\Services\Markets\Providers;

use App\Contracts\MarketFeedProviderInterface;
use App\Models\MarketProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

abstract class AbstractHttpMarketProvider implements MarketFeedProviderInterface
{
    protected ?int $lastRateLimitRemaining = null;

    public function configSpec(): array
    {
        return config('markets.providers.' . $this->providerKey(), []);
    }

    public function supportedCategories(): array
    {
        return $this->configSpec()['categories'] ?? [];
    }

    public function isConfigured(): bool
    {
        $spec = $this->configSpec();
        if (!($spec['requires_key'] ?? false)) {
            return true;
        }

        return filled($this->resolveApiKey());
    }

    public function supportsHistory(): bool
    {
        return (bool) ($this->configSpec()['supports_history'] ?? false);
    }

    public function supportedRanges(): array
    {
        return $this->configSpec()['supported_ranges'] ?? [];
    }

    public function capabilities(): array
    {
        $spec = $this->configSpec();

        return [
            'provider_key' => $this->providerKey(),
            'name' => $spec['name'] ?? $this->providerKey(),
            'requires_key' => (bool) ($spec['requires_key'] ?? false),
            'key_env' => $spec['key_env'] ?? null,
            'configured' => $this->isConfigured(),
            'categories' => $this->supportedCategories(),
            'refresh_interval_minutes' => (int) ($spec['refresh_interval_minutes'] ?? 15),
            'rate_limit_per_minute' => (int) ($spec['rate_limit_per_minute'] ?? 10),
            'freshness_classification' => $spec['freshness_classification'] ?? 'latest_available',
            'supports_history' => $this->supportsHistory(),
            'supported_ranges' => $this->supportedRanges(),
            'export_permitted' => (bool) ($spec['export_permitted'] ?? false),
            'attribution_text' => $spec['attribution_text'] ?? $this->providerKey(),
            'attribution_url' => $spec['attribution_url'] ?? null,
            'license_url' => $spec['license_url'] ?? null,
            'license_label' => $spec['license_label'] ?? null,
            'terms_summary' => $spec['terms_summary'] ?? null,
            'registration_url' => $spec['registration_url'] ?? null,
        ];
    }

    public function lastRateLimitRemaining(): ?int
    {
        return $this->lastRateLimitRemaining;
    }

    protected function resolveApiKey(): ?string
    {
        return null;
    }

    protected function httpGet(string $url, array $query = [], array $headers = []): Response
    {
        $key = $this->providerKey();
        $limiterKey = "market_outbound:{$key}";
        $maxPerMinute = max(1, (int) ($this->configSpec()['rate_limit_per_minute'] ?? 10));

        if (RateLimiter::tooManyAttempts($limiterKey, $maxPerMinute)) {
            $seconds = RateLimiter::availableIn($limiterKey);
            throw new RuntimeException("Outbound rate limit reached for {$key}. Retry in {$seconds}s.");
        }

        RateLimiter::hit($limiterKey, 60);

        $timeout = max(2, (int) config('markets.http_timeout_seconds', 10));
        $attempts = max(1, (int) config('markets.retry_attempts', 2));
        $sleepMs = max(50, (int) config('markets.retry_sleep_ms', 250));

        $response = Http::timeout($timeout)
            ->connectTimeout(min(5, $timeout))
            ->withHeaders(array_merge([
                'Accept' => 'application/json',
                'User-Agent' => 'MarketDatabank/1.0',
            ], $headers))
            ->retry($attempts, $sleepMs, function (\Throwable $exception) {
                if ($exception instanceof ConnectionException) {
                    return true;
                }

                if ($exception instanceof \Illuminate\Http\Client\RequestException && $exception->response) {
                    $status = $exception->response->status();
                    // Never hammer an endpoint returning 429 or client errors.
                    return $status >= 500;
                }

                return false;
            }, throw: false)
            ->get($url, $query);

        $limitHeader = $response->header('X-RateLimit-Limit') ?? $response->header('x-ratelimit-limit');
        $remaining = $response->header('X-RateLimit-Remaining') ?? $response->header('x-ratelimit-remaining');
        if ($limitHeader !== '-1' && $remaining !== '' && is_numeric($remaining)) {
            $this->lastRateLimitRemaining = (int) $remaining;
        } elseif ($limitHeader === '-1') {
            $this->lastRateLimitRemaining = null;
        }

        if ($response->status() === 429) {
            $retryAfter = $response->header('Retry-After');
            MarketProvider::query()->where('provider_key', $key)->update([
                'rate_limit_remaining' => 0,
                'rate_limit_reset_at' => is_numeric($retryAfter) ? now()->addSeconds((int) $retryAfter) : now()->addMinute(),
            ]);
            throw new RuntimeException("Provider {$key} returned HTTP 429 (rate limited).");
        }

        if (!$response->successful()) {
            throw new RuntimeException("Provider {$key} responded with HTTP {$response->status()}.");
        }

        return $response;
    }

    protected function nullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === 'N/A' || $value === 'None' || $value === '-') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    protected function sanitizeErrorMessage(\Throwable $e): string
    {
        $msg = $e->getMessage();
        $secret = $this->resolveApiKey();
        if (filled($secret)) {
            $msg = str_replace($secret, '[REDACTED]', $msg);
        }

        return mb_substr(preg_replace('/([a-z0-9_]*key|token|apikey)=[^&\s]+/i', '$1=[REDACTED]', $msg) ?? $msg, 0, 400);
    }
}
