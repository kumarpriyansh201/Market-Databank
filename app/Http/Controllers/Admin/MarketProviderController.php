<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketProvider;
use App\Services\AuditLogger;
use App\Services\Markets\MarketProviderRegistry;
use App\Services\Markets\MarketSyncService;
use Illuminate\Http\Request;

class MarketProviderController extends Controller
{
    public function __construct(
        private MarketSyncService $syncService,
        private MarketProviderRegistry $registry,
    ) {
    }

    public function index()
    {
        $this->syncService->ensureCatalogueSeeded();

        $providers = MarketProvider::query()
            ->orderByDesc('is_enabled')
            ->orderBy('name')
            ->get();

        $providers->each(function (MarketProvider $provider): void {
            $provider->hosted_gate_enabled = $provider->isEnabledForHostedDemo();
            $provider->production_sync_permitted = $provider->allowsProductionSync();
        });

        $capabilities = $this->registry->capabilitiesMatrix();
        $hostedFeatureGates = [
            'Email delivery' => (bool) config('hosted_demo.email_enabled'),
            'Private uploads' => (bool) config('hosted_demo.uploads_enabled'),
            'AI assistant' => (bool) config('ai.enabled'),
            'Market feed master' => (bool) config('hosted_demo.market_feeds_enabled'),
            'Scheduled synchronization' => (bool) config('hosted_demo.scheduling_enabled'),
            'Resend API transport ready' => config('mail.default') === 'resend'
                && filled(config('services.resend.key'))
                && filled(config('mail.from.address')),
            'Private Supabase Storage ready' => app(\App\Services\SupabasePrivateStorage::class)->configured(),
        ];

        $providerGates = collect(config('hosted_demo.providers', []))
            ->map(fn ($enabled, $key) => [
                'key' => $key,
                'enabled' => (bool) $enabled,
                'provider' => $providers->firstWhere('provider_key', $key),
            ])->values();

        return view('admin.providers', compact('providers', 'capabilities', 'hostedFeatureGates', 'providerGates'));
    }

    public function toggle(Request $request, MarketProvider $provider)
    {
        $provider->update([
            'is_enabled' => !$provider->is_enabled,
        ]);

        AuditLogger::log(
            'provider.toggled',
            "{$provider->name} was " . ($provider->is_enabled ? 'enabled' : 'disabled'),
            'MarketProvider',
            $provider->id,
            [
                'provider_key' => $provider->provider_key,
                'is_enabled' => $provider->is_enabled,
            ],
            $request->user(),
            $request
        );

        return back()->with('success', "{$provider->name} has been " . ($provider->is_enabled ? 'enabled' : 'disabled') . '.');
    }

    public function sync(Request $request, MarketProvider $provider)
    {
        $result = $this->syncService->syncProvider($provider->provider_key, force: true);

        AuditLogger::log(
            'provider.manual_sync',
            "Manual sync for {$provider->name} ({$result['status']})",
            'MarketProvider',
            $provider->id,
            [
                'provider_key' => $provider->provider_key,
                'status' => $result['status'],
                'updated_quotes' => $result['updated_quotes'],
                'alerts_triggered' => $result['alerts_triggered'],
            ],
            $request->user(),
            $request
        );

        if ($result['status'] === 'failed' || $result['status'] === 'unconfigured' || $result['status'] === 'disabled') {
            return back()->with('error', "{$provider->name}: {$result['error']}");
        }

        return back()->with('success', "{$provider->name} synchronized ({$result['updated_quotes']} item(s) updated, {$result['alerts_triggered']} alert(s) triggered).");
    }
}
