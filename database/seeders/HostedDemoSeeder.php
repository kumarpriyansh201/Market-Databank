<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Location;
use App\Models\MarketData;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class HostedDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!config('hosted_demo.enabled') || !app()->environment('production')) {
            throw new \RuntimeException('HostedDemoSeeder requires HOSTED_DEMO_MODE=true in production.');
        }

        $category = Category::firstOrCreate(
            ['slug' => 'synthetic-demonstration'],
            ['name' => 'Synthetic Demonstration', 'description' => 'Clearly labeled synthetic sample values; not observations or forecasts.'],
        );
        $location = Location::firstOrCreate(
            ['slug' => 'demo-location'],
            ['name' => 'Demonstration Region', 'state' => 'Synthetic'],
        );

        $sourceUser = User::firstOrCreate(
            ['email' => 'synthetic-dataset@example.test'],
            [
                'name' => 'Synthetic demonstration data',
                'password' => Str::random(64),
                'role' => 'contributor',
                'is_active' => false,
                'has_local_password' => false,
                'email_verified_at' => now(),
            ],
        );

        $samples = [
            ['Synthetic Sample A', 'units', [42.5, 44.1, 43.2, 46.0]],
            ['Synthetic Sample B', 'index points', [101.0, 102.2, 99.8, 104.3]],
            ['Synthetic Sample C', 'percent', [3.2, 3.4, 3.1, 3.6]],
        ];

        foreach ($samples as [$label, $unit, $values]) {
            $product = Product::firstOrCreate(
                ['slug' => Str::slug($label)],
                ['name' => $label, 'description' => 'Synthetic demonstration values only.', 'category_id' => $category->id, 'unit' => $unit, 'is_active' => true],
            );

            foreach ($values as $index => $value) {
                $date = now()->subDays(count($values) - $index - 1)->toDateString();
                $title = "DEMONSTRATION ONLY — {$label} — {$date}";

                MarketData::firstOrCreate(
                    ['user_id' => $sourceUser->id, 'title' => $title],
                    [
                        'product_id' => $product->id,
                        'category_id' => $category->id,
                        'location_id' => $location->id,
                        'price' => $value,
                        'min_price' => $value,
                        'max_price' => $value,
                        'measurement_unit' => $unit,
                        'demand_level' => 3,
                        'supply_level' => 3,
                        'source' => 'Synthetic demonstration data; not a real market source',
                        'source_type' => 'contributor',
                        'provenance_type' => 'demonstration',
                        'notes' => 'Fabricated deterministic sample for UI demonstration. Not for analysis, trading, or factual inference.',
                        'data_date' => $date,
                        'status' => 'approved',
                    ],
                );
            }
        }
    }
}
