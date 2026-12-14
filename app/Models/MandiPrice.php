<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MandiPrice extends Model
{
    public const RESOURCE_ID = '9ef84268-d588-465a-a308-a864a43d0070';

    public const PRIORITY_STATES = [
        'Punjab',
        'Bihar',
        'Haryana',
        'Uttar Pradesh',
        'Madhya Pradesh',
        'Maharashtra',
        'Rajasthan',
        'Gujarat',
    ];

    protected $fillable = [
        'state',
        'district',
        'market',
        'commodity',
        'variety',
        'grade',
        'min_price',
        'max_price',
        'modal_price',
        'currency',
        'unit',
        'arrival_date',
        'source_name',
        'resource_id',
        'record_hash',
        'retrieved_at',
    ];

    protected $casts = [
        'min_price' => 'float',
        'max_price' => 'float',
        'modal_price' => 'float',
        'arrival_date' => 'date',
        'retrieved_at' => 'datetime',
    ];

    public static function computeRecordHash(
        string $state,
        string $district,
        string $market,
        string $commodity,
        string $variety,
        string $grade,
        string $arrivalDate
    ): string {
        $canonical = implode('|', [
            strtolower(trim($state)),
            strtolower(trim($district)),
            strtolower(trim($market)),
            strtolower(trim($commodity)),
            strtolower(trim($variety ?: 'Standard')),
            strtolower(trim($grade ?: 'FAQ')),
            trim($arrivalDate),
        ]);

        return hash('sha256', $canonical);
    }

    public function resolvedFreshness(): string
    {
        if ($this->modal_price === null && $this->min_price === null && $this->max_price === null) {
            return 'unavailable';
        }

        $maxHours = max(24, (int) config('markets.eod_stale_after_hours', 72));
        if ($this->arrival_date && $this->arrival_date->endOfDay()->diffInHours(now('Asia/Kolkata'), false) > $maxHours) {
            return 'stale';
        }

        return 'end_of_day';
    }

    public function freshnessLabel(): string
    {
        return match ($this->resolvedFreshness()) {
            'end_of_day' => 'Daily EOD',
            'stale' => 'Stale',
            default => 'Unavailable',
        };
    }

    public function scopeApplyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['state']) && $filters['state'] !== 'all') {
            $query->where('state', $filters['state']);
        }

        if (!empty($filters['district']) && $filters['district'] !== 'all') {
            $query->where('district', $filters['district']);
        }

        if (!empty($filters['market']) && $filters['market'] !== 'all') {
            $query->where('market', $filters['market']);
        }

        if (!empty($filters['commodity']) && $filters['commodity'] !== 'all') {
            $term = trim((string) $filters['commodity']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('commodity', $term)
                    ->orWhere('commodity', 'like', "%{$term}%");
            });
        }

        if (!empty($filters['variety']) && $filters['variety'] !== 'all') {
            $query->where('variety', $filters['variety']);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('commodity', 'like', "%{$search}%")
                    ->orWhere('variety', 'like', "%{$search}%")
                    ->orWhere('market', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('arrival_date', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('arrival_date', '<=', $filters['date_to']);
        }

        return $query;
    }
}
