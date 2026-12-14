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

        $capabilities = $this->registry->capabilitiesMatrix();

        return view('admin.providers', compact('providers', 'capabilities'));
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
