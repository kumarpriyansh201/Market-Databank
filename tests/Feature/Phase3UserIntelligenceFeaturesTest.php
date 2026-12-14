<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExternalMarketQuote;
use App\Models\Location;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketProvider;
use App\Models\MarketWatchlist;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Markets\PriceAlertEvaluatorService;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase3UserIntelligenceFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_watchlist_ownership_and_duplicate_prevention(): void
    {
        $viewer1 = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $viewer2 = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $asset = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();

        $this->actingAs($viewer1)
            ->post(route('watchlist.store'), ['market_asset_id' => $asset->id])
            ->assertRedirect();

        // Adding same asset again must not create a duplicate record
        $this->actingAs($viewer1)
            ->post(route('watchlist.store'), ['market_asset_id' => $asset->id])
            ->assertRedirect();

        $this->assertEquals(1, MarketWatchlist::where('user_id', $viewer1->id)->count());

        $entry = MarketWatchlist::where('user_id', $viewer1->id)->firstOrFail();

        // Other user cannot delete viewer1's watchlist entry
        $this->actingAs($viewer2)
            ->delete(route('watchlist.destroy', $entry))
            ->assertForbidden();

        // Owner can delete
        $this->actingAs($viewer1)
            ->delete(route('watchlist.destroy', $entry))
            ->assertRedirect();

        $this->assertEquals(0, MarketWatchlist::where('user_id', $viewer1->id)->count());
    }

    public function test_price_alert_triggers_only_on_fresh_quotes_prevents_spam_and_enforces_ownership(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $otherUser = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $asset = MarketAsset::where('symbol', 'USD-INR')->firstOrFail();

        $this->actingAs($viewer)
            ->post(route('alerts.store'), [
                'market_asset_id' => $asset->id,
                'condition' => 'above',
                'target_price' => 92.50,
                'cooldown_minutes' => 60,
            ])
            ->assertRedirect();

        $alert = PriceAlert::where('user_id', $viewer->id)->firstOrFail();

        // Ownership checks
        $this->actingAs($otherUser)->patch(route('alerts.toggle', $alert))->assertForbidden();
        $this->actingAs($otherUser)->delete(route('alerts.destroy', $alert))->assertForbidden();

        $evaluator = app(PriceAlertEvaluatorService::class);

        // Stale quote must NOT trigger alert
        $staleQuote = ExternalMarketQuote::create([
            'market_asset_id' => $asset->id,
            'provider_key' => 'frankfurter',
            'price' => 93.10,
            'currency' => 'INR',
            'source_name' => 'Frankfurter (ECB)',
            'freshness_status' => 'stale',
            'provider_timestamp' => now()->subDays(5),
            'retrieved_at' => now()->subDays(5),
            'is_latest' => false,
        ]);

        $this->assertEquals(0, $evaluator->evaluateForQuote($asset, $staleQuote));

        // Fresh/EOD quote crosses threshold -> triggers 1 notification
        $freshQuote = ExternalMarketQuote::create([
            'market_asset_id' => $asset->id,
            'provider_key' => 'frankfurter',
            'price' => 92.95,
            'currency' => 'INR',
            'source_name' => 'Frankfurter (ECB)',
            'freshness_status' => 'end_of_day',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        $this->assertEquals(1, $evaluator->evaluateForQuote($asset, $freshQuote));
        $this->assertEquals(1, UserNotification::where('user_id', $viewer->id)->where('type', 'price_alert')->count());

        // Immediate re-evaluation inside cooldown must NOT spam another notification
        $this->assertEquals(0, $evaluator->evaluateForQuote($asset, $freshQuote));
        $this->assertEquals(1, UserNotification::where('user_id', $viewer->id)->where('type', 'price_alert')->count());
    }

    public function test_admin_provider_console_rbac_and_manual_sync(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $provider = MarketProvider::where('provider_key', 'gold_api')->firstOrFail();

        $this->actingAs($viewer)->get(route('admin.providers'))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.providers.sync', $provider))->assertForbidden();

        Http::fake([
            'api.gold-api.com/*' => Http::response([
                'symbol' => 'XAU',
                'name' => 'Gold',
                'currency' => 'USD',
                'price' => 3725.10,
                'updatedAt' => now()->toIso8601String(),
            ], 200),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.providers'))
            ->assertOk()
            ->assertSee('Frankfurter (ECB Reference Rates)')
            ->assertDontSee('FINNHUB_API_KEY='); // Never expose raw secrets

        $this->actingAs($admin)
            ->post(route('admin.providers.sync', $provider))
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'provider.manual_sync',
        ]);
    }

    public function test_market_dataset_export_enforces_provider_licensing_restrictions(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);

        // Restricted provider (Binance/CoinGecko) must return 403 on export
        $this->actingAs($viewer)
            ->get(route('markets.export', ['symbol' => 'BTC-USD', 'format' => 'csv']))
            ->assertForbidden();

        // Permitted open-data provider (Frankfurter ECB) exports CSV and XLSX cleanly
        Http::fake([
            'api.frankfurter.dev/*' => Http::response([
                'base' => 'USD',
                'rates' => [
                    now()->subDays(2)->toDateString() => ['INR' => 92.60],
                    now()->subDays(1)->toDateString() => ['INR' => 92.78],
                ],
            ], 200),
        ]);

        $csvResponse = $this->actingAs($viewer)
            ->get(route('markets.export', ['symbol' => 'USD-INR', 'format' => 'csv', 'range' => '7d']));

        $csvResponse->assertOk();
        $content = $csvResponse->streamedContent();
        $this->assertStringContainsString('USD-INR', $content);
        $this->assertStringContainsString('Frankfurter', $content);

        $this->actingAs($viewer)
            ->get(route('markets.export', ['symbol' => 'USD-INR', 'format' => 'xlsx', 'range' => '7d']))
            ->assertOk();

        // Contributor can generate an external_generated dataset snapshot from permitted provider
        ExternalMarketQuote::create([
            'market_asset_id' => MarketAsset::where('symbol', 'USD-INR')->first()->id,
            'provider_key' => 'frankfurter',
            'price' => 92.78,
            'currency' => 'INR',
            'source_name' => 'Frankfurter (ECB)',
            'freshness_status' => 'end_of_day',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        $contributor = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $cat = Category::create(['name' => 'FX', 'slug' => 'fx', 'is_active' => true]);
        $loc = Location::create(['name' => 'Mumbai', 'state' => 'MH', 'slug' => 'mumbai']);
        $prod = Product::create(['name' => 'USD/INR', 'slug' => 'usd-inr', 'category_id' => $cat->id, 'unit' => 'INR', 'is_active' => true]);

        $this->actingAs($contributor)
            ->post(route('markets.save-dataset', 'USD-INR'), [
                'category_id' => $cat->id,
                'product_id' => $prod->id,
                'location_id' => $loc->id,
                'title' => 'ECB USD-INR Reference Snapshot',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('market_data', [
            'title' => 'ECB USD-INR Reference Snapshot',
            'source_type' => 'external_generated',
            'status' => 'pending',
        ]);
    }
}
