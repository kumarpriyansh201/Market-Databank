<?php

namespace App\Http\Controllers;

use App\Models\MarketData;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $includeDemo = $request->boolean('include_demo');
        $demoExcludedCount = $includeDemo ? 0 : MarketData::approved()->demonstration()->count();
        $scopeQuery = fn () => MarketData::approved()->when(!$includeDemo, fn ($q) => $q->excludingDemonstration());

        $categories = Category::where('is_active', true)->get();
        $locations = Location::all();
        $products = Product::where('is_active', true)->get();

        // Price trends (last 30 days)
        $priceTrends = $scopeQuery()
            ->where('data_date', '>=', now()->subDays(30))
            ->select('data_date', DB::raw('AVG(price) as avg_price'))
            ->groupBy('data_date')
            ->orderBy('data_date')
            ->get();

        // Category distribution
        $categoryDistribution = $scopeQuery()
            ->select('category_id', DB::raw('COUNT(*) as count'))
            ->groupBy('category_id')
            ->with('category')
            ->get();

        // Top products by data points
        $topProducts = $scopeQuery()
            ->select('product_id', DB::raw('COUNT(*) as count'), DB::raw('AVG(price) as avg_price'))
            ->groupBy('product_id')
            ->with('product')
            ->orderByDesc('count')
            ->take(10)
            ->get();

        // Location-wise average prices
        $locationPrices = $scopeQuery()
            ->select('location_id', DB::raw('AVG(price) as avg_price'), DB::raw('COUNT(*) as count'))
            ->groupBy('location_id')
            ->with('location')
            ->get();

        // Demand vs supply overview
        $demandSupply = $scopeQuery()
            ->select(
                DB::raw('AVG(demand_level) as avg_demand'),
                DB::raw('AVG(supply_level) as avg_supply')
            )
            ->first();

        return view('analytics.index', compact(
            'categories', 'locations', 'products',
            'priceTrends', 'categoryDistribution', 'topProducts',
            'locationPrices', 'demandSupply', 'includeDemo', 'demoExcludedCount'
        ));
    }

    public function chartData(Request $request)
    {
        $type = $request->get('type', 'price_trend');
        $includeDemo = $request->boolean('include_demo');
        $baseApproved = fn () => MarketData::approved()->when(!$includeDemo, fn ($q) => $q->excludingDemonstration());

        switch ($type) {
            case 'price_trend':
                $productId = $request->get('product_id');
                $locationId = $request->get('location_id');
                $range = $request->get('range', 'auto');

                $baseQuery = $baseApproved();
                if ($productId) {
                    $baseQuery->where('product_id', $productId);
                }
                if ($locationId) {
                    $baseQuery->where('location_id', $locationId);
                }

                $isFallback = false;
                $rangeLabel = 'All Available Data';

                $query = (clone $baseQuery);
                if (in_array($range, ['30', '90', '365'], true)) {
                    $days = (int) $range;
                    $query->where('data_date', '>=', now()->subDays($days));
                    $rangeLabel = "Last {$days} Days";
                } elseif ($range === 'auto') {
                    $recentQuery = (clone $baseQuery)->where('data_date', '>=', now()->subDays(90));
                    if ($recentQuery->exists()) {
                        $query = $recentQuery;
                        $rangeLabel = 'Last 90 Days';
                    } else {
                        $latestDate = (clone $baseQuery)->max('data_date');
                        if ($latestDate) {
                            $cutoff = \Carbon\Carbon::parse($latestDate)->subDays(90);
                            $query = (clone $baseQuery)->where('data_date', '>=', $cutoff);
                            $isFallback = true;
                            $rangeLabel = 'Historical (' . $cutoff->format('M d, Y') . ' – ' . \Carbon\Carbon::parse($latestDate)->format('M d, Y') . ')';
                        }
                    }
                }

                $data = $query
                    ->select('data_date', DB::raw('AVG(price) as avg_price'))
                    ->groupBy('data_date')
                    ->orderBy('data_date')
                    ->get();

                return response()->json([
                    'labels' => $data->pluck('data_date')->map(fn ($d) => \Carbon\Carbon::parse($d)->format('M d, Y')),
                    'data' => $data->pluck('avg_price')->map(fn ($v) => round((float) $v, 2)),
                    'is_fallback' => $isFallback,
                    'range_label' => $rangeLabel,
                ]);

            case 'category_pie':
                $data = $baseApproved()
                    ->select('category_id', DB::raw('COUNT(*) as count'))
                    ->groupBy('category_id')
                    ->with('category')
                    ->get();

                return response()->json([
                    'labels' => $data->map(fn($d) => $d->category->name ?? 'Unknown'),
                    'data' => $data->pluck('count'),
                ]);

            case 'demand_supply':
                $data = $baseApproved()
                    ->select(
                        'product_id',
                        DB::raw('AVG(demand_level) as avg_demand'),
                        DB::raw('AVG(supply_level) as avg_supply')
                    )
                    ->groupBy('product_id')
                    ->with('product')
                    ->take(10)
                    ->get();

                return response()->json([
                    'labels' => $data->map(fn($d) => $d->product->name ?? 'Unknown'),
                    'demand' => $data->pluck('avg_demand'),
                    'supply' => $data->pluck('avg_supply'),
                ]);

            default:
                return response()->json([]);
        }
    }
}
