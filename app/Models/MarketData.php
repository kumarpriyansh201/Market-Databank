<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketData extends Model
{
    protected $table = 'market_data';

    protected $fillable = [
        'user_id', 'import_batch_id', 'market_asset_id', 'title', 'description',
        'product_id', 'category_id', 'location_id',
        'price', 'min_price', 'max_price', 'measurement_unit', 'demand_level', 'supply_level',
        'notes', 'source', 'source_url', 'data_date', 'status', 'source_type', 'provenance_type',
        'rejection_reason', 'approved_by', 'approved_at',
    ];

    protected $attributes = [
        'provenance_type' => 'manual',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'min_price' => 'decimal:2',
        'max_price' => 'decimal:2',
        'data_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function savedByUsers()
    {
        return $this->belongsToMany(User::class, 'saved_datasets')
            ->withTimestamps();
    }

    public function interactions()
    {
        return $this->hasMany(DatasetInteraction::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'market_data_tag')
            ->withTimestamps();
    }

    public function importBatch()
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function marketAsset()
    {
        return $this->belongsTo(MarketAsset::class);
    }

    public function isExternallyGenerated(): bool
    {
        return $this->source_type === 'external_generated' || $this->provenance_type === 'external_generated';
    }

    public function isDemonstration(): bool
    {
        return $this->provenance_type === 'demonstration';
    }

    public function provenanceLabel(): string
    {
        return match ($this->provenance_type ?? 'manual') {
            'demonstration' => 'Demonstration Sample',
            'external_generated' => 'External Feed Generated',
            default => 'Manual / Contributor Entry',
        };
    }

    public function provenanceBadgeClass(): string
    {
        return match ($this->provenance_type ?? 'manual') {
            'demonstration' => 'badge-warning',
            'external_generated' => 'badge-primary',
            default => 'badge-info',
        };
    }

    public function resolvedSourceLabel(): string
    {
        return filled($this->source)
            ? (string) $this->source
            : 'Source Unknown / Unspecified';
    }

    public function resolvedUnit(): ?string
    {
        $unit = $this->measurement_unit ?: $this->product?->unit;

        return filled($unit) ? trim((string) $unit) : null;
    }

    public function isCurrencyMeasurement(): bool
    {
        $unit = strtolower((string) $this->resolvedUnit());
        if ($unit === '') {
            return false;
        }

        return in_array($unit, [
            'inr', 'usd', 'eur', 'gbp', 'jpy', 'rs', 'currency', 'inr/quintal',
            'quintal', 'kg', 'ton', 'metric ton', 'lb', 'oz', 'bbl', 'share',
            'btc', 'eth', 'sol', 'bnb',
        ], true);
    }

    public function valueLabel(): string
    {
        if ($this->isCurrencyMeasurement()) {
            return 'Observed Price';
        }

        return $this->resolvedUnit() !== null
            ? 'Observed Metric'
            : 'Observed Value (Unit Unknown)';
    }

    public function formatMeasurement(float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $num = (float) $value;
        $rawUnit = $this->resolvedUnit();
        $unit = strtolower((string) $rawUnit);

        if (in_array($unit, ['percent', '%'], true)) {
            return number_format($num, 2) . '%';
        }

        if (in_array($unit, ['index', 'pts'], true)) {
            return number_format($num, 2) . ' ' . $unit;
        }

        if (in_array($unit, ['usd'], true)) {
            return '$' . number_format($num, 2);
        }

        if (in_array($unit, ['eur'], true)) {
            return '€' . number_format($num, 2);
        }

        if (in_array($unit, ['gbp'], true)) {
            return '£' . number_format($num, 2);
        }

        if ($this->isCurrencyMeasurement()) {
            $suffix = !in_array($unit, ['inr', 'rs', 'currency'], true) ? ' / ' . $rawUnit : '';

            return '₹' . number_format($num, 2) . $suffix;
        }

        if ($rawUnit !== null) {
            return number_format($num, 2) . ' ' . $rawUnit;
        }

        return number_format($num, 2) . ' (unit unspecified)';
    }

    public function reviews()
    {
        return $this->hasMany(DatasetReview::class);
    }

    public function approvedReviews()
    {
        return $this->hasMany(DatasetReview::class)->where('is_approved', true);
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->title ?: ($this->product?->name ?? 'Dataset #' . $this->id);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeExcludingDemonstration($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('provenance_type')
                ->orWhere('provenance_type', '!=', 'demonstration');
        });
    }

    public function scopeDemonstration($query)
    {
        return $query->where('provenance_type', 'demonstration');
    }
}
