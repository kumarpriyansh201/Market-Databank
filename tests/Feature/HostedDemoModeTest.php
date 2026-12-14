<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\MarketData;
use Database\Seeders\HostedDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostedDemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_workflows_are_explicitly_unavailable_in_hosted_demo_mode(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.email_enabled' => false,
        ]);

        $this->post('/register', [
            'name' => 'Synthetic Visitor',
            'email' => 'visitor@example.test',
            'password' => 'This is not a real password 123!',
            'password_confirmation' => 'This is not a real password 123!',
        ])->assertStatus(503)->assertSee('Email delivery is unavailable');
    }

    public function test_local_mode_does_not_apply_hosted_demo_feature_gate(): void
    {
        config([
            'hosted_demo.enabled' => false,
            'hosted_demo.email_enabled' => false,
        ]);

        $this->post('/register', [])->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_hosted_demo_disables_import_and_persistent_report_upload_routes(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.uploads_enabled' => false,
        ]);

        $contributor = User::factory()->create([
            'role' => 'contributor',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($contributor)->get('/market-data/import')->assertStatus(503);
        $this->actingAs($contributor)->get('/reports/upload/create')->assertStatus(503);
    }

    public function test_hosted_demo_market_sync_fails_explicitly_instead_of_claiming_success(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.market_feeds_enabled' => false,
        ]);

        $this->artisan('markets:sync')
            ->expectsOutputToContain('External market feeds are disabled in hosted demo mode.')
            ->assertExitCode(1);
    }

    public function test_framework_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_hosted_demo_seeder_is_synthetic_idempotent_and_creates_no_admin(): void
    {
        config([
            'hosted_demo.enabled' => true,
        ]);
        $this->app->detectEnvironment(fn () => 'production');

        app(HostedDemoSeeder::class)->run();
        app(HostedDemoSeeder::class)->run();

        $this->assertSame(12, MarketData::query()->where('provenance_type', 'demonstration')->count());
        $this->assertSame(0, User::query()->where('role', 'admin')->count());
        $syntheticUser = User::query()->where('email', 'synthetic-dataset@example.test')->firstOrFail();
        $this->assertSame('contributor', $syntheticUser->role);
        $this->assertFalse($syntheticUser->is_active);
    }
}
