<?php

namespace App\Http\Controllers;

use App\Models\MarketAsset;
use App\Models\PriceAlert;
use Illuminate\Http\Request;

class PriceAlertController extends Controller
{
    public function index(Request $request)
    {
        $alerts = PriceAlert::query()
            ->where('user_id', $request->user()->id)
            ->with('asset.latestQuote')
            ->latest()
            ->get();

        $assets = MarketAsset::query()
            ->where('is_active', true)
            ->with('latestQuote')
            ->orderBy('name')
            ->get();

        return view('alerts.index', compact('alerts', 'assets'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'market_asset_id' => 'required|exists:market_assets,id',
            'condition' => 'required|in:above,below',
            'target_price' => 'required|numeric|gt:0',
            'cooldown_minutes' => 'nullable|integer|min:5|max:1440',
            'notify_email' => 'nullable|boolean',
        ]);

        $wantsEmail = $request->boolean('notify_email');
        if ($wantsEmail && config('hosted_demo.enabled') && !config('hosted_demo.email_enabled', false)) {
            return response()->view('errors.hosted-demo-feature', ['feature' => 'Email delivery'], 503);
        }

        if ($wantsEmail && !$request->user()->hasVerifiedEmail()) {
            return back()->withErrors([
                'notify_email' => 'Please verify your email address before enabling optional email alerts.',
            ]);
        }

        PriceAlert::create([
            'user_id' => $request->user()->id,
            'market_asset_id' => (int) $validated['market_asset_id'],
            'condition' => $validated['condition'],
            'target_price' => (float) $validated['target_price'],
            'cooldown_minutes' => (int) ($validated['cooldown_minutes'] ?? config('markets.alert_cooldown_minutes', 60)),
            'is_active' => true,
            'notify_email' => $wantsEmail,
        ]);

        return back()->with('success', $wantsEmail
            ? 'Price alert created with optional email delivery enabled.'
            : 'Price alert created. Alerts trigger in-app when a sufficiently fresh quote crosses your target.');
    }

    public function toggle(PriceAlert $alert)
    {
        $this->authorize('update', $alert);

        $alert->update([
            'is_active' => !$alert->is_active,
        ]);

        return back()->with('success', $alert->is_active ? 'Price alert activated.' : 'Price alert paused.');
    }

    public function destroy(PriceAlert $alert)
    {
        $this->authorize('delete', $alert);
        $alert->delete();

        return back()->with('success', 'Price alert deleted.');
    }
}
