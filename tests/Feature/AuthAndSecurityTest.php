<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_register_as_viewer_or_contributor(): void
    {
        $viewerResponse = $this->post('/register', [
            'name' => 'Viewer User',
            'email' => 'viewer@example.com',
            'role' => 'user',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $viewerResponse->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', [
            'email' => 'viewer@example.com',
            'role' => 'viewer',
        ]);

        $this->post('/logout')->assertRedirect('/');

        $contributorResponse = $this->post('/register', [
            'name' => 'Contrib User',
            'email' => 'contrib@example.com',
            'role' => 'contributor',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $contributorResponse->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', [
            'email' => 'contrib@example.com',
            'role' => 'contributor',
        ]);
    }

    public function test_role_separated_login_portals_and_post_only_logout(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Admin cannot log in via standard login
        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Viewer cannot log in via admin login
        $this->post('/admin/login', [
            'email' => $viewer->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Viewer logs in via /login
        $this->post('/login', [
            'email' => $viewer->email,
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($viewer);

        // GET /logout is no longer accepted (405 Method Not Allowed)
        $this->get('/logout')->assertStatus(405);
        $this->assertAuthenticatedAs($viewer);

        // POST /logout logs out cleanly
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login_and_active_session_is_terminated_when_deactivated(): void
    {
        $user = User::create([
            'name' => 'Deactivated User',
            'email' => 'inactive@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => false,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Simulate user becoming inactive while already authenticated
        $user->update(['is_active' => true]);
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_endpoint_is_rate_limited(): void
    {
        $user = User::create([
            'name' => 'Rate Limit User',
            'email' => 'ratelimit@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_role_based_access_control_boundaries(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-rbac@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $contributor = User::create([
            'name' => 'Contributor',
            'email' => 'contrib-rbac@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'contributor',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer-rbac@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'viewer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        // Viewer boundaries
        $this->actingAs($viewer)->get('/dashboard')->assertOk();
        $this->actingAs($viewer)->get('/saved-datasets')->assertOk();
        $this->actingAs($viewer)->get('/analytics')->assertForbidden();
        $this->actingAs($viewer)->get('/my-datasets')->assertForbidden();
        $this->actingAs($viewer)->get('/market-data/create')->assertForbidden();
        $this->actingAs($viewer)->get('/admin/users')->assertForbidden();

        // Contributor boundaries
        $this->actingAs($contributor)->get('/dashboard')->assertOk();
        $this->actingAs($contributor)->get('/analytics')->assertOk();
        $this->actingAs($contributor)->get('/my-datasets')->assertOk();
        $this->actingAs($contributor)->get('/market-data/create')->assertOk();
        $this->actingAs($contributor)->get('/saved-datasets')->assertForbidden();
        $this->actingAs($contributor)->get('/admin/users')->assertForbidden();

        // Admin boundaries
        $this->actingAs($admin)->get('/dashboard')->assertOk();
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/approvals')->assertOk();
        $this->actingAs($admin)->get('/analytics')->assertForbidden();
        $this->actingAs($admin)->get('/saved-datasets')->assertForbidden();
    }
}
