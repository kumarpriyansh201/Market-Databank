<?php

namespace App\Services\Ai;

use App\Models\AuditLog;
use App\Models\User;

class AiExternalProcessingConsent
{
    public function acceptedAt(User $user): ?\Illuminate\Support\Carbon
    {
        $entry = AuditLog::query()
            ->where('user_id', $user->id)
            ->whereIn('action', ['ai.external_processing_consent', 'ai.external_processing_consent_revoked'])
            ->latest('id')
            ->first();

        if (!$entry || $entry->action !== 'ai.external_processing_consent' || !($entry->metadata['accepted'] ?? false)) {
            return null;
        }

        return $entry->created_at;
    }

    public function hasAccepted(User $user): bool
    {
        return $this->acceptedAt($user) !== null;
    }
}
