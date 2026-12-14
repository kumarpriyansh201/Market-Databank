<?php

namespace Database\Seeders;

use App\Models\AiProviderStatus;
use Illuminate\Database\Seeder;

class AiProviderSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('ai.providers', []) as $key => $spec) {
            AiProviderStatus::query()->updateOrCreate(
                ['provider_key' => $key],
                [
                    'name' => $spec['name'] ?? ucfirst($key),
                    'model_name' => $spec['model'] ?? null,
                ]
            );
        }
    }
}
