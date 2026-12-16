<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\MarketNews;
use App\Models\MarketProvider;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SprintBRemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
    }

    public function test_public_legal_pages_are_accessible_and_linked_from_guest_footer(): void
    {
        $privacy = $this->get(route('privacy'));
        $privacy->assertOk()
            ->assertSee('Privacy Notice')
            ->assertSee('Google sign-in')
            ->assertSee('AI assistant')
            ->assertSee('self-service account deletion workflow')
            ->assertSee(route('terms'));

        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('Terms of Use')
            ->assertSee('Demonstration datasets')
            ->assertSee('not investment')
            ->assertSee('provider terms');

        $privacy->assertDontSee('info@example.test')
            ->assertDontSee('+91 98765 43210');
    }

    public function test_login_modal_has_accessible_focus_and_keyboard_hooks(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="loginModalLabel"', false)
            ->assertSee('aria-describedby="loginModalDescription"', false)
            ->assertSee('id="loginModalEmail"', false)
            ->assertSee('shown.bs.modal', false)
            ->assertSee('hidden.bs.modal', false)
            ->assertSee('loginModalTrigger.focus', false);

        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('aria-label="Show password"', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-label', false);
    }

    public function test_provider_attribution_component_links_to_https_provider_source(): void
    {
        $provider = new MarketProvider([
            'attribution_text' => 'Data provided by CoinGecko',
            'metadata' => ['attribution_url' => 'https://www.coingecko.com'],
        ]);

        $html = view('components.provider-attribution', compact('provider'))->render();

        $this->assertStringContainsString('href="https://www.coingecko.com"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('Data provided by CoinGecko', $html);

        $provider->metadata = ['attribution_url' => 'javascript:alert(1)'];
        $html = view('components.provider-attribution', compact('provider'))->render();
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('Data provided by CoinGecko', $html);

        config(['markets.providers.data_gov_in.license_url' => 'https://data.gov.in/Godl', 'markets.providers.data_gov_in.license_label' => 'Government Open Data License - India']);
        $provider->provider_key = 'data_gov_in';
        $provider->attribution_text = 'AGMARKNET source';
        $provider->metadata = ['attribution_url' => 'https://data.gov.in/resource/current-daily-price-various-commodities-various-markets-mandi'];
        $html = view('components.provider-attribution', compact('provider'))->render();
        $this->assertStringContainsString('Government Open Data License - India', $html);
        $this->assertStringContainsString('href="https://data.gov.in/Godl"', $html);
    }

    public function test_admin_can_edit_location_without_removing_associated_datasets(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $category = Category::create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
        $product = Product::create(['name' => 'Rice', 'slug' => 'rice', 'category_id' => $category->id, 'unit' => 'kg', 'is_active' => true]);
        $location = Location::create(['name' => 'Old Market', 'state' => 'Karnataka', 'country' => 'India', 'slug' => 'old-market']);
        $dataset = MarketData::create([
            'user_id' => $admin->id,
            'title' => 'Rice sample',
            'product_id' => $product->id,
            'category_id' => $category->id,
            'location_id' => $location->id,
            'price' => 42.5,
            'demand_level' => 3,
            'supply_level' => 3,
            'data_date' => '2026-12-10',
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.locations.update', $location), [
                'name' => 'Central Market',
                'state' => 'Karnataka',
                'country' => 'India',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('locations', ['id' => $location->id, 'name' => 'Central Market', 'slug' => 'central-market']);
        $this->assertDatabaseHas('market_data', ['id' => $dataset->id, 'location_id' => $location->id]);
    }

    public function test_location_edit_is_admin_only_and_rejects_conflicting_slugs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $first = Location::create(['name' => 'North Market', 'state' => 'Delhi', 'country' => 'India', 'slug' => 'north-market']);
        $second = Location::create(['name' => 'South Market', 'state' => 'Delhi', 'country' => 'India', 'slug' => 'south-market']);

        $this->actingAs($viewer)
            ->put(route('admin.locations.update', $first), ['name' => 'Changed', 'state' => 'Delhi', 'country' => 'India'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('admin.locations.update', $second), ['name' => 'North Market', 'state' => 'Delhi', 'country' => 'India'])
            ->assertSessionHasErrors('slug');

        $this->assertSame('South Market', $second->fresh()->name);
    }

    public function test_news_summary_decodes_entities_without_rendering_html(): void
    {
        MarketNews::create([
            'url_hash' => hash('sha256', 'https://example.test/article'),
            'title' => 'Market overview',
            'summary' => 'North&nbsp;Market &lt;script&gt;alert(1)&lt;/script&gt;',
            'publisher' => 'Example Publisher',
            'category' => 'stock_market',
            'url' => 'https://example.test/article',
            'provider_key' => 'rss_news',
            'retrieved_at' => now(),
        ]);

        $response = $this->get(route('news.index'));
        $response->assertOk()->assertDontSee('&nbsp;');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->getContent());
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $response->getContent());

        $markets = $this->get(route('markets.index'));
        $markets->assertOk()->assertDontSee('&nbsp;')->assertSee('&lt;script&gt;', false);
    }
}
