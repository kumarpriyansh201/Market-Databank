<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'has_local_password', 'role', 'phone', 'avatar', 'bio', 'is_active', 'google_id', 'email_verified_at',
    ];

    protected $attributes = [
        'role' => 'viewer',
        'is_active' => true,
        'has_local_password' => true,
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'has_local_password' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isContributor(): bool
    {
        return $this->role === 'contributor';
    }

    public function isUser(): bool
    {
        return $this->role === 'viewer';
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'admin' => 'Admin',
            'contributor' => 'Contributor',
            default => 'User',
        };
    }

    public function marketData()
    {
        return $this->hasMany(MarketData::class);
    }

    public function savedDatasets()
    {
        return $this->belongsToMany(MarketData::class, 'saved_datasets')
            ->withTimestamps();
    }

    public function datasetInteractions()
    {
        return $this->hasMany(DatasetInteraction::class);
    }

    public function reports()
    {
        return $this->hasMany(Report::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function userNotifications()
    {
        return $this->hasMany(UserNotification::class);
    }

    public function unreadNotifications()
    {
        return $this->userNotifications()->where('is_read', false);
    }

    public function datasetReviews()
    {
        return $this->hasMany(DatasetReview::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    public function marketWatchlists()
    {
        return $this->hasMany(MarketWatchlist::class);
    }

    public function watchlistAssets()
    {
        return $this->belongsToMany(MarketAsset::class, 'market_watchlists')->withTimestamps();
    }

    public function priceAlerts()
    {
        return $this->hasMany(PriceAlert::class);
    }

    public function aiConversations()
    {
        return $this->hasMany(AiConversation::class);
    }

    public function aiMessages()
    {
        return $this->hasMany(AiMessage::class);
    }
}
