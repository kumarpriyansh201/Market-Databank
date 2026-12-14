<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $fillable = [
        'user_id',
        'original_filename',
        'file_path',
        'file_type',
        'total_rows',
        'imported_rows',
        'skipped_duplicates',
        'failed_rows',
        'status',
        'summary',
    ];

    protected $casts = [
        'summary' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function marketData()
    {
        return $this->hasMany(MarketData::class);
    }
}
