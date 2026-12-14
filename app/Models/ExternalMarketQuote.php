<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalMarketQuote extends Model
{
    public const FRESHNESS_LABELS = [
        'real_time' => 'Real-time',
        'delayed' => 'Delayed',
        'latest_available' => 'Latest available',
        'end_of_day' => 'End-of-day',
        'stale' => 'Stale',
        'unavailable' => 'Unavailable',
    ];

    protected $fillable = [
        'market_asset_id',
        'provider_key',
        'price',
        'absolute_change',
        'percentage_change',
        'open_price',
        'high_price',
        'low_price',
        'previous_close',
        'volume',
        'currency',
        'source_name',
        'market_status',
        'freshness_status',
        'provider_timestamp',
        'retrieved_at',
        'is_latest',
        'raw_meta',
    ];

    protected $casts = [
        'price' => 'float',
        'absolute_change' => 'float',
        'percentage_change' => 'float',
        'open_price' => 'float',
        'high_price' => 'float',
        'low_price' => 'float',
        'previous_close' => 'float',
        'volume' => 'float',
        'provider_timestamp' => 'datetime',
        'retrieved_at' => 'datetime',
        'is_latest' => 'boolean',
        'raw_meta' => 'array',
    ];

    public function asset()
    {
        return $this->belongsTo(MarketAsset::class, 'market_asset_id');
    }

    public function resolvedFreshness(): string
    {
        if ($this->price === null) {
            return 'unavailable';
        }

        if ($this->freshness_status === 'stale') {
            return 'stale';
        }

        if ($this->retrieved_at) {
            $maxAgeMinutes = $this->freshness_status === 'end_of_day'
                ? ((int) config('markets.eod_stale_after_hours', 72)) * 60
                : (int) config('markets.stale_after_minutes', 30);

            if ($this->retrieved_at->diffInMinutes(now()) > $maxAgeMinutes) {
                return 'stale';
            }
        }

        return array_key_exists($this->freshness_status, self::FRESHNESS_LABELS)
            ? $this->freshness_status
            : 'latest_available';
    }

    public function freshnessLabel(): string
    {
        return self::FRESHNESS_LABELS[$this->resolvedFreshness()] ?? 'Unavailable';
    }

    public function isSufficientlyFreshForAlerts(): bool
    {
        return in_array($this->resolvedFreshness(), [
            'real_time',
            'delayed',
            'latest_available',
            'end_of_day',
        ], true) && $this->price !== null;
    }

    public function freshnessBadgeClass(): string
    {
        return match ($this->resolvedFreshness()) {
            'real_time' => 'badge-approved',
            'delayed', 'latest_available' => 'bg-info-subtle text-info-emphasis',
            'end_of_day' => 'bg-primary-subtle text-primary-emphasis',
            'stale' => 'badge-pending',
            default => 'badge-rejected',
        };
    }
}
