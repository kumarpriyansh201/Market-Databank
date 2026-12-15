<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.google.client_id', 'test-google-client-id.apps.googleusercontent.com');
        Config::set('services.google.client_secret', 'GOCSPX-test-secret-value');
        Config::set('services.google.redirect', 'http://localhost:8000/auth/google/callback');
    }

    public function test_login_and_register_pages_display_continue_with_google_button(): void
    {
        $redirectUrl = route('auth.google.redirect');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee($redirectUrl);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee($redirectUrl);
    }

    public function test_google_redirect_uses_stateful_oauth_and_configured_redirect_uri(): void
    {
        $response = $this->get(route('auth.google.redirect'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $location);
        $this->assertStringContainsString('redirect_uri=' . urlencode('http://localhost:8000/auth/google/callback'), $location);
        $this->assertStringContainsString('state=', $location);
        $this->assertNotEmpty(session('state'));
    }

    public function test_invalid_or_expired_oauth_state_and_denied_consent_fail_safely(): void
    {
        // 1. Denied consent (?error=access_denied) returns cleanly without auth
        $denied = $this->get(route('auth.google.callback', ['error' => 'access_denied']));
        $denied->assertRedirect(route('login'));
        $denied->assertSessionHasErrors('email');
        $this->assertGuest();

        // 2. Invalid/mismatched state triggers Socialite InvalidStateException & stays guest
        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException());
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $invalidState = $this->get(route('auth.google.callback', ['state' => 'tampered', 'code' => 'bad']));
        $invalidState->assertRedirect(route('login'));
        $invalidState->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_new_google_user_registers_as_verified_viewer_and_can_post_logout(): void
    {
        $socialiteUser = $this->makeSocialiteUser('goog-101', 'NewUser@Example.com', 'Google Viewer', true);
        $this->mockSocialiteGoogleUser($socialiteUser);

        $response = $this->get(route('auth.google.callback', ['state' => 'valid', 'code' => 'valid-code']));
        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'newuser@example.com')->firstOrFail();
        $this->assertEquals('viewer', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertEquals('goog-101', $user->google_id);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'user.google_registered',
        ]);

        // POST-only logout works cleanly
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_hosted_demo_google_sign_in_requires_an_explicit_verified_email_claim(): void
    {
        config([
            'hosted_demo.enabled' => true,
            'hosted_demo.email_enabled' => false,
        ]);

        $socialiteUser = new SocialiteUser();
        $socialiteUser->id = 'goog-no-verification-claim';
        $socialiteUser->email = 'missing-claim@example.test';
        $socialiteUser->name = 'Missing Claim';
        $socialiteUser->user = [
            'sub' => 'goog-no-verification-claim',
            'email' => 'missing-claim@example.test',
        ];
        $this->mockSocialiteGoogleUser($socialiteUser);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'missing-claim@example.test']);
    }

    public function test_existing_contributor_links_google_without_duplicates_or_role_change(): void
    {
        $contributor = User::factory()->create([
            'email' => 'contrib@example.com',
            'role' => 'contributor',
            'is_active' => true,
            'google_id' => null,
            'email_verified_at' => null,
        ]);

        // First login links google_id and marks email verified while preserving contributor role
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-202', 'contrib@example.com', 'Contributor User', true));
        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $this->assertEquals(1, User::where('email', 'contrib@example.com')->count());
        $contributor->refresh();
        $this->assertEquals('contributor', $contributor->role);
        $this->assertEquals('goog-202', $contributor->google_id);
        $this->assertNotNull($contributor->email_verified_at);

        // Logout & repeat Google login hits the same record cleanly
        $this->post(route('logout'));
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-202', 'contrib@example.com', 'Contributor User', true));
        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));
        $this->assertEquals(1, User::where('email', 'contrib@example.com')->count());
    }

    public function test_oauth_blocks_unverified_emails_mismatched_google_ids_inactive_users_and_admins(): void
    {
        // 1. Unverified Google email rejected
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-unver', 'unver@example.com', 'Unverified', false));
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // 2. Email linked to a different google_id rejects account-takeover collision
        User::factory()->create(['email' => 'victim@example.com', 'google_id' => 'goog-original', 'role' => 'viewer', 'is_active' => true]);
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-attacker', 'victim@example.com', 'Attacker', true));
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // 3. Inactive account rejected
        User::factory()->create(['email' => 'suspended@example.com', 'google_id' => 'goog-suspended', 'is_active' => false]);
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-suspended', 'suspended@example.com', 'Suspended', true));
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // 4. Admin account cannot bypass admin login portal via public Google OAuth
        User::factory()->create(['email' => 'boss@example.com', 'role' => 'admin', 'is_active' => true]);
        $this->mockSocialiteGoogleUser($this->makeSocialiteUser('goog-boss', 'boss@example.com', 'Boss Admin', true));
        $this->get(route('auth.google.callback'))->assertRedirect(route('admin.login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_google_oauth_endpoints_enforce_rate_limiting(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->get(route('auth.google.redirect'))->assertRedirect();
        }

        $this->get(route('auth.google.redirect'))->assertStatus(429);
    }

    private function makeSocialiteUser(string $id, string $email, string $name, bool $emailVerified): SocialiteUser
    {
        $user = new SocialiteUser();
        $user->id = $id;
        $user->email = $email;
        $user->name = $name;
        $user->user = [
            'sub' => $id,
            'email' => $email,
            'email_verified' => $emailVerified,
        ];

        return $user;
    }

    private function mockSocialiteGoogleUser(SocialiteUser $socialiteUser): void
    {
        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }
}
