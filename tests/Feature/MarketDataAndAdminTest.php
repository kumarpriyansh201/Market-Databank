<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MarketDataAndAdminTest extends TestCase
{
    use RefreshDatabase;

    private function seedTaxonomy(): array
    {
        $category = Category::create(['name' => 'Economy', 'slug' => 'economy', 'is_active' => true]);
        $product = Product::create(['name' => 'GDP Growth', 'slug' => 'gdp-growth', 'category_id' => $category->id, 'unit' => 'percent', 'is_active' => true]);
        $location = Location::create(['name' => 'Mumbai', 'state' => 'Maharashtra', 'country' => 'India', 'slug' => 'mumbai']);

        return compact('category', 'product', 'location');
    }

    public function test_admin_can_preserve_contributor_role_and_filter_contributors(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $contributor = User::create([
            'name' => 'Data Contributor',
            'email' => 'contrib@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/users?role=contributor')
            ->assertOk()
            ->assertSee('Data Contributor');

        $this->actingAs($admin)
            ->put("/admin/users/{$contributor->id}", [
                'name' => 'Data Contributor Updated',
                'email' => $contributor->email,
                'role' => 'contributor',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users'));

        $this->assertDatabaseHas('users', [
            'id' => $contributor->id,
            'name' => 'Data Contributor Updated',
            'role' => 'contributor',
            'is_active' => true,
        ]);
    }

    public function test_market_data_crud_validation_and_ownership(): void
    {
        $tax = $this->seedTaxonomy();

        $contributor = User::create([
            'name' => 'Contrib 1',
            'email' => 'c1@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $otherContributor = User::create([
            'name' => 'Contrib 2',
            'email' => 'c2@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Cross-field price validation rejects min_price > price
        $this->actingAs($contributor)
            ->post('/market-data', [
                'product_id' => $tax['product']->id,
                'category_id' => $tax['category']->id,
                'location_id' => $tax['location']->id,
                'price' => 100,
                'min_price' => 150,
                'max_price' => 200,
                'demand_level' => 3,
                'supply_level' => 3,
                'data_date' => '2026-03-15',
            ])
            ->assertSessionHasErrors('min_price');

        // Valid submission by contributor creates pending entry
        $this->actingAs($contributor)
            ->post('/market-data', [
                'product_id' => $tax['product']->id,
                'category_id' => $tax['category']->id,
                'location_id' => $tax['location']->id,
                'price' => 125.50,
                'min_price' => 100,
                'max_price' => 150,
                'demand_level' => 4,
                'supply_level' => 2,
                'data_date' => '2026-03-15',
            ])
            ->assertRedirect(route('market-data.index'));

        $entry = MarketData::firstOrFail();
        $this->assertSame('pending', $entry->status);

        // Owner contributor can view and edit; other contributor gets 403
        $this->actingAs($contributor)->get("/market-data/{$entry->id}")->assertOk();
        $this->actingAs($otherContributor)->get("/market-data/{$entry->id}")->assertForbidden();
        $this->actingAs($otherContributor)->get("/market-data/{$entry->id}/edit")->assertForbidden();

        // Owner contributor updates and deletes
        $this->actingAs($contributor)
            ->put("/market-data/{$entry->id}", [
                'product_id' => $tax['product']->id,
                'category_id' => $tax['category']->id,
                'location_id' => $tax['location']->id,
                'price' => 130.00,
                'min_price' => 110,
                'max_price' => 160,
                'demand_level' => 5,
                'supply_level' => 3,
                'data_date' => '2026-03-16',
            ])
            ->assertRedirect(route('market-data.index'));

        $this->assertDatabaseHas('market_data', [
            'id' => $entry->id,
            'price' => 130.00,
        ]);

        $this->actingAs($contributor)
            ->delete("/market-data/{$entry->id}")
            ->assertRedirect(route('market-data.index'));

        $this->assertDatabaseMissing('market_data', ['id' => $entry->id]);
    }

    public function test_admin_can_manage_categories_products_and_locations(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-tax@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Agriculture',
            'description' => 'Farm goods',
        ])->assertRedirect();

        $category = Category::where('name', 'Agriculture')->firstOrFail();

        $this->actingAs($admin)->post('/admin/products', [
            'name' => 'Wheat',
            'category_id' => $category->id,
            'unit' => 'kg',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/admin/locations', [
            'name' => 'Jaipur',
            'state' => 'Rajasthan',
            'country' => 'India',
        ])->assertRedirect();

        $this->assertDatabaseHas('categories', ['name' => 'Agriculture']);
        $this->assertDatabaseHas('products', ['name' => 'Wheat', 'category_id' => $category->id]);
        $this->assertDatabaseHas('locations', ['name' => 'Jaipur', 'state' => 'Rajasthan']);
    }
}
