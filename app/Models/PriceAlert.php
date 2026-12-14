<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceAlert extends Model
{
    protected $fillable = [
        'user_id',
        'market_asset_id',
        'condition',
        'target_price',
        'is_active',
        'notify_email',
        'last_triggered_at',
        'cooldown_minutes',
        'trigger_count',
    ];

    protected $casts = [
        'target_price' => 'float',
        'is_active' => 'boolean',
        'notify_email' => 'boolean',
        'last_triggered_at' => 'datetime',
        'cooldown_minutes' => 'integer',
        'trigger_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function asset()
    {
        return $this->belongsTo(MarketAsset::class, 'market_asset_id');
    }

    public function matchesQuote(float $price): bool
    {
        return match ($this->condition) {
            'above' => $price >= $this->target_price,
            'below' => $price <= $this->target_price,
            default => false,
        };
    }

    public function isInCooldown(): bool
    {
        if (!$this->last_triggered_at) {
            return false;
        }

        $cooldown = max(1, (int) $this->cooldown_minutes);

        return $this->last_triggered_at->diffInMinutes(now()) < $cooldown;
    }
}
