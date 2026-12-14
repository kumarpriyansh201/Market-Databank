<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalPriceHistory extends Model
{
    protected $fillable = [
        'market_asset_id',
        'provider_key',
        'interval',
        'observed_date',
        'observed_at',
        'open',
        'high',
        'low',
        'close',
        'volume',
        'currency',
        'source_name',
    ];

    protected $casts = [
        'observed_date' => 'date',
        'observed_at' => 'datetime',
        'open' => 'float',
        'high' => 'float',
        'low' => 'float',
        'close' => 'float',
        'volume' => 'float',
    ];

    public function asset()
    {
        return $this->belongsTo(MarketAsset::class, 'market_asset_id');
    }
}
