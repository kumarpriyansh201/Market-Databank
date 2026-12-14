<?php

namespace App\Policies;

use App\Models\MarketData;
use App\Models\User;

class MarketDataPolicy
{
    public function view(User $user, MarketData $marketData): bool
    {
        if ($marketData->status === 'approved') {
            return true;
        }

        if ($marketData->status === 'draft') {
            return $marketData->user_id === $user->id;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isContributor() && $marketData->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isContributor();
    }

    public function update(User $user, MarketData $marketData): bool
    {
        if ($user->isAdmin()) {
            return $marketData->status !== 'draft' || $marketData->user_id === $user->id;
        }

        return $user->isContributor() && $marketData->user_id === $user->id;
    }

    public function delete(User $user, MarketData $marketData): bool
    {
        return $this->update($user, $marketData);
    }
}
