<?php

namespace App\Http\Controllers;

use App\Models\MarketAsset;
use App\Models\MarketWatchlist;
use Illuminate\Http\Request;

class WatchlistController extends Controller
{
    public function index(Request $request)
    {
        $items = MarketWatchlist::query()
            ->where('user_id', $request->user()->id)
            ->with('asset.latestQuote')
            ->latest()
            ->get();

        $availableAssets = MarketAsset::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('watchlist.index', compact('items', 'availableAssets'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'market_asset_id' => 'required|exists:market_assets,id',
        ]);

        $entry = MarketWatchlist::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'market_asset_id' => (int) $validated['market_asset_id'],
        ]);

        return back()->with('success', $entry->wasRecentlyCreated
            ? 'Asset added to your personal watchlist.'
            : 'Asset is already in your watchlist.');
    }

    public function toggle(Request $request, MarketAsset $asset)
    {
        $existing = MarketWatchlist::query()
            ->where('user_id', $request->user()->id)
            ->where('market_asset_id', $asset->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $message = "{$asset->symbol} removed from your watchlist.";
        } else {
            MarketWatchlist::create([
                'user_id' => $request->user()->id,
                'market_asset_id' => $asset->id,
            ]);
            $message = "{$asset->symbol} added to your watchlist.";
        }

        return back()->with('success', $message);
    }

    public function destroy(MarketWatchlist $watchlist)
    {
        $this->authorize('delete', $watchlist);
        $watchlist->delete();

        return back()->with('success', 'Asset removed from watchlist.');
    }
}
