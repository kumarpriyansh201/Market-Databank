<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProvisionFirstHostedAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hosted_demo.enabled' => true]);
        $this->password = Str::random(48);
        putenv('FIRST_ADMIN_EMAIL=founder-admin@example.test');
        putenv('FIRST_ADMIN_PASSWORD='.$this->password);
        putenv('DB_PASSWORD='.Str::random(48));
        putenv('EXPECTED_DATABASE=postgres');
    }

    protected function tearDown(): void
    {
        foreach (['FIRST_ADMIN_EMAIL', 'FIRST_ADMIN_PASSWORD', 'DB_PASSWORD', 'EXPECTED_DATABASE'] as $key) {
            putenv($key);
        }

        parent::tearDown();
    }

    public function test_creates_one_active_verified_admin_and_preserves_existing_accounts(): void
    {
        $viewer = User::factory()->create([
            'email' => 'existing-viewer@example.test',
            'google_id' => 'google-viewer-test-id',
            'role' => 'viewer',
            'is_active' => true,
        ]);
        $contributor = User::factory()->create([
            'email' => 'existing-contributor@example.test',
            'role' => 'contributor',
            'is_active' => false,
        ]);

        $this->artisan('hosted-demo:provision-first-admin', [
            '--confirm-creation' => true,
            '--confirm-email-verification' => true,
        ])->expectsOutputToContain('Credentials were not displayed.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'founder-admin@example.test')->firstOrFail();
        $this->assertSame(3, User::query()->count());
        $this->assertSame('viewer', $viewer->fresh()->role);
        $this->assertSame('google-viewer-test-id', $viewer->fresh()->google_id);
        $this->assertSame('contributor', $contributor->fresh()->role);
        $this->assertFalse($contributor->fresh()->is_active);
        $this->assertSame('admin', $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->has_local_password);
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertTrue(Hash::check($this->password, $admin->password));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'hosted_first_admin_provisioned',
            'resource_type' => 'user',
            'resource_id' => $admin->id,
        ]);

        $audit = AuditLog::query()->where('resource_id', $admin->id)->firstOrFail();
        $this->assertStringNotContainsString($this->password, $audit->description.(string) json_encode($audit->metadata));
    }

    public function test_refuses_creation_when_any_admin_already_exists(): void
    {
        $existingAdmin = User::factory()->create(['role' => 'admin', 'email' => 'already-admin@example.test']);

        $this->artisan('hosted-demo:provision-first-admin', [
            '--confirm-creation' => true,
            '--confirm-email-verification' => true,
        ])->expectsOutputToContain('Provisioning refused or rolled back.')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->count());
        $this->assertSame('already-admin@example.test', $existingAdmin->fresh()->email);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_refuses_duplicate_email_without_promoting_existing_account(): void
    {
        $viewer = User::factory()->create([
            'email' => 'founder-admin@example.test',
            'role' => 'viewer',
            'email_verified_at' => null,
        ]);

        $this->artisan('hosted-demo:provision-first-admin', [
            '--confirm-creation' => true,
            '--confirm-email-verification' => true,
        ])->expectsOutputToContain('Provisioning refused or rolled back.')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->count());
        $this->assertSame('viewer', $viewer->fresh()->role);
        $this->assertNull($viewer->fresh()->email_verified_at);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_requires_explicit_creation_and_email_verification_authorization(): void
    {
        $this->artisan('hosted-demo:provision-first-admin', [
            '--confirm-creation' => true,
            '--confirm-email-verification' => false,
        ])->expectsOutputToContain('Both explicit creation and email-verification confirmations are required.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_legacy_interactive_admin_command_cannot_bypass_the_protected_workflow(): void
    {
        $this->artisan('hosted-demo:provision-admin')
            ->expectsOutputToContain('Direct interactive provisioning is disabled.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
