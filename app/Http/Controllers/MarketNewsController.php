<?php

namespace App\Http\Controllers;

use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Services\Markets\MarketSyncService;
use Illuminate\Http\Request;

class MarketNewsController extends Controller
{
    public function __construct(
        private MarketSyncService $syncService,
    ) {
    }

    public function index(Request $request)
    {
        $this->syncService->ensureCatalogueSeeded();

        $category = (string) $request->get('category', 'all');
        $search = trim((string) $request->get('search', ''));

        $query = MarketNews::query()->orderByDesc('published_at')->orderByDesc('id');

        if ($category !== 'all' && array_key_exists($category, MarketNews::CATEGORIES)) {
            $query->where('category', $category);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('publisher', 'like', "%{$search}%");
            });
        }

        $articles = $query->paginate(12)->withQueryString();
        $newsProvider = MarketProvider::query()->where('provider_key', 'rss_news')->first();

        return view('news.index', [
            'articles' => $articles,
            'categories' => MarketNews::CATEGORIES,
            'selectedCategory' => $category,
            'search' => $search,
            'newsProvider' => $newsProvider,
        ]);
    }
}
