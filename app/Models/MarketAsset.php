<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketAsset extends Model
{
    public const CATEGORIES = [
        'indian_equity' => 'Indian Equities & Indices',
        'global_equity' => 'Global Equities & Indices',
        'crypto' => 'Cryptocurrency',
        'commodity' => 'Commodities',
        'currency' => 'Currency Exchange',
        'agriculture' => 'Agriculture & Mandi',
    ];

    public const INSTRUMENT_TYPES = [
        'spot' => 'Spot Price',
        'equity' => 'Equity',
        'index' => 'Market Index',
        'etf_proxy' => 'Benchmark ETF Proxy',
        'exchange_rate' => 'Exchange Rate',
        'commodity_spot' => 'Commodity Spot',
        'futures' => 'Futures Benchmark',
        'mandi' => 'Mandi Observation',
    ];

    protected $fillable = [
        'symbol',
        'provider_symbol',
        'name',
        'category',
        'instrument_type',
        'exchange',
        'currency',
        'unit',
        'primary_provider',
        'fallback_provider',
        'precision',
        'is_active',
        'is_benchmark',
        'metadata',
    ];

    protected $casts = [
        'precision' => 'integer',
        'is_active' => 'boolean',
        'is_benchmark' => 'boolean',
        'metadata' => 'array',
    ];

    public function quotes()
    {
        return $this->hasMany(ExternalMarketQuote::class);
    }

    public function latestQuote()
    {
        return $this->hasOne(ExternalMarketQuote::class)->where('is_latest', true)->latestOfMany('retrieved_at');
    }

    public function histories()
    {
        return $this->hasMany(ExternalPriceHistory::class);
    }

    public function watchlists()
    {
        return $this->hasMany(MarketWatchlist::class);
    }

    public function priceAlerts()
    {
        return $this->hasMany(PriceAlert::class);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }

    public function instrumentTypeLabel(): string
    {
        return self::INSTRUMENT_TYPES[$this->instrument_type] ?? ucfirst(str_replace('_', ' ', $this->instrument_type));
    }

    public function shortTickerSymbol(): string
    {
        if ($this->instrument_type === 'etf_proxy' && $this->provider_symbol) {
            return match (strtoupper((string) $this->provider_symbol)) {
                'QQQ' => 'QQQ (NDX ETF Proxy)',
                'SPY' => 'SPY (S&P ETF Proxy)',
                'DIA' => 'DIA (Dow ETF Proxy)',
                default => strtoupper((string) $this->provider_symbol) . ' (ETF Proxy)',
            };
        }

        return $this->symbol;
    }

    public function displayTickerLabel(): string
    {
        if ($this->instrument_type === 'etf_proxy' && $this->provider_symbol) {
            return match (strtoupper((string) $this->provider_symbol)) {
                'QQQ' => 'QQQ ETF Proxy (tracks Nasdaq-100, not Nasdaq Composite)',
                'SPY' => 'SPY ETF Proxy (tracks S&P 500 exposure)',
                'DIA' => 'DIA ETF Proxy (tracks Dow Jones Industrial Average exposure)',
                default => $this->name . ' (' . $this->provider_symbol . ' ETF Proxy)',
            };
        }

        return $this->name . ' (' . $this->symbol . ')';
    }

    public function currencySymbol(): string
    {
        return match (strtoupper($this->currency)) {
            'INR' => '₹',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY' => '¥',
            default => strtoupper($this->currency) . ' ',
        };
    }

    public function formatPrice(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        return $this->currencySymbol() . number_format($value, $this->precision);
    }

    public function allowsPublicDisplay(?ExternalMarketQuote $quote = null): bool
    {
        $providerKey = $quote?->provider_key ?? $this->primary_provider;
        if (config('hosted_demo.enabled') && (!config('hosted_demo.market_feeds_enabled', false)
            || !(bool) config("hosted_demo.providers.{$providerKey}", false))) {
            return false;
        }

        $spec = config("markets.providers.{$providerKey}", []);
        if (!(bool) ($spec['public_display_permitted'] ?? false)) {
            return false;
        }

        if (app()->environment('production') && !config('markets.commercial_licenses_verified', false)) {
            if ($providerKey === 'coingecko' && config('markets.production_allow_non_commercial_coingecko', false)) {
                return true;
            }

            return (bool) ($spec['commercial_production_permitted'] ?? false);
        }

        return true;
    }

    public function allowsAiTransmission(?ExternalMarketQuote $quote = null): bool
    {
        $providerKey = $quote?->provider_key ?? $this->primary_provider;
        if (config('hosted_demo.enabled') && (!config('hosted_demo.market_feeds_enabled', false)
            || !(bool) config("hosted_demo.providers.{$providerKey}", false))) {
            return false;
        }

        $spec = config("markets.providers.{$providerKey}", []);
        if (!(bool) ($spec['ai_transmission_permitted'] ?? false)) {
            return false;
        }

        if (app()->environment('production') && !config('markets.commercial_licenses_verified', false)) {
            if ($providerKey === 'coingecko' && config('markets.production_allow_non_commercial_coingecko', false)) {
                return true;
            }

            return (bool) ($spec['commercial_production_permitted'] ?? false);
        }

        return true;
    }

    public function canViewQuoteForUser(?User $user, ?ExternalMarketQuote $quote = null): bool
    {
        if ($this->allowsPublicDisplay($quote)) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        // Signed-in status alone never overrides licensing in production unless explicitly licensed.
        if (app()->environment('production') && !config('markets.commercial_licenses_verified', false)) {
            return false;
        }

        return (bool) config('markets.authenticated_evaluation_enabled', false);
    }

    /** Explain why a quote is unavailable without implying that sign-in bypasses licensing. */
    public function quoteAccessMessage(?User $user, ?ExternalMarketQuote $quote = null): string
    {
        if (config('hosted_demo.enabled') && !config('hosted_demo.market_feeds_enabled', false)) {
            return 'Market feeds are disabled for this hosted demo; quotes and charts are unavailable.';
        }

        if (app()->environment('production') && !config('markets.commercial_licenses_verified', false)) {
            return 'Provider rights are not cleared for production display; signing in does not change this restriction.';
        }

        if ($user === null && config('markets.authenticated_evaluation_enabled', false)) {
            return 'Sign in for permitted local evaluation. This does not grant production redistribution rights.';
        }

        return 'This quote is unavailable under the current provider permissions.';
    }
}
