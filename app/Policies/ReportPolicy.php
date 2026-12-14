<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function view(User $user, Report $report): bool
    {
        if ($report->status === 'approved') {
            return true;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isContributor() && $report->user_id === $user->id;
    }

    public function download(User $user, Report $report): bool
    {
        return $this->view($user, $report);
    }

    public function downloadUpload(User $user, Report $report): bool
    {
        if ($user->isAdmin() || $report->user_id === $user->id) {
            return true;
        }

        return $report->status === 'approved';
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isContributor();
    }

    public function delete(User $user, Report $report): bool
    {
        return $user->isAdmin() || $report->user_id === $user->id;
    }
}
