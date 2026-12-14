<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DatasetReview extends Model
{
    protected $fillable = [
        'market_data_id',
        'user_id',
        'rating',
        'review',
        'is_approved',
        'moderated_by',
        'moderated_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_approved' => 'boolean',
        'moderated_at' => 'datetime',
    ];

    public function marketData()
    {
        return $this->belongsTo(MarketData::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function moderator()
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }
}
