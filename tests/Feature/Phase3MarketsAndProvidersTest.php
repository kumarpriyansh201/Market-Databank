<?php

namespace Tests\Feature;

use App\Contracts\MarketIntelligenceContextInterface;
use App\Models\Category;
use App\Models\ExternalMarketQuote;
use App\Models\Location;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Models\Product;
use App\Models\User;
use App\Services\Markets\MarketSyncService;
use App\Services\Markets\Providers\RssNewsProvider;
use App\Services\Markets\UrlSafetyValidator;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase3MarketsAndProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
        Cache::flush();
        foreach (array_keys(config('markets.providers', [])) as $key) {
            RateLimiter::clear("market_outbound:{$key}");
        }
    }

    public function test_provider_normalization_precision_and_missing_values_never_become_zero(): void
    {
        Http::fake([
            'api.frankfurter.dev/*' => Http::response([
                'base' => 'USD',
                'rates' => [
                    '2026-12-09' => ['INR' => 92.5000],
                    '2026-12-10' => ['INR' => 92.7800],
                ],
            ], 200),
            'api.gold-api.com/price/BTC' => Http::response([
                'symbol' => 'BTC', 'name' => 'Bitcoin', 'currency' => 'USD', 'price' => 46773.02,
                'updatedAt' => '2026-12-11T13:16:25Z',
            ], 200),
            'api.gold-api.com/price/ETH' => Http::response([
                'symbol' => 'ETH', 'name' => 'Ethereum', 'currency' => 'USD', 'price' => 3700.50,
                'updatedAt' => '2026-12-11T13:16:25Z',
            ], 200),
            'api.gold-api.com/price/XAU' => Http::response([
                'symbol' => 'XAU',
                'name' => 'Gold',
                'currency' => 'USD',
                'price' => 3721.65,
                'updatedAt' => '2026-12-11T13:16:25Z',
            ], 200),
        ]);

        $sync = app(MarketSyncService::class);
        $sync->syncProvider('frankfurter', true);
        $sync->syncProvider('gold_api', true);

        $usdInr = MarketAsset::where('symbol', 'USD-INR')->with('latestQuote')->first();
        $this->assertNotNull($usdInr->latestQuote);
        $this->assertEqualsWithDelta(92.78, $usdInr->latestQuote->price, 0.0001);
        $this->assertEquals('end_of_day', $usdInr->latestQuote->freshness_status);
        $this->assertNull($usdInr->latestQuote->open_price); // Missing OHLC must stay null, never 0.0

        $btc = MarketAsset::where('symbol', 'BTC-USD')->with('latestQuote')->first();
        $this->assertEqualsWithDelta(46773.02, $btc->latestQuote->price, 0.01);
        $this->assertEquals('real_time', $btc->latestQuote->freshness_status);
        $this->assertSame('gold_api', $btc->latestQuote->provider_key);
        $this->assertSame('Gold-API Spot', $btc->latestQuote->source_name);

        $gold = MarketAsset::where('symbol', 'XAU-USD')->with('latestQuote')->first();
        $this->assertEqualsWithDelta(3721.65, $gold->latestQuote->price, 0.01);
        $this->assertNull($gold->latestQuote->percentage_change);
        $this->assertNull($gold->latestQuote->volume);
    }

    public function test_ecb_direct_eur_series_preserves_reported_observations_and_rejects_cross_rates(): void
    {
        $csv = "KEY,FREQ,CURRENCY,CURRENCY_DENOM,EXR_TYPE,EXR_SUFFIX,TIME_PERIOD,OBS_VALUE\n"
            . "EXR.D.USD.EUR.SP00.A,D,USD,EUR,SP00,A,2026-12-14,1.1712\n"
            . "EXR.D.USD.EUR.SP00.A,D,USD,EUR,SP00,A,2026-12-15,1.1734\n";
        Http::fake(['data-api.ecb.europa.eu/service/data/EXR/D.USD.EUR.SP00.A*' => Http::response($csv, 200)]);

        $adapter = app(\App\Services\Markets\MarketProviderRegistry::class)->get('ecb_reference');
        $this->assertNotNull($adapter);
        $asset = new MarketAsset([
            'symbol' => 'EUR-USD', 'provider_symbol' => 'EUR:USD', 'name' => 'Euro / US Dollar',
            'category' => 'currency', 'currency' => 'USD', 'precision' => 4,
        ]);
        $quote = $adapter->fetchQuote('EUR-USD', 'USD', $asset);
        $this->assertNotNull($quote);
        $this->assertSame('ecb_reference', $quote->providerKey);
        $this->assertSame('Source: ECB statistics', $quote->source);
        $this->assertEqualsWithDelta(1.1734, $quote->price, 0.00001);
        $this->assertNull($quote->percentageChange); // Do not derive a modified statistic.
        $this->assertSame('2026-12-15', $quote->meta['reference_date']);
        $history = $adapter->fetchHistory('EUR-USD', '1d', 2, $asset);
        $this->assertCount(2, $history);
        $this->assertSame(1.1734, $history[1]['close']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'EXR/D.USD.EUR.SP00.A')
            && $request->hasHeader('Accept', 'text/csv'));

        Http::assertSentCount(2);
    }

    public function test_ecb_adapter_does_not_synthesize_non_eur_cross_rates(): void
    {
        Http::fake();
        $adapter = app(\App\Services\Markets\MarketProviderRegistry::class)->get('ecb_reference');
        $this->assertNull($adapter->fetchQuote('USD-INR'));
        $this->assertSame([], $adapter->fetchHistory('USD-INR'));
        Http::assertNothingSent();
    }

    public function test_provider_migration_moves_bitcoin_and_ethereum_to_gold_api_without_deleting_quotes(): void
    {
        $btc = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        $eth = MarketAsset::where('symbol', 'ETH-USD')->firstOrFail();
        $btc->update(['provider_symbol' => 'BTCUSDT', 'exchange' => 'Binance / CoinGecko', 'primary_provider' => 'binance_public', 'fallback_provider' => 'coingecko']);
        $eth->update(['provider_symbol' => 'ETHUSDT', 'exchange' => 'Binance / CoinGecko', 'primary_provider' => 'binance_public', 'fallback_provider' => 'coingecko']);

        $existingQuote = ExternalMarketQuote::create([
            'market_asset_id' => $btc->id,
            'provider_key' => 'binance_public',
            'price' => 45000.00,
            'currency' => 'USD',
            'source_name' => 'Previous provider observation',
            'freshness_status' => 'stale',
            'retrieved_at' => now()->subDay(),
            'is_latest' => true,
        ]);

        $migration = require database_path('migrations/2026_12_16_090000_add_ecb_reference_market_provider.php');
        $migration->up();

        $this->assertDatabaseHas('market_assets', ['id' => $btc->id, 'provider_symbol' => 'BTC', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'exchange' => 'Gold-API Spot']);
        $this->assertDatabaseHas('market_assets', ['id' => $eth->id, 'provider_symbol' => 'ETH', 'primary_provider' => 'gold_api', 'fallback_provider' => null, 'exchange' => 'Gold-API Spot']);
        $this->assertDatabaseHas('external_market_quotes', ['id' => $existingQuote->id, 'provider_key' => 'binance_public', 'price' => 45000.00]);
    }

    public function test_api_failure_and_rate_limit_mark_existing_quote_stale_and_preserve_cache_safely(): void
    {
        $gold = MarketAsset::where('symbol', 'XAU-USD')->first();
        ExternalMarketQuote::create([
            'market_asset_id' => $gold->id,
            'provider_key' => 'gold_api',
            'price' => 3700.00,
            'currency' => 'USD',
            'source_name' => 'Gold-API Spot',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now()->subMinutes(5),
            'retrieved_at' => now()->subMinutes(5),
            'is_latest' => true,
        ]);
        // Keep the fixture focused on the one asset whose stale transition is asserted.
        MarketAsset::query()->where('primary_provider', 'gold_api')->whereKeyNot($gold->id)->update(['is_active' => false]);

        Http::fake([
            'api.gold-api.com/*' => Http::response(['message' => 'Too Many Requests'], 429, ['Retry-After' => '60']),
        ]);

        $sync = app(MarketSyncService::class);
        $res = $sync->syncProvider('gold_api', true);

        $this->assertEquals('failed', $res['status']);
        $provider = MarketProvider::where('provider_key', 'gold_api')->first();
        $this->assertSame(0, $provider->rate_limit_remaining);
        $this->assertGreaterThan(0, $provider->consecutive_failures);

        $latestGold = $gold->fresh()->latestQuote;
        $this->assertEquals('stale', $latestGold->freshness_status);
        $this->assertEqualsWithDelta(3700.00, $latestGold->price, 0.01);
    }

    public function test_stale_detection_by_timestamp_marks_old_quote_stale(): void
    {
        $btc = MarketAsset::where('symbol', 'BTC-USD')->first();
        $quote = ExternalMarketQuote::create([
            'market_asset_id' => $btc->id,
            'provider_key' => 'binance_public',
            'price' => 45000.00,
            'currency' => 'USD',
            'source_name' => 'Binance Public Data',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now()->subHours(2),
            'retrieved_at' => now()->subHours(2),
            'is_latest' => true,
        ]);

        $this->assertEquals('stale', $quote->resolvedFreshness());
        $this->assertFalse($quote->isSufficientlyFreshForAlerts());
    }

    public function test_historical_chart_and_cache_endpoints_respect_provider_support(): void
    {
        Http::fake([
            'api.frankfurter.dev/*' => Http::response([
                'base' => 'USD',
                'rates' => [
                    now()->subDays(3)->toDateString() => ['INR' => 92.40],
                    now()->subDays(2)->toDateString() => ['INR' => 92.60],
                    now()->subDays(1)->toDateString() => ['INR' => 92.78],
                ],
            ], 200),
        ]);

        // Permitted history provider returns chart points
        $res = $this->getJson(route('markets.history', ['symbol' => 'USD-INR', 'range' => '30d']));
        $res->assertOk()
            ->assertJsonPath('supported', true)
            ->assertJsonCount(3, 'labels');

        // Second request uses cache cleanly without hitting HTTP again
        Http::assertSentCount(1);
        $this->getJson(route('markets.history', ['symbol' => 'USD-INR', 'range' => '30d']))->assertOk();
        Http::assertSentCount(1);

        // Keyless spot-only metal returns honest unsupported history status
        $this->getJson(route('markets.history', ['symbol' => 'XAU-USD']))
            ->assertOk()
            ->assertJsonPath('supported', false)
            ->assertJsonCount(0, 'data');

        // Ticker endpoint is cached across visitors
        $this->getJson(route('markets.ticker-data'))
            ->assertOk()
            ->assertJsonStructure(['generated_at', 'items']);
    }

    public function test_news_deduplication_and_ssrf_xss_url_validation(): void
    {
        $this->assertFalse(UrlSafetyValidator::isSafeExternalUrl('javascript:alert(1)'));
        $this->assertFalse(UrlSafetyValidator::isSafeExternalUrl('http://127.0.0.1/secret'));
        $this->assertFalse(UrlSafetyValidator::isSafeExternalUrl('http://192.168.1.5/admin'));
        $this->assertFalse(UrlSafetyValidator::isSafeExternalUrl('http://localhost:8000/admin'));
        $this->assertTrue(UrlSafetyValidator::isSafeExternalUrl('https://www.livemint.com/markets/test-story'));
        $this->assertNull(UrlSafetyValidator::sanitizeImageUrl('http://example.com/non-https.jpg'));

        $rss = app(RssNewsProvider::class);
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
  <channel>
    <item>
      <title><![CDATA[Markets Rally <b>Today</b>]]></title>
      <link>https://www.livemint.com/markets/story-1</link>
      <description><![CDATA[<script>alert(1)</script>Equities gained across sectors.]]></description>
      <pubDate>Thu, 10 Dec 2026 10:00:00 +0000</pubDate>
    </item>
    <item>
      <title>Blocked SSRF Item</title>
      <link>http://127.0.0.1/internal</link>
      <description>Should not parse.</description>
    </item>
  </channel>
</rss>
XML;

        $parsed = $rss->parseRssXml($xml, 'LiveMint', 'stock_market');
        $this->assertCount(1, $parsed);
        $this->assertEquals('Markets Rally Today', $parsed[0]['title']);
        $this->assertStringNotContainsString('<script>', (string) $parsed[0]['summary']);

        // Deduplication in DB via url_hash
        $url = 'https://www.livemint.com/markets/story-dedup';
        MarketNews::create([
            'url_hash' => hash('sha256', $url),
            'title' => 'First',
            'summary' => 'Summary',
            'publisher' => 'LiveMint',
            'category' => 'stock_market',
            'url' => $url,
            'published_at' => now(),
            'retrieved_at' => now(),
        ]);

        Http::fake([
            '*' => Http::response(str_replace('story-1', 'story-dedup', $xml), 200),
        ]);

        $syncRes = app(MarketSyncService::class)->syncNews(true);
        $this->assertEquals('ok', $syncRes['status']);
        $this->assertEquals(0, $syncRes['inserted']);
        $this->assertGreaterThanOrEqual(1, $syncRes['skipped_duplicates']);
    }

    public function test_ai_context_enforces_rbac_and_never_exposes_unauthorized_drafts(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $contribA = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $contribB = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);

        $cat = Category::create(['name' => 'Macro', 'slug' => 'macro', 'is_active' => true]);
        $loc = Location::create(['name' => 'Mumbai', 'state' => 'MH', 'slug' => 'mumbai']);
        $prod = Product::create(['name' => 'Wheat', 'slug' => 'wheat', 'category_id' => $cat->id, 'unit' => 'quintal', 'is_active' => true]);

        $draft = MarketData::create([
            'user_id' => $contribA->id,
            'title' => 'Secret Draft Dataset',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 2500,
            'min_price' => 2400,
            'max_price' => 2600,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => now()->toDateString(),
            'status' => 'draft',
        ]);

        $approved = MarketData::create([
            'user_id' => $contribA->id,
            'title' => 'Public Approved Dataset',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 2600,
            'min_price' => 2500,
            'max_price' => 2700,
            'demand_level' => 4,
            'supply_level' => 3,
            'data_date' => now()->toDateString(),
            'status' => 'approved',
        ]);

        /** @var MarketIntelligenceContextInterface $context */
        $context = app(MarketIntelligenceContextInterface::class);

        $this->assertNull($context->getAuthorizedDatasetContext($viewer, $draft->id));
        $this->assertNull($context->getAuthorizedDatasetContext($contribB, $draft->id));
        $this->assertNull($context->getAuthorizedDatasetContext($admin, $draft->id));
        $this->assertNotNull($context->getAuthorizedDatasetContext($contribA, $draft->id));
        $this->assertNotNull($context->getAuthorizedDatasetContext($viewer, $approved->id));

        $viewerList = $context->searchAuthorizedDatasets($viewer);
        $this->assertCount(1, $viewerList->items());
        $this->assertEquals($approved->id, $viewerList->items()[0]->id);
    }

    public function test_twelve_data_licensing_restricts_public_display_and_export_while_allowing_authenticated_evaluation(): void
    {
        Config::set('services.twelve_data.key', 'td-test-key');

        Http::fake([
            'api.twelvedata.com/quote*' => Http::response([
                'symbol' => 'AAPL',
                'name' => 'Apple Inc.',
                'exchange' => 'NASDAQ',
                'currency' => 'USD',
                'close' => '341.02',
                'change' => '-0.41',
                'percent_change' => '-0.12',
                'datetime' => '2026-12-11',
                'is_market_open' => true,
            ], 200),
            'api.twelvedata.com/time_series*' => Http::response([
                'status' => 'ok',
                'values' => [
                    ['datetime' => '2026-12-10', 'open' => '340', 'high' => '342', 'low' => '339', 'close' => '341.43'],
                    ['datetime' => '2026-12-11', 'open' => '341', 'high' => '343', 'low' => '340', 'close' => '341.02'],
                ],
            ], 200),
        ]);

        $aapl = MarketAsset::where('symbol', 'AAPL')->firstOrFail();
        $dto = app(\App\Services\Markets\MarketProviderRegistry::class)->get('twelve_data')->fetchQuote('AAPL', 'USD', $aapl);
        $this->assertNotNull($dto);
        $this->assertEqualsWithDelta(341.02, $dto->price, 0.01);
        app(MarketSyncService::class)->persistQuote($aapl, $dto);

        // Anonymous guest MUST NOT see Twelve Data price on ticker, detail page, or history JSON (public_display_permitted = false)
        $this->getJson(route('markets.history', 'AAPL'))->assertForbidden();
        $this->get(route('markets.show', 'AAPL'))
            ->assertOk()
            ->assertSee('Sign in for permitted local evaluation')
            ->assertDontSee('$341.02');

        $tickerGuest = $this->getJson(route('markets.ticker-data'))->assertOk();
        $aaplItem = collect($tickerGuest->json('items'))->firstWhere('symbol', 'AAPL');
        $this->assertNull($aaplItem['price']);

        // Authenticated user CAN view evaluation quote & chart, while CSV export remains blocked (403)
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($viewer)->get(route('markets.show', 'AAPL'))
            ->assertOk()
            ->assertSee('$341.02');
        Date::setTestNow('2026-12-12 12:00:00');
        try {
            $this->actingAs($viewer)->getJson(route('markets.history', 'AAPL'))
                ->assertOk()
                ->assertJsonPath('supported', true)
                ->assertJsonCount(2, 'labels');
        } finally {
            Date::setTestNow();
        }
        $this->actingAs($viewer)->get(route('markets.export', ['symbol' => 'AAPL', 'format' => 'csv']))
            ->assertForbidden();
    }

    public function test_finnhub_licensing_restrictions_and_error_payloads_are_handled_safely(): void
    {
        Config::set('services.finnhub.key', 'fh-test-key');

        Http::fake([
            'finnhub.io/api/v1/quote?symbol=AAPL' => Http::response([
                'c' => 339.36,
                'd' => -2.07,
                'dp' => -0.6063,
                'h' => 341.50,
                'l' => 337.90,
                'o' => 340.10,
                'pc' => 341.43,
                't' => now()->timestamp,
            ], 200),
            'finnhub.io/api/v1/quote?symbol=RELIANCE.NS' => Http::response([
                'error' => "You don't have access to this resource.",
            ], 403),
            'finnhub.io/api/v1/quote?symbol=%5EGSPC' => Http::response([
                'error' => 'Market data subscription required for CFD indices.',
            ], 200),
        ]);

        $adapter = app(\App\Services\Markets\MarketProviderRegistry::class)->get('finnhub');
        $this->assertFalse($adapter->supportsHistory());
        $this->assertSame([], $adapter->fetchHistory('AAPL', '1d', 30));
        $this->assertNull($adapter->fetchQuote('RELIANCE.NS', 'INR'));
        $this->assertNull($adapter->fetchQuote('^GSPC', 'USD'));

        $aapl = MarketAsset::where('symbol', 'AAPL')->firstOrFail();
        $dto = $adapter->fetchQuote('AAPL', 'USD', $aapl);
        $this->assertNotNull($dto);
        $this->assertEquals('finnhub', $dto->providerKey);
        $this->assertEqualsWithDelta(339.36, $dto->price, 0.01);
        $this->assertEquals('real_time', $dto->freshnessStatus);

        Http::assertSent(fn ($request) => $request->hasHeader('X-Finnhub-Token', 'fh-test-key')
            && !str_contains($request->url(), 'token='));

        app(MarketSyncService::class)->persistQuote($aapl, $dto);

        // Public guests must NOT see Finnhub prices when public_display_permitted is false
        $this->get(route('markets.show', 'AAPL'))
            ->assertOk()
            ->assertSee('Sign in for permitted local evaluation')
            ->assertDontSee('$339.36');

        // Authenticated viewer CAN view evaluation quote, while CSV export remains blocked (403)
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($viewer)->get(route('markets.show', 'AAPL'))
            ->assertOk()
            ->assertSee('$339.36');
        $this->actingAs($viewer)->get(route('markets.export', ['symbol' => 'AAPL', 'format' => 'csv']))
            ->assertForbidden();
    }

    public function test_finnhub_fallback_triggers_on_primary_failure_without_overwriting_valid_twelve_data_quotes(): void
    {
        Config::set('services.twelve_data.key', 'td-test-key');
        Config::set('services.finnhub.key', 'fh-test-key');

        $aapl = MarketAsset::where('symbol', 'AAPL')->firstOrFail();
        $sync = app(MarketSyncService::class);

        // Seed a fresh valid Twelve Data quote for AAPL
        $sync->persistQuote($aapl, new \App\DTOs\MarketQuoteDTO(
            assetSymbol: 'AAPL',
            assetName: 'Apple Inc.',
            assetCategory: 'global_equity',
            exchange: 'NASDAQ',
            currency: 'USD',
            price: 340.50,
            priceChange: 1.00,
            percentageChange: 0.29,
            source: 'Twelve Data',
            providerTimestamp: now()->subMinutes(2),
            retrievedAt: now()->subMinutes(2),
            freshnessStatus: 'delayed',
            open: 339.50,
            high: 341.00,
            low: 339.00,
            previousClose: 339.50,
            volume: 1000000,
            providerKey: 'twelve_data',
        ));

        Http::fake([
            'finnhub.io/api/v1/quote*' => Http::response([
                'c' => 342.10,
                'd' => 1.60,
                'dp' => 0.47,
                'h' => 343.00,
                'l' => 340.00,
                'o' => 340.50,
                'pc' => 340.50,
                't' => now()->timestamp,
            ], 200),
            'api.twelvedata.com/quote*' => Http::response(['status' => 'error', 'message' => 'Simulated quota limit'], 429),
        ]);

        // 1. Running syncProvider('finnhub') MUST NOT overwrite the fresh Twelve Data quote
        $sync->syncProvider('finnhub', force: true);
        $aapl->refresh();
        $this->assertEquals('twelve_data', $aapl->latestQuote->provider_key);
        $this->assertEqualsWithDelta(340.50, $aapl->latestQuote->price, 0.01);

        // 2. When primary Twelve Data fails (429), syncProvider('twelve_data') falls back cleanly to Finnhub
        $sync->syncProvider('twelve_data', force: true);
        $aapl->refresh();
        $this->assertEquals('finnhub', $aapl->latestQuote->provider_key);
        $this->assertEqualsWithDelta(342.10, $aapl->latestQuote->price, 0.01);
        $this->assertEquals('real_time', $aapl->latestQuote->freshness_status);
    }

    public function test_alpha_vantage_eod_normalization_licensing_and_rate_limit_payloads(): void
    {
        Config::set('services.alpha_vantage.key', 'av-test-key');

        Http::fake([
            'www.alphavantage.co/query*GLOBAL_QUOTE*RELIANCE.BSE*' => Http::response([
                'Global Quote' => [
                    '01. symbol' => 'RELIANCE.BSE',
                    '02. open' => '1321.5000',
                    '03. high' => '1324.9500',
                    '04. low' => '1275.0000',
                    '05. price' => '1277.7500',
                    '06. volume' => '2061488',
                    '07. latest trading day' => '2026-12-10',
                    '08. previous close' => '1321.2000',
                    '09. change' => '-43.4500',
                    '10. change percent' => '-3.2887%',
                ],
            ], 200),
            'www.alphavantage.co/query*TIME_SERIES_DAILY*RELIANCE.BSE*' => Http::response([
                'Time Series (Daily)' => [
                    '2026-12-09' => ['1. open' => '1310', '2. high' => '1325', '3. low' => '1305', '4. close' => '1321.20', '5. volume' => '1800000'],
                    '2026-12-10' => ['1. open' => '1321.5', '2. high' => '1324.95', '3. low' => '1275', '4. close' => '1277.75', '5. volume' => '2061488'],
                ],
            ], 200),
            'www.alphavantage.co/query*GLOBAL_QUOTE*TCS.BSE*' => Http::response([
                'Information' => 'Thank you for using Alpha Vantage! Our standard API rate limit is 25 requests per day.',
            ], 200),
            'www.alphavantage.co/query*GLOBAL_QUOTE*%5ENSEI*' => Http::response([
                'Error Message' => 'Invalid API call.',
            ], 200),
        ]);

        $adapter = app(\App\Services\Markets\MarketProviderRegistry::class)->get('alpha_vantage');
        $reliance = MarketAsset::where('symbol', 'RELIANCE.BSE')->firstOrFail();

        $dto = $adapter->fetchQuote('RELIANCE.BSE', 'INR', $reliance);
        $this->assertNotNull($dto);
        $this->assertEquals('alpha_vantage', $dto->providerKey);
        $this->assertEquals('end_of_day', $dto->freshnessStatus);
        $this->assertEqualsWithDelta(1277.75, $dto->price, 0.01);
        $this->assertEquals('INR', $dto->currency);

        $history = $adapter->fetchHistory('RELIANCE.BSE', '1d', 90, $reliance);
        $this->assertCount(2, $history);
        $this->assertEquals('2026-12-10', $history[1]['date']);
        $this->assertEquals(['30d', '90d'], $adapter->supportedRanges());

        // HTTP 200 Error Message safely returns null; HTTP 200 rate limit notice throws RuntimeException
        $this->assertNull($adapter->fetchQuote('^NSEI', 'INR'));

        $tcs = MarketAsset::where('symbol', 'TCS.BSE')->firstOrFail();
        $this->expectException(\RuntimeException::class);
        $adapter->fetchQuote('TCS.BSE', 'INR', $tcs);
    }

    public function test_alpha_vantage_licensing_and_non_overwriting_fallback_behavior(): void
    {
        Config::set('services.alpha_vantage.key', 'av-test-key');
        Config::set('services.twelve_data.key', 'td-test-key');

        $reliance = MarketAsset::where('symbol', 'RELIANCE.BSE')->firstOrFail();
        $infyNse = MarketAsset::where('symbol', 'INFY.NSE')->firstOrFail();
        $infyBse = MarketAsset::where('symbol', 'INFY.BSE')->firstOrFail();
        $sync = app(MarketSyncService::class);

        // Seed newer valid Twelve Data quote on INFY.NSE (kept separate from INFY.BSE)
        $sync->persistQuote($infyNse, new \App\DTOs\MarketQuoteDTO(
            assetSymbol: 'INFY.NSE',
            assetName: 'Infosys Ltd (NSE)',
            assetCategory: 'indian_equity',
            exchange: 'NSE',
            currency: 'INR',
            price: 1204.00,
            priceChange: -10.00,
            percentageChange: -0.82,
            source: 'Twelve Data',
            providerTimestamp: now(),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            providerKey: 'twelve_data',
        ));

        Http::fake([
            'www.alphavantage.co/query*GLOBAL_QUOTE*RELIANCE.BSE*' => Http::response([
                'Global Quote' => ['05. price' => '1277.75', '07. latest trading day' => now()->subDay()->toDateString(), '09. change' => '-43.45', '10. change percent' => '-3.2887%'],
            ], 200),
            'www.alphavantage.co/query*GLOBAL_QUOTE*TCS.BSE*' => Http::response([
                'Global Quote' => ['05. price' => '2671.35', '07. latest trading day' => now()->subDay()->toDateString(), '09. change' => '-21.65', '10. change percent' => '-0.8039%'],
            ], 200),
            'www.alphavantage.co/query*GLOBAL_QUOTE*HDFCBANK.BSE*' => Http::response([
                'Global Quote' => ['05. price' => '854.90', '07. latest trading day' => now()->subDay()->toDateString(), '09. change' => '-11.00', '10. change percent' => '-1.2704%'],
            ], 200),
            'www.alphavantage.co/query*GLOBAL_QUOTE*INFY.BSE*' => Http::response([
                'Global Quote' => ['05. price' => '1225.00', '07. latest trading day' => now()->subDay()->toDateString(), '09. change' => '-26.30', '10. change percent' => '-2.1018%'],
            ], 200),
            'api.twelvedata.com/*' => Http::response(['status' => 'error', 'message' => 'Temporary failure'], 500),
        ]);

        // 1. Sync alpha_vantage: updates 4 supported BSE Indian equities cleanly, leaves INFY.NSE untouched, skips quota_reserved commodities
        $res = $sync->syncProvider('alpha_vantage', force: true);
        $this->assertEquals('ok', $res['status']);
        $this->assertEquals(4, $res['updated_quotes']);

        // INFY.NSE must remain isolated on NSE/Twelve Data while INFY.BSE stores BSE/Alpha Vantage
        $infyNse->refresh();
        $infyBse->refresh();
        $this->assertEquals('twelve_data', $infyNse->latestQuote->provider_key);
        $this->assertEqualsWithDelta(1204.00, $infyNse->latestQuote->price, 0.01);
        $this->assertEquals('alpha_vantage', $infyBse->latestQuote->provider_key);
        $this->assertEqualsWithDelta(1225.00, $infyBse->latestQuote->price, 0.01);

        // Even if persistQuote receives an older EOD quote directly, newer valid quote stays intact
        $sync->persistQuote($infyBse, new \App\DTOs\MarketQuoteDTO(
            assetSymbol: 'INFY.BSE',
            assetName: 'Infosys Ltd (BSE)',
            assetCategory: 'indian_equity',
            exchange: 'BSE',
            currency: 'INR',
            price: 1200.00,
            priceChange: -25.00,
            percentageChange: -2.04,
            source: 'Alpha Vantage',
            providerTimestamp: now()->subDays(5),
            retrievedAt: now(),
            freshnessStatus: 'end_of_day',
            providerKey: 'alpha_vantage',
        ));
        $infyBse->refresh();
        $this->assertEqualsWithDelta(1225.00, $infyBse->latestQuote->price, 0.01);

        // 2. Public guests must NOT see Alpha Vantage quotes (public_display_permitted = false)
        $this->get(route('markets.show', 'RELIANCE.BSE'))
            ->assertOk()
            ->assertSee('Sign in for permitted local evaluation')
            ->assertSee('Alpha Vantage Market & Commodities API')
            ->assertDontSee('Twelve Data Basic')
            ->assertDontSee('1,277.75');

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($viewer)->get(route('markets.show', 'RELIANCE.BSE'))
            ->assertOk()
            ->assertSee('1,277.75')
            ->assertSee('End-of-day');
        $this->actingAs($viewer)->get(route('markets.export', ['symbol' => 'RELIANCE.BSE', 'format' => 'csv']))
            ->assertForbidden();
    }
}
