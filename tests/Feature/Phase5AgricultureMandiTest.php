<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Location;
use App\Models\MandiPrice;
use App\Models\MarketAsset;
use App\Models\MarketData;
use App\Models\MarketProvider;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\AiToolExecutor;
use App\Services\Markets\MandiMarketService;
use App\Services\Markets\MarketSyncService;
use App\Services\Markets\Providers\DataGovInMandiProvider;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase5AgricultureMandiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_normalization_preserves_units_and_rejects_malformed_mandi_rows(): void
    {
        $provider = app(DataGovInMandiProvider::class);

        $valid = $provider->normalizeRecord([
            'state' => 'Punjab',
            'district' => 'Ludhiana',
            'market' => 'Ludhiana Grain Market ',
            'commodity' => 'Wheat',
            'variety' => 'HD-2967',
            'grade' => 'FAQ',
            'arrival_date' => '12/12/2026',
            'min_price' => '2350',
            'max_price' => '2500',
            'modal_price' => '2425',
        ]);

        $this->assertNotNull($valid);
        $this->assertEquals('Ludhiana Grain Market', $valid['market']);
        $this->assertEquals('INR', $valid['currency']);
        $this->assertEquals('quintal', $valid['unit']);
        $this->assertEquals('2026-12-12', $valid['arrival_date']);
        $this->assertEquals(2425.0, $valid['modal_price']);
        $this->assertEquals(64, strlen($valid['record_hash']));

        // Missing prices, zero prices, invalid date, or blank commodity must be rejected cleanly
        $this->assertNull($provider->normalizeRecord([
            'state' => 'Punjab',
            'market' => 'Mandi',
            'commodity' => 'Wheat',
            'arrival_date' => '12/12/2026',
            'min_price' => '0',
            'max_price' => '',
            'modal_price' => '0',
        ]));

        $this->assertNull($provider->normalizeRecord([
            'state' => 'Punjab',
            'market' => 'Mandi',
            'commodity' => '',
            'arrival_date' => '12/12/2026',
            'modal_price' => '2400',
        ]));

        $this->assertNull($provider->normalizeRecord([
            'state' => 'Punjab',
            'market' => 'Mandi',
            'commodity' => 'Wheat',
            'arrival_date' => 'not-a-date',
            'modal_price' => '2400',
        ]));
    }

    public function test_sync_deduplicates_records_accumulates_history_and_preserves_valid_data_on_failure(): void
    {
        Config::set('services.data_gov_in.key', 'test-dgi-key');
        Config::set('markets.providers.data_gov_in.priority_states', ['Punjab', 'Bihar']);
        Config::set('markets.providers.data_gov_in.max_general_pages', 1);

        $day1Punjab = [
            ['state' => 'Punjab', 'district' => 'Ludhiana', 'market' => 'Khanna', 'commodity' => 'Wheat', 'variety' => 'HD-2967', 'grade' => 'FAQ', 'arrival_date' => '11/12/2026', 'min_price' => 2400, 'max_price' => 2550, 'modal_price' => 2480],
        ];
        $day1Bihar = [
            ['state' => 'Bihar', 'district' => 'Patna', 'market' => 'Patna', 'commodity' => 'Paddy(Common)', 'variety' => 'Common', 'grade' => 'FAQ', 'arrival_date' => '11/12/2026', 'min_price' => 2100, 'max_price' => 2300, 'modal_price' => 2220],
        ];

        $phase = 1;
        Http::fake([
            'api.data.gov.in/*' => function ($request) use ($day1Punjab, $day1Bihar, &$phase) {
                if ($phase === 3) {
                    return Http::response(['status' => 'error', 'message' => 'Down'], 500);
                }

                $state = $request['filters[state]'] ?? null;
                if ($phase === 2) {
                    $records = $state === 'Punjab'
                        ? [['state' => 'Punjab', 'district' => 'Ludhiana', 'market' => 'Khanna', 'commodity' => 'Wheat', 'variety' => 'HD-2967', 'grade' => 'FAQ', 'arrival_date' => '12/12/2026', 'min_price' => 2450, 'max_price' => 2600, 'modal_price' => 2520]]
                        : [];

                    return Http::response(['status' => 'ok', 'total' => count($records), 'count' => count($records), 'records' => $records], 200);
                }

                $records = match ($state) {
                    'Punjab' => $day1Punjab,
                    'Bihar' => $day1Bihar,
                    default => [],
                };

                return Http::response([
                    'status' => 'ok',
                    'total' => count($records),
                    'count' => count($records),
                    'records' => $records,
                ], 200);
            },
        ]);

        $sync = app(MarketSyncService::class);
        $first = $sync->syncProvider('data_gov_in', force: true);
        $this->assertEquals('ok', $first['status']);
        $this->assertEquals(2, MandiPrice::count());

        // Benchmark quotes derived cleanly without extra remote calls
        $wheat = MarketAsset::where('symbol', 'WHEAT-MANDI')->firstOrFail();
        $this->assertEqualsWithDelta(2480.0, $wheat->latestQuote->price, 0.01);
        $this->assertEquals('end_of_day', $wheat->latestQuote->freshness_status);

        // Re-syncing identical arrival_date does NOT create duplicate records
        $sync->syncProvider('data_gov_in', force: true);
        $this->assertEquals(2, MandiPrice::count());

        // Single-day history reports supported=false without fake backfill
        $mandiService = app(MandiMarketService::class);
        $series1 = $mandiService->getHistoricalSeries(['commodity' => 'Wheat']);
        $this->assertFalse($series1['supported']);
        $this->assertEquals(1, $series1['distinct_dates']);

        // Day 2 arrival adds new observation alongside Day 1 (gradual historical build)
        $phase = 2;
        $sync->syncProvider('data_gov_in', force: true);
        $this->assertEquals(3, MandiPrice::count());

        $series2 = $mandiService->getHistoricalSeries(['commodity' => 'Wheat']);
        $this->assertTrue($series2['supported']);
        $this->assertEquals(2, $series2['distinct_dates']);
        $this->assertEquals([2480.0, 2520.0], $series2['modal']);

        // Subsequent API 500 failure must NEVER wipe mandi_prices or overwrite valid quote with null
        $phase = 3;
        $failed = $sync->syncProvider('data_gov_in', force: true);
        $this->assertEquals('failed', $failed['status']);
        $this->assertEquals(3, MandiPrice::count());
        $wheat->refresh();
        $this->assertEqualsWithDelta(2520.0, $wheat->latestQuote->price, 0.01);
        $this->assertEquals('stale', $wheat->latestQuote->freshness_status);
    }

    public function test_agriculture_dashboard_filtering_pagination_exports_and_dataset_generation(): void
    {
        MandiPrice::create([
            'state' => 'Punjab',
            'district' => 'Ludhiana',
            'market' => '=HYPERLINK("http://evil.example","Khanna")',
            'commodity' => 'Wheat',
            'variety' => 'HD-2967',
            'grade' => 'FAQ',
            'min_price' => 2400,
            'max_price' => 2550,
            'modal_price' => 2490,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Punjab', 'Ludhiana', 'Khanna', 'Wheat', 'HD-2967', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        MandiPrice::create([
            'state' => 'Bihar',
            'district' => 'Patna',
            'market' => 'Bihta',
            'commodity' => 'Paddy(Common)',
            'variety' => 'Common',
            'grade' => 'FAQ',
            'min_price' => 2100,
            'max_price' => 2280,
            'modal_price' => 2200,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Bihar', 'Patna', 'Bihta', 'Paddy(Common)', 'Common', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        // NDSAP open data allows public viewing with attribution and unit labels
        $this->get(route('markets.agriculture', ['state' => 'Punjab', 'commodity' => 'Wheat']))
            ->assertOk()
            ->assertSee('Ludhiana')
            ->assertSee('2,490.00')
            ->assertSee('INR / Quintal (100 kg)')
            ->assertDontSee('Bihta');

        // Guests cannot access export or save endpoints (auth required)
        $this->get(route('markets.agriculture.export', ['format' => 'csv']))->assertRedirect(route('login'));

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $contributor = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);

        // Viewer CAN export CSV and XLSX under NDSAP with formula injection sanitized
        $csvRes = $this->actingAs($viewer)->get(route('markets.agriculture.export', ['format' => 'csv', 'state' => 'Punjab']));
        $csvRes->assertOk();
        $csvBody = $csvRes->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(", $csvBody);
        $this->assertStringContainsString('quintal', $csvBody);

        $this->actingAs($viewer)->get(route('markets.agriculture.export', ['format' => 'xlsx', 'state' => 'Punjab']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Viewer CANNOT create Databank MarketData rows
        $cat = Category::create(['name' => 'Agriculture', 'slug' => 'agriculture-test']);
        $prod = Product::create(['name' => 'Wheat', 'slug' => 'wheat-test', 'unit' => 'quintal', 'category_id' => $cat->id]);
        $loc = Location::create(['name' => 'Punjab', 'slug' => 'punjab-test']);

        $this->actingAs($viewer)->post(route('markets.agriculture.save-dataset'), [
            'category_id' => $cat->id,
            'product_id' => $prod->id,
            'location_id' => $loc->id,
        ])->assertForbidden();

        // Contributor submission creates pending dataset for Admin approval
        $this->actingAs($contributor)->post(route('markets.agriculture.save-dataset'), [
            'category_id' => $cat->id,
            'product_id' => $prod->id,
            'location_id' => $loc->id,
            'state' => 'Punjab',
            'commodity' => 'Wheat',
        ])->assertRedirect();

        $pendingDataset = MarketData::where('user_id', $contributor->id)->firstOrFail();
        $this->assertEquals('pending', $pendingDataset->status);
        $this->assertEquals('external_generated', $pendingDataset->source_type);

        // Admin submission publishes approved dataset + audit log
        $this->actingAs($admin)->post(route('markets.agriculture.save-dataset'), [
            'category_id' => $cat->id,
            'product_id' => $prod->id,
            'location_id' => $loc->id,
            'state' => 'Bihar',
            'commodity' => 'Paddy(Common)',
        ])->assertRedirect();

        $approvedDataset = MarketData::where('user_id', $admin->id)->firstOrFail();
        $this->assertEquals('approved', $approvedDataset->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'market_data.generated_from_mandi']);

        // Disabling export permission blocks exports with 403
        MarketProvider::where('provider_key', 'data_gov_in')->update(['export_permitted' => false]);
        $this->actingAs($viewer)->get(route('markets.agriculture.export', ['format' => 'csv']))->assertForbidden();
    }

    public function test_ai_tool_executor_grounds_mandi_queries_and_hindi_synonyms(): void
    {
        MandiPrice::create([
            'state' => 'Punjab',
            'district' => 'Amritsar',
            'market' => 'Amritsar Grain Market',
            'commodity' => 'Wheat',
            'variety' => 'Other',
            'grade' => 'FAQ',
            'min_price' => 2380,
            'max_price' => 2460,
            'modal_price' => 2420,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Punjab', 'Amritsar', 'Amritsar Grain Market', 'Wheat', 'Other', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        MandiPrice::create([
            'state' => 'Bihar',
            'district' => 'Gaya',
            'market' => 'Gaya Mandi',
            'commodity' => 'Paddy(Common)',
            'variety' => 'Common',
            'grade' => 'FAQ',
            'min_price' => 2050,
            'max_price' => 2210,
            'modal_price' => 2140,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Bihar', 'Gaya', 'Gaya Mandi', 'Paddy(Common)', 'Common', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true]);
        $executor = app(AiToolExecutor::class);
        $structured = [];

        $punjabResult = $executor->execute('get_mandi_prices', ['commodity' => 'gehun', 'state' => 'Punjab'], $viewer, $structured);
        $this->assertTrue($punjabResult['found']);
        $this->assertEquals('INR/quintal (100 kg)', $punjabResult['unit']);
        $this->assertEquals('Amritsar Grain Market', $punjabResult['records'][0]['market']);
        $this->assertArrayHasKey('comparison_table', $structured);

        $biharResult = $executor->execute('get_mandi_prices', ['commodity' => 'dhan', 'state' => 'Bihar'], $viewer, $structured);
        $this->assertTrue($biharResult['found']);
        $this->assertEquals('Paddy(Common)', $biharResult['records'][0]['commodity']);

        // Disabled provider refuses gracefully
        MarketProvider::where('provider_key', 'data_gov_in')->update(['is_enabled' => false]);
        $disabledResult = $executor->execute('get_mandi_prices', ['commodity' => 'Wheat', 'state' => 'Punjab'], $viewer, $structured);
        $this->assertFalse($disabledResult['found']);
    }
}
