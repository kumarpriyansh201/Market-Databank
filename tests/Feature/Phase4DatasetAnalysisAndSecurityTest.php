<?php

namespace Tests\Feature;

use App\Models\AiProviderStatus;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\DatasetAnalysisService;
use App\Services\Ai\SafeMarkdownRenderer;
use App\Services\Ai\StructuredPayloadValidator;
use Database\Seeders\AiProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase4DatasetAnalysisAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new AiProviderSeeder())->run();
    }

    public function test_deterministic_dataset_analysis_computes_exact_stats_and_enforces_privacy(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $contrib = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);

        $cat = Category::create(['name' => 'Agriculture', 'slug' => 'agriculture', 'is_active' => true]);
        $loc = Location::create(['name' => 'Delhi', 'state' => 'DL', 'slug' => 'delhi']);
        $prod = Product::create(['name' => 'Wheat', 'slug' => 'wheat', 'category_id' => $cat->id, 'unit' => 'quintal', 'is_active' => true]);

        $approved1 = MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Wheat Week 1',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 2000,
            'min_price' => 1950,
            'max_price' => 2050,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-11-01',
            'status' => 'approved',
        ]);

        // Duplicate observation for exact duplicate counting
        MarketData::create([
            'user_id' => $contrib->id,
            'title' => '',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 2000,
            'min_price' => 1950,
            'max_price' => 2050,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-11-01',
            'status' => 'approved',
        ]);

        MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Wheat Week 2',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 2400,
            'min_price' => 2300,
            'max_price' => 2450,
            'demand_level' => 4,
            'supply_level' => 3,
            'data_date' => '2026-11-15',
            'status' => 'approved',
        ]);

        $privateDraft = MarketData::create([
            'user_id' => $contrib->id,
            'title' => 'Private Unreleased Wheat',
            'product_id' => $prod->id,
            'category_id' => $cat->id,
            'location_id' => $loc->id,
            'price' => 9999,
            'min_price' => 9900,
            'max_price' => 10000,
            'demand_level' => 5,
            'supply_level' => 1,
            'data_date' => '2026-11-20',
            'status' => 'draft',
        ]);

        // Viewer CANNOT analyze contributor's private draft
        $this->actingAs($viewer)
            ->postJson(route('ai.analyze-dataset'), ['dataset_id' => $privateDraft->id])
            ->assertForbidden();

        // Viewer CAN analyze approved dataset -> verified math: [2000, 2000, 2400] => min 2000, max 2400, median 2000, mean 2133.3333, dup 1, +20% change
        $res = $this->actingAs($viewer)
            ->postJson(route('ai.analyze-dataset'), ['dataset_id' => $approved1->id])
            ->assertOk();

        $analysis = $res->json('analysis');
        $this->assertSame(3, $analysis['observation_count']);
        $this->assertSame(1, $analysis['duplicate_observations']);
        $this->assertEquals(2000, $analysis['price_stats']['min']);
        $this->assertEquals(2400, $analysis['price_stats']['max']);
        $this->assertEquals(2000, $analysis['price_stats']['median']);
        $this->assertEqualsWithDelta(2133.3333, $analysis['price_stats']['mean'], 0.01);
        $this->assertEqualsWithDelta(20.0, $analysis['percentage_change'], 0.01);
        $this->assertSame('upward', $analysis['trend']);
    }

    public function test_deterministic_csv_import_batch_analysis_and_ownership(): void
    {
        Storage::fake('local');
        $contrib = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);

        $csv = "product,location,price,demand_level,supply_level,data_date\nWheat,Delhi,2100,4,3,2026-11-01\nWheat,Delhi,2300,4,2,2026-11-02\n";
        Storage::disk('local')->put('imports/sample.csv', $csv);

        $batch = ImportBatch::create([
            'user_id' => $contrib->id,
            'original_filename' => 'sample.csv',
            'file_path' => 'imports/sample.csv',
            'file_type' => 'csv',
            'status' => 'completed',
            'total_rows' => 2,
        ]);

        // Another user cannot analyze contrib's private import batch
        $this->actingAs($viewer)
            ->postJson(route('ai.analyze-dataset'), ['import_batch_id' => $batch->id])
            ->assertForbidden();

        $stats = app(DatasetAnalysisService::class)->analyzeAuthorizedImportBatch($contrib, $batch->id);
        $this->assertSame(2, $stats['observation_count']);
        $this->assertSame(6, $stats['column_count']);
        $this->assertEquals(2100, $stats['numeric_columns']['price']['min']);
        $this->assertEquals(2300, $stats['numeric_columns']['price']['max']);
    }

    public function test_markdown_and_structured_payload_validators_reject_xss_and_unsafe_urls(): void
    {
        $dirtyMd = "# Title\n<script>alert('xss')</script>\n[Bad Link](javascript:alert(1)) & [Safe](https://example.com)";
        $rendered = SafeMarkdownRenderer::toSafeHtml($dirtyMd);

        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringNotContainsString('javascript:', strtolower($rendered));
        $this->assertStringContainsString('rel="noopener noreferrer"', $rendered);

        $validated = StructuredPayloadValidator::validate([
            'news_references' => [
                ['title' => '<b>Evil</b>', 'publisher' => 'X', 'url' => 'http://127.0.0.1/admin'],
                ['title' => 'Valid Story', 'publisher' => 'LiveMint', 'url' => 'https://www.livemint.com/story'],
            ],
            'chart' => [
                'title' => 'Invalid Single Point',
                'labels' => ['2026-12-01'], // Too short -> dropped cleanly
                'datasets' => [['label' => 'X', 'data' => [100]]],
            ],
            'evil_script_key' => ['<script>bad</script>'],
        ]);

        $this->assertArrayNotHasKey('evil_script_key', $validated);
        $this->assertArrayNotHasKey('chart', $validated);
        $this->assertCount(1, $validated['news_references']);
        $this->assertEquals('Valid Story', $validated['news_references'][0]['title']);
    }

    public function test_admin_ai_console_authorization_and_provider_toggle_audit(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $contrib = User::factory()->create(['role' => 'contributor', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $gemini = AiProviderStatus::where('provider_key', 'gemini')->firstOrFail();

        $this->actingAs($viewer)->get(route('admin.ai'))->assertForbidden();
        $this->actingAs($contrib)->get(route('admin.ai'))->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.ai.toggle', $gemini))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.ai'))
            ->assertOk()
            ->assertSee('Google Gemini API')
            ->assertDontSee('GEMINI_API_KEY=');

        $this->actingAs($admin)
            ->post(route('admin.ai.toggle', $gemini))
            ->assertRedirect();

        $this->assertFalse($gemini->fresh()->is_enabled);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'ai.provider_toggled',
        ]);
    }
}
