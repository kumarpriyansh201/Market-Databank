<?php

namespace Tests\Feature;

use App\Models\ExternalMarketQuote;
use App\Models\ExternalPriceHistory;
use App\Models\MarketAsset;
use App\Models\MarketProvider;
use App\Models\User;
use App\Services\Ai\AiToolExecutor;
use App\Services\Markets\MarketSyncService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class SecurityAndLicensingEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_restricted_providers_cannot_transmit_quotes_or_history_to_external_ai(): void
    {
        $aapl = MarketAsset::where('symbol', 'AAPL')->firstOrFail();
        $reliance = MarketAsset::where('symbol', 'RELIANCE.BSE')->firstOrFail();
        $btc = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        $usdInr = MarketAsset::where('symbol', 'USD-INR')->firstOrFail();

        ExternalMarketQuote::create([
            'market_asset_id' => $aapl->id,
            'provider_key' => 'twelve_data',
            'price' => 339.26,
            'currency' => 'USD',
            'source_name' => 'Twelve Data',
            'freshness_status' => 'delayed',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);
        ExternalPriceHistory::create([
            'market_asset_id' => $aapl->id,
            'provider_key' => 'twelve_data',
            'interval' => '1d',
            'observed_date' => now()->toDateString(),
            'observed_at' => now(),
            'close' => 339.26,
            'currency' => 'USD',
            'source_name' => 'Twelve Data',
        ]);

        ExternalMarketQuote::create([
            'market_asset_id' => $reliance->id,
            'provider_key' => 'alpha_vantage',
            'price' => 1277.75,
            'currency' => 'INR',
            'source_name' => 'Alpha Vantage',
            'freshness_status' => 'end_of_day',
            'provider_timestamp' => now()->subDay(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        ExternalMarketQuote::create([
            'market_asset_id' => $btc->id,
            'provider_key' => 'binance_public',
            'price' => 98000.00,
            'currency' => 'USD',
            'source_name' => 'Binance Public',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        ExternalMarketQuote::create([
            'market_asset_id' => $usdInr->id,
            'provider_key' => 'frankfurter',
            'price' => 84.50,
            'currency' => 'INR',
            'source_name' => 'Frankfurter / ECB',
            'freshness_status' => 'end_of_day',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $executor = app(AiToolExecutor::class);
        $structured = [];

        // Restricted providers must have prices stripped before AI payload generation
        $quoteResult = $executor->execute('get_market_quotes', [
            'symbols' => ['AAPL', 'RELIANCE.BSE', 'BTC-USD', 'USD-INR'],
        ], $viewer, $structured);

        $bySym = collect($quoteResult['quotes'])->keyBy('symbol');
        $this->assertNull($bySym['AAPL']['price']);
        $this->assertFalse($bySym['AAPL']['ai_transmission_permitted']);
        $this->assertNull($bySym['RELIANCE.BSE']['price']);
        $this->assertNull($bySym['BTC-USD']['price']);

        // Permitted open data (Frankfurter) transmits cleanly
        $this->assertEqualsWithDelta(84.50, $bySym['USD-INR']['price'], 0.01);
        $this->assertArrayHasKey('USD-INR', $structured['quote_cards']);
        $this->assertArrayNotHasKey('AAPL', $structured['quote_cards']);

        // Historical AI query blocked for restricted provider
        $histResult = $executor->execute('get_historical_market_data', ['symbol' => 'AAPL', 'range' => '30d'], $viewer, $structured);
        $this->assertFalse($histResult['supported']);
        $this->assertFalse($histResult['ai_transmission_permitted']);

        // Asset comparison blocks restricted prices without throwing or substituting
        $cmpResult = $executor->execute('compare_market_assets', ['symbols' => ['AAPL', 'USD-INR'], 'range' => '30d'], $viewer, $structured);
        $this->assertEquals('License Restricted (AI)', $structured['comparison_table']['rows'][0][1]);
    }

    public function test_production_mode_does_not_treat_user_login_as_licensing_permission(): void
    {
        Config::set('markets.authenticated_evaluation_enabled', false);

        $aapl = MarketAsset::where('symbol', 'AAPL')->firstOrFail();
        ExternalMarketQuote::create([
            'market_asset_id' => $aapl->id,
            'provider_key' => 'finnhub',
            'price' => 339.49,
            'currency' => 'USD',
            'source_name' => 'Finnhub',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);

        // In production mode without explicit license, even signed-in users are blocked from restricted quotes & charts
        $this->actingAs($viewer)
            ->get(route('markets.show', 'AAPL'))
            ->assertOk()
            ->assertSee('License Restricted in Production')
            ->assertDontSee('$339.49');

        $this->actingAs($viewer)
            ->getJson(route('markets.history', 'AAPL'))
            ->assertForbidden();

        // Benchmark ETF proxies remain distinctly labeled from raw indices
        $spx = MarketAsset::where('symbol', 'SPX')->firstOrFail();
        $this->assertEquals('etf_proxy', $spx->instrument_type);
        $this->assertStringContainsString('ETF Proxy', $spx->name);
    }

    public function test_production_scheduler_does_not_fetch_restricted_market_providers(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Config::set('markets.commercial_licenses_verified', false);
        Config::set('markets.production_allow_non_commercial_coingecko', false);

        foreach (['twelve_data', 'finnhub', 'alpha_vantage', 'binance_public', 'coingecko'] as $providerKey) {
            $provider = MarketProvider::where('provider_key', $providerKey)->firstOrFail();
            $this->assertFalse($provider->allowsProductionSync(), $providerKey.' must fail closed without release approval.');

            $result = app(MarketSyncService::class)->syncProvider($providerKey, force: true);
            $this->assertSame('license_restricted', $result['status']);
        }

        $this->assertSame(0, ExternalMarketQuote::count());
        $btc = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        $this->assertSame([], app(MarketSyncService::class)->getOrSyncAssetHistory($btc, '30d', force: true));
    }

    public function test_production_rights_unverified_providers_fail_closed_for_display_export_ai_and_sync(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Config::set('markets.commercial_licenses_verified', false);
        Config::set('markets.production_allow_non_commercial_coingecko', false);

        foreach (['frankfurter', 'gold_api', 'rss_news', 'data_gov_in'] as $providerKey) {
            $provider = MarketProvider::where('provider_key', $providerKey)->firstOrFail();

            $this->assertFalse($provider->allowsPublicDisplay(), $providerKey.' display needs documented rights.');
            $this->assertFalse($provider->allowsExport(), $providerKey.' export needs documented rights.');
            $this->assertFalse($provider->allowsAiTransmission(), $providerKey.' AI transmission needs documented rights.');
            $this->assertFalse($provider->allowsProductionSync(), $providerKey.' sync needs documented rights.');
        }
    }

    public function test_development_demo_seeder_is_blocked_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            app(DatabaseSeeder::class)->run();
            $this->fail('Production must not run the local demo seeder.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('disabled in production', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
