<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketNews extends Model
{
    public const CATEGORIES = [
        'stock_market' => 'Stock Market',
        'business_economy' => 'Business & Economy',
        'technology' => 'Technology',
        'cryptocurrency' => 'Cryptocurrency',
        'commodities' => 'Commodities',
        'agriculture' => 'Agriculture',
        'international' => 'International Markets',
    ];

    protected $table = 'market_news';

    protected $fillable = [
        'url_hash',
        'title',
        'summary',
        'publisher',
        'category',
        'url',
        'image_url',
        'provider_key',
        'published_at',
        'retrieved_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'retrieved_at' => 'datetime',
    ];

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }

    public function isRecentWithin24Hours(): bool
    {
        return $this->published_at !== null && $this->published_at->greaterThanOrEqualTo(now()->subHours(24));
    }
}
