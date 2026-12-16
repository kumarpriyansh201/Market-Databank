<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketProvider extends Model
{
    protected $fillable = [
        'provider_key',
        'name',
        'is_enabled',
        'requires_key',
        'supported_categories',
        'refresh_interval_minutes',
        'export_permitted',
        'attribution_text',
        'last_synced_at',
        'last_failed_at',
        'last_error',
        'consecutive_failures',
        'rate_limit_remaining',
        'rate_limit_reset_at',
        'metadata',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'requires_key' => 'boolean',
        'supported_categories' => 'array',
        'export_permitted' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_failed_at' => 'datetime',
        'rate_limit_reset_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function configSpec(): array
    {
        return config("markets.providers.{$this->provider_key}", []);
    }

    public function isEnabledForHostedDemo(): bool
    {
        return !config('hosted_demo.enabled')
            || (config('hosted_demo.market_feeds_enabled', false)
                && (bool) config("hosted_demo.providers.{$this->provider_key}", false));
    }

    public function allowsPublicDisplay(): bool
    {
        if (!$this->isEnabledForHostedDemo()) {
            return false;
        }

        $spec = $this->configSpec();
        if (!(bool) ($spec['public_display_permitted'] ?? false)) {
            return false;
        }

        return $this->passesProductionCommercialGate($spec);
    }

    public function allowsAiTransmission(): bool
    {
        if (!$this->isEnabledForHostedDemo()) {
            return false;
        }

        $spec = $this->configSpec();
        if (!(bool) ($spec['ai_transmission_permitted'] ?? false)) {
            return false;
        }

        return $this->passesProductionCommercialGate($spec);
    }

    public function allowsExport(): bool
    {
        if (!$this->isEnabledForHostedDemo()) {
            return false;
        }

        $spec = $this->configSpec();
        if (!$this->export_permitted || !(bool) ($spec['export_permitted'] ?? false)) {
            return false;
        }

        return $this->passesProductionCommercialGate($spec);
    }

    public function allowsProductionSync(): bool
    {
        if (!$this->isEnabledForHostedDemo()) {
            return false;
        }

        if (!app()->environment('production')) {
            return true;
        }

        $spec = $this->configSpec();
        if (!(bool) ($spec['public_display_permitted'] ?? false)) {
            return false;
        }

        if ($this->provider_key === 'coingecko' && config('markets.production_allow_non_commercial_coingecko', false)) {
            return true;
        }

        if (config('markets.commercial_licenses_verified', false)) {
            return true;
        }

        return (bool) ($spec['commercial_production_permitted'] ?? false);
    }

    public function licensingStatusLabel(): string
    {
        return match ($this->configSpec()['licensing_status'] ?? 'evaluation_only') {
            'open_licensed' => 'Open Licensed (Attribution)',
            'spot_free_commercial' => 'Free Spot Endpoint (As-Is)',
            'attributed_headlines_only' => 'Headlines & Links Only',
            'uncertain_commercial' => 'Uncertain Commercial Rights (Non-Commercial/Demo)',
            default => 'Restricted (Evaluation Only)',
        };
    }

    private function passesProductionCommercialGate(array $spec): bool
    {
        if (!app()->environment('production') || config('markets.commercial_licenses_verified', false)) {
            return true;
        }

        if ($this->provider_key === 'coingecko' && config('markets.production_allow_non_commercial_coingecko', false)) {
            return true;
        }

        return (bool) ($spec['commercial_production_permitted'] ?? false);
    }

    public function isConfigured(): bool
    {
        $spec = $this->configSpec();
        if (!($spec['requires_key'] ?? $this->requires_key)) {
            return true;
        }

        $envKey = $spec['key_env'] ?? null;
        if (!is_string($envKey) || $envKey === '') {
            return false;
        }

        $serviceKey = match ($this->provider_key) {
            'finnhub' => config('services.finnhub.key'),
            'twelve_data' => config('services.twelve_data.key'),
            'alpha_vantage' => config('services.alpha_vantage.key'),
            'data_gov_in' => config('services.data_gov_in.key'),
            'coingecko' => config('services.coingecko.demo_key'),
            'gold_api' => config('services.gold_api.key'),
            default => null,
        };

        return filled($serviceKey);
    }

    public function cacheFreshnessLabel(): string
    {
        if (!$this->is_enabled) {
            return 'Disabled';
        }
        if (!$this->isConfigured()) {
            return 'Missing API Key';
        }
        if (!$this->last_synced_at) {
            return 'Not Synced Yet';
        }

        $staleAfter = max((int) $this->refresh_interval_minutes * 2, (int) config('markets.stale_after_minutes', 30));

        return $this->last_synced_at->diffInMinutes(now()) <= $staleAfter
            ? 'Fresh (' . $this->last_synced_at->diffForHumans() . ')'
            : 'Stale (' . $this->last_synced_at->diffForHumans() . ')';
    }
}
