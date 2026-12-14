<?php

namespace Tests\Feature;

use App\Models\MandiPrice;
use App\Models\User;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiUxAndAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_agriculture_dashboard_avoids_cross_commodity_average_and_flags_unusual_low_source_values(): void
    {
        MandiPrice::create([
            'state' => 'Punjab',
            'district' => 'Tarn Taran',
            'market' => 'Patti APMC',
            'commodity' => 'Potato',
            'variety' => 'Potato',
            'grade' => 'FAQ',
            'min_price' => 0.01,
            'max_price' => 0.01,
            'modal_price' => 0.01,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Punjab', 'Tarn Taran', 'Patti APMC', 'Potato', 'Potato', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        MandiPrice::create([
            'state' => 'Maharashtra',
            'district' => 'Mumbai',
            'market' => 'APMC Mumbai',
            'commodity' => 'Cardamom',
            'variety' => 'Other',
            'grade' => 'FAQ',
            'min_price' => 220000,
            'max_price' => 380000,
            'modal_price' => 300000,
            'currency' => 'INR',
            'unit' => 'quintal',
            'arrival_date' => now()->toDateString(),
            'record_hash' => MandiPrice::computeRecordHash('Maharashtra', 'Mumbai', 'APMC Mumbai', 'Cardamom', 'Other', 'FAQ', now()->toDateString()),
            'retrieved_at' => now(),
        ]);

        // All commodities view omits cross-commodity averages and flags < ₹100/qtl upstream entries
        $allRes = $this->get(route('markets.agriculture'));
        $allRes->assertOk()
            ->assertSee('Select Commodity')
            ->assertSee('Upstream Outliers')
            ->assertSee('Source &lt; ₹100/qtl', false)
            ->assertDontSee('Avg Modal (');

        // Filtered by specific commodity displays commodity-scoped average modal & min-max spread
        $filteredRes = $this->get(route('markets.agriculture', ['commodity' => 'Cardamom']));
        $filteredRes->assertOk()
            ->assertSee('Avg Modal (Cardamom)')
            ->assertSee('Commodity Min – Max')
            ->assertSee('300,000.00');
    }

    public function test_public_and_authenticated_layouts_render_accessibility_landmarks_and_footer(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Skip to main content')
            ->assertSee('<main id="guestMain">', false)
            ->assertSee('id="guestDarkModeToggle"', false);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $contributor = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);

        $this->actingAs($viewer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Skip to main content')
            ->assertSee('<main id="mainContent"', false)
            ->assertSee('<footer class="app-footer">', false)
            ->assertSee('User Dashboard');

        $this->actingAs($contributor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Contributor Dashboard');

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Admin Dashboard');

        $this->actingAs($viewer)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Reports Table Filter (Type)')
            ->assertSee('Export Category');
    }

    public function test_etf_proxies_and_local_visual_assets_render_accurately(): void
    {
        $quoteTime = now();
        $spy = \App\Models\MarketAsset::where('symbol', 'SPX')->firstOrFail();
        $qqq = \App\Models\MarketAsset::where('symbol', 'IXIC')->firstOrFail();
        $dia = \App\Models\MarketAsset::where('symbol', 'DJI')->firstOrFail();

        foreach ([[$spy, 706.86], [$qqq, 638.52], [$dia, 493.70]] as [$asset, $price]) {
            \App\Models\ExternalMarketQuote::create([
                'market_asset_id' => $asset->id,
                'provider_key' => 'twelve_data',
                'source_name' => 'Twelve Data (Basic)',
                'price' => $price,
                'currency' => 'USD',
                'freshness_status' => 'delayed',
                'provider_timestamp' => $quoteTime,
                'retrieved_at' => $quoteTime,
                'is_latest' => true,
            ]);
        }

        // Public guest MUST NOT see restricted Twelve Data ETF proxy quotes on homepage or ticker JSON
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('images/market-databank/hero-market-intelligence.webp')
            ->assertDontSee('706.86')
            ->assertDontSee('638.52');

        // Authenticated local-dev evaluation MUST label ETF proxies explicitly (never bare SPX/IXIC/DJI)
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($viewer)->get(route('home'))
            ->assertOk()
            ->assertSee('SPY (S&amp;P ETF Proxy)', false)
            ->assertSee('QQQ (NDX ETF Proxy)', false)
            ->assertSee('DIA (Dow ETF Proxy)', false);

        $this->actingAs($viewer)->get(route('markets.index'))
            ->assertOk()
            ->assertSee('Tracks Nasdaq-100 (not Composite)');

        $this->actingAs($viewer)->getJson(route('markets.ticker-data'))
            ->assertOk()
            ->assertJsonFragment(['display_symbol' => 'QQQ (NDX ETF Proxy)']);

        // Confirm every local Phase 5A.6 asset exists cleanly on disk
        $requiredAssets = [
            'public/images/market-databank/hero-market-intelligence.webp',
            'public/images/market-databank/auth-research-panel.webp',
            'public/images/market-databank/banner-agriculture-mandi.webp',
            'public/images/market-databank/categories/stock-markets.svg',
            'public/images/market-databank/categories/cryptocurrency.svg',
            'public/images/market-databank/categories/forex.svg',
            'public/images/market-databank/categories/commodities-metals.svg',
            'public/images/market-databank/categories/agriculture-mandi.svg',
            'public/images/market-databank/categories/market-news.svg',
            'public/images/market-databank/datasets/economy.svg',
            'public/images/market-databank/datasets/technology.svg',
            'public/images/market-databank/datasets/population.svg',
            'public/images/market-databank/datasets/business.svg',
            'public/images/market-databank/datasets/finance.svg',
            'public/images/market-databank/datasets/healthcare.svg',
            'public/images/market-databank/datasets/agriculture.svg',
            'public/images/market-databank/datasets/retail.svg',
            'public/images/market-databank/datasets/default.svg',
            'public/images/market-databank/illustrations/ai-assistant-welcome.svg',
            'public/images/market-databank/illustrations/empty-datasets.svg',
            'public/images/market-databank/illustrations/empty-watchlist.svg',
        ];
        foreach ($requiredAssets as $relPath) {
            $this->assertFileExists(base_path($relPath));
        }
    }
}
