<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\AuthMail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuthMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_transport_never_receives_authentication_links(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();
        $user = User::factory()->unverified()->create();
        foreach (['verification', 'reset'] as $kind) {
            try {
                if ($kind === 'verification') {
                    $user->sendEmailVerificationNotification();
                } else {
                    $user->sendPasswordResetNotification('token-test');
                }
                $this->fail('Le transport journal doit être refusé.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('email', $e->errors());
            }
        }
        Notification::assertNothingSent();
    }

    public function test_registration_does_not_create_a_stranded_account_without_mail(): void
    {
        config(['mail.default' => 'log']);
        $this->post('/register', ['name' => 'Test', 'email' => 'new@example.org', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.org']);
    }

    public function test_french_messages_keep_the_signed_verification_and_reset_link(): void
    {
        $user = User::factory()->unverified()->create();
        $verification = (new VerifyEmail)->toMail($user);
        $this->assertSame('Cap Mentor — Validez votre adresse e-mail', $verification->subject);
        $this->assertStringContainsString('signature=', $verification->actionUrl);
        $reset = (new ResetPassword('token-test'))->toMail($user);
        $this->assertSame('Cap Mentor — Réinitialisez votre mot de passe', $reset->subject);
        $this->assertStringContainsString('token-test', $reset->actionUrl);
        $this->assertStringContainsString(urlencode($user->email), $reset->actionUrl);
    }

    public function test_only_designated_verified_addresses_become_admins_and_mfa_remains_required(): void
    {
        config(['administration.emails' => ['owner@example.org']]);
        $owner = User::factory()->unverified()->create(['email' => 'owner@example.org']);
        event(new Verified($owner));
        $this->assertSame('enseignant', $owner->fresh()->role);
        $owner->markEmailAsVerified();
        event(new Verified($owner));
        $this->assertSame('administrateur', $owner->fresh()->role);
        $this->assertFalse(Gate::forUser($owner->fresh())->allows('admin-feedbacks'));
        $other = User::factory()->create();
        event(new Verified($other));
        $this->assertSame('enseignant', $other->fresh()->role);
    }

    public function test_smtp_status_requires_credentials_without_displaying_them(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'owner@gmail.com', 'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.username' => 'owner@gmail.com', 'mail.mailers.smtp.password' => null, 'mail.mailers.smtp.url' => null]);
        $this->assertFalse(app(AuthMail::class)->status()['ready']);
        config(['mail.mailers.smtp.password' => 'secret-never-displayed']);
        $state = app(AuthMail::class)->status();
        $this->assertTrue($state['ready']);
        $this->assertStringNotContainsString('secret-never-displayed', json_encode($state));
    }
}
