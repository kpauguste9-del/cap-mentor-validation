<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.google.client_id' => 'client-test', 'services.google.client_secret' => 'secret-test', 'services.google.redirect' => 'http://localhost/auth/google/callback']);
    }

    private function identity(string $id = 'google-1', string $email = 'owner@gmail.com', bool $verified = true, ?string $hd = null): void
    {
        $identity = (new GoogleUser)->setRaw(['sub' => $id, 'email_verified' => $verified, 'hd' => $hd])->map(['id' => $id, 'email' => $email, 'name' => 'Compte Google']);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($identity);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }

    public function test_login_button_exposes_only_configuration_state(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->where('googleEnabled', true));
        config(['services.google.client_secret' => null]);
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('googleEnabled', false));
        $this->get('/auth/google/redirect')->assertRedirect('/login')->assertSessionHasErrors('google');
    }

    public function test_redirect_uses_state_and_only_identity_scopes(): void
    {
        $response = $this->get('/auth/google/redirect');
        $response->assertRedirect();
        $url = $response->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('https://accounts.google.com/', $url);
        $this->assertNotEmpty($query['state']);
        $this->assertSame(session('state'), $query['state']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertArrayNotHasKey('client_secret', $query);
    }

    public function test_invalid_state_never_authenticates_or_creates_an_account(): void
    {
        $this->withSession(['state' => 'expected'])->get('/auth/google/callback?code=x&state=wrong')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_verified_google_signup_does_not_need_smtp_and_grants_only_named_admin(): void
    {
        Notification::fake();
        config(['mail.default' => 'log', 'administration.emails' => ['owner@gmail.com']]);
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect('/dashboard');
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('administrateur', $user->role);
        $this->assertSame('google-1', $user->google_id);
        $this->assertArrayNotHasKey('google_id', $user->toArray());
        $this->assertNotNull(session('auth.password_confirmed_at'));
        $this->get('/admin/feedbacks')->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_existing_local_email_is_not_automatically_linked(): void
    {
        $user = User::factory()->create(['email' => 'owner@gmail.com']);
        $hash = $user->password;
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_existing_google_account_still_requires_its_mfa(): void
    {
        $user = User::factory()->withTwoFactor()->create(['email' => 'owner@gmail.com']);
        $user->forceFill(['google_id' => 'google-1'])->save();
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->assertSame($user->id, session('login.id'));
    }

    public function test_unverified_and_non_authoritative_email_are_refused(): void
    {
        $this->identity(verified: false);
        $this->get('/auth/google/callback?code=test')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_third_party_email_cannot_skip_its_ownership_check(): void
    {
        $this->identity(email: 'user@external.example');
        $this->get('/auth/google/callback?code=test')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_workspace_identity_is_supported(): void
    {
        $this->identity(email: 'user@school.example', hd: 'school.example');
        $this->get('/auth/google/callback?code=test')->assertRedirect('/dashboard');
        $this->assertTrue(User::firstOrFail()->hasVerifiedEmail());
    }

    public function test_google_reconfirmation_requires_the_same_provider_identity(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['google_id' => 'google-1'])->save();
        $this->actingAs($user)->withSession(['google.confirm_user' => $user->id]);
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect('/settings/security');
        $this->assertNotNull(session('auth.password_confirmed_at'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_existing_account_can_explicitly_link_google_without_losing_its_data(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $this->actingAs($user)->withSession(['google.link_user' => $user->id]);
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect('/settings/security');
        $this->assertSame('google-1', $user->fresh()->google_id);
        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_linking_requires_password_confirmation_and_cannot_reuse_another_identity(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/auth/google/link')->assertRedirect(route('password.confirm'));
        $owner = User::factory()->create();
        $owner->forceFill(['google_id' => 'google-1'])->save();
        $this->withSession(['google.link_user' => $user->id]);
        $this->identity();
        $this->get('/auth/google/callback?code=test')->assertRedirect('/settings/security')->assertSessionHasErrors('google');
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_other_google_account_cannot_reconfirm_current_session(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['google_id' => 'google-1'])->save();
        $this->actingAs($user)->withSession(['google.confirm_user' => $user->id]);
        $this->identity(id: 'different');
        $this->get('/auth/google/callback?code=test')->assertRedirect('/user/confirm-password')->assertSessionHasErrors('google');
        $this->assertNull(session('auth.password_confirmed_at'));
        $this->assertAuthenticatedAs($user);
    }
}
