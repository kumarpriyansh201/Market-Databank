<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class Phase2AuthAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_flow_and_invalid_signature_handling(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Verify User',
            'email' => 'verify@example.com',
            'role' => 'user',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'verify@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);

        // Unverified user is redirected to verification notice on protected routes
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('verification.notice'));

        // Resend verification email
        $this->actingAs($user)
            ->post('/email/verification-notification')
            ->assertSessionHas('status', 'verification-link-sent');

        // Tampered / invalid signature redirects back to notice with error
        $this->actingAs($user)
            ->get('/email/verify/' . $user->id . '/invalid-hash?signature=bad')
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHasErrors('verification');

        // Valid signed URL verifies user and unlocks dashboard
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)
            ->get($verificationUrl)
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.email_verified', 'resource_id' => $user->id]);
    }

    public function test_forgot_and_reset_password_workflow(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'Reset User',
            'email' => 'reset@example.com',
            'password' => Hash::make('oldpassword123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->get('/forgot-password')->assertOk();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::createToken($user);

        $this->get("/reset-password/{$token}?email=" . urlencode($user->email))
            ->assertOk();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'resource_id' => $user->id]);

        // Can sign in with the new password
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'newpassword123',
        ])->assertRedirect('/dashboard');
    }

    public function test_audit_logs_record_admin_actions_and_are_restricted_to_admins(): void
    {
        $admin = User::create([
            'name' => 'Audit Admin',
            'email' => 'audit-admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $target = User::create([
            'name' => 'Target User',
            'email' => 'target@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $contributor = User::create([
            'name' => 'Contrib User',
            'email' => 'contrib-audit@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Non-admins cannot access audit logs
        $this->actingAs($target)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($contributor)->get('/admin/audit-logs')->assertForbidden();

        // Admin changes user role and deactivates user
        $this->actingAs($admin)->put("/admin/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'contributor',
            // omit is_active to deactivate
        ])->assertRedirect(route('admin.users'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.role_updated', 'resource_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'resource_id' => $target->id]);

        // Admin views audit logs page with filters
        $this->actingAs($admin)
            ->get('/admin/audit-logs?action=user.role_updated')
            ->assertOk()
            ->assertSee('user.role_updated');
    }
}
