<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketWatchlist extends Model
{
    protected $fillable = [
        'user_id',
        'market_asset_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function asset()
    {
        return $this->belongsTo(MarketAsset::class, 'market_asset_id');
    }
}
