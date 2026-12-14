<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Tag extends Model
{
    protected $fillable = ['name', 'slug'];

    protected static function booted(): void
    {
        static::creating(function (Tag $tag) {
            $tag->slug = $tag->slug ?: Str::slug($tag->name);
        });
    }

    public function marketData()
    {
        return $this->belongsToMany(MarketData::class, 'market_data_tag')
            ->withTimestamps();
    }
}
