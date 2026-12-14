<?php

namespace App\Policies;

use App\Models\DatasetReview;
use App\Models\User;

class DatasetReviewPolicy
{
    public function update(User $user, DatasetReview $review): bool
    {
        return $review->user_id === $user->id;
    }

    public function delete(User $user, DatasetReview $review): bool
    {
        return $user->isAdmin() || $review->user_id === $user->id;
    }

    public function moderate(User $user, DatasetReview $review): bool
    {
        return $user->isAdmin();
    }
}
