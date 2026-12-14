<?php

namespace App\Policies;

use App\Models\MarketWatchlist;
use App\Models\User;

class MarketWatchlistPolicy
{
    public function delete(User $user, MarketWatchlist $watchlist): bool
    {
        return $watchlist->user_id === $user->id;
    }
}
