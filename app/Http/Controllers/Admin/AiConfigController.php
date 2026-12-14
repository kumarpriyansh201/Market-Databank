<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiProviderStatus;
use App\Services\Ai\AiProviderRegistry;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class AiConfigController extends Controller
{
    public function __construct(
        private AiProviderRegistry $registry,
    ) {
    }

    public function index()
    {
        $this->registry->ensureSeeded();

        $statuses = AiProviderStatus::query()
            ->orderByRaw("CASE WHEN provider_key = ? THEN 0 ELSE 1 END", [$this->registry->resolveActiveKey()])
            ->orderBy('name')
            ->get();

        $availability = $this->registry->isAiGloballyAvailable();
        $limits = [
            'rate_limit_per_minute' => (int) config('ai.rate_limit_per_minute', 10),
            'daily_user_quota' => (int) config('ai.daily_user_quota', 50),
            'max_input_length' => (int) config('ai.max_input_length', 1500),
            'max_output_tokens' => (int) config('ai.max_output_tokens', 1200),
            'context_message_limit' => (int) config('ai.context_message_limit', 12),
            'retention_days' => (int) config('ai.retention_days', 90),
        ];

        return view('admin.ai', [
            'statuses' => $statuses,
            'activeKey' => $this->registry->resolveActiveKey(),
            'globallyEnabled' => (bool) config('ai.enabled', true),
            'availability' => $availability,
            'limits' => $limits,
        ]);
    }

    public function toggle(Request $request, AiProviderStatus $providerStatus)
    {
        $providerStatus->update([
            'is_enabled' => !$providerStatus->is_enabled,
        ]);

        AuditLogger::log(
            'ai.provider_toggled',
            "{$providerStatus->name} was " . ($providerStatus->is_enabled ? 'enabled' : 'disabled') . ' by admin.',
            'AiProviderStatus',
            $providerStatus->id,
            [
                'provider_key' => $providerStatus->provider_key,
                'is_enabled' => $providerStatus->is_enabled,
            ],
            $request->user(),
            $request
        );

        return back()->with('success', "{$providerStatus->name} has been " . ($providerStatus->is_enabled ? 'enabled' : 'disabled') . '.');
    }
}
