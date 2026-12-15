<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\MarketData;
use Database\Seeders\HostedDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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

        $this->get('/register')
            ->assertOk()
            ->assertSee('Email sign-up is temporarily unavailable')
            ->assertDontSee('name="password_confirmation"');

        $this->post('/register', [
            'name' => 'Synthetic Visitor',
            'email' => 'visitor@example.test',
            'password' => 'This is not a real password 123!',
            'password_confirmation' => 'This is not a real password 123!',
        ])->assertStatus(503)->assertSee('Email delivery is unavailable');

        $this->assertDatabaseMissing('users', ['email' => 'visitor@example.test']);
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

    public function test_hosted_demo_verified_user_and_admin_authentication_uses_database_sessions(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.email_enabled' => false,
            'session.driver' => 'database',
        ]);
        app('session')->forgetDrivers();

        $viewer = User::factory()->create([
            'email' => 'hosted-viewer@example.test',
            'password' => Hash::make('Synthetic Viewer Password 123!'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $admin = User::factory()->create([
            'email' => 'hosted-admin@example.test',
            'password' => Hash::make('Synthetic Admin Password 123!'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $contributor = User::factory()->create([
            'email' => 'hosted-contributor@example.test',
            'password' => Hash::make('Synthetic Contributor Password 123!'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->get('/login')->assertOk();
        $this->get('/admin/login')->assertOk();

        $this->post('/admin/login', [
            'email' => $viewer->email,
            'password' => 'Synthetic Viewer Password 123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $viewer->email,
            'password' => 'Synthetic Viewer Password 123!',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($viewer);
        $this->assertDatabaseHas('sessions', ['user_id' => $viewer->id]);
        $this->get('/dashboard')->assertOk();
        $this->get('/admin/users')->assertForbidden();

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $contributor->email,
            'password' => 'Synthetic Contributor Password 123!',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($contributor);
        $this->get('/analytics')->assertOk();
        $this->get('/admin/users')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'Synthetic Admin Password 123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'Synthetic Admin Password 123!',
        ])->assertRedirect(route('admin.users'));
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/users')->assertOk();
        $this->get('/analytics')->assertForbidden();
    }

    public function test_unverified_user_cannot_access_authenticated_dashboard_when_email_is_disabled(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.email_enabled' => false,
        ]);

        $user = User::factory()->create([
            'email' => 'unverified-hosted@example.test',
            'password' => Hash::make('Synthetic Unverified Password 123!'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => null,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Synthetic Unverified Password 123!',
        ])->assertRedirect(route('verification.notice'));
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->post('/email/verification-notification')->assertStatus(503);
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
