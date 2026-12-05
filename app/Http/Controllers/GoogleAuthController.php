<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Features;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret')) && filled(config('services.google.redirect'));
    }

    public function redirect(Request $request)
    {
        $request->session()->forget(['google.confirm_user', 'google.link_user']);
        if (! self::enabled()) {
            return redirect('/login')->withErrors(['google' => 'La connexion Google attend la configuration OAuth de l’application.']);
        }

        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function confirm(Request $request)
    {
        abort_unless($request->user()->google_id && self::enabled(), 403);
        $request->session()->forget('google.link_user');
        $request->session()->put('google.confirm_user', $request->user()->id);

        return Socialite::driver('google')->with(['prompt' => 'select_account', 'max_age' => '0'])->redirect();
    }

    public function link(Request $request)
    {
        abort_unless(self::enabled() && ! $request->user()->google_id, 403);
        $request->session()->forget('google.confirm_user');
        $request->session()->put('google.link_user', $request->user()->id);

        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function callback(Request $request)
    {
        $confirmUser = $request->session()->pull('google.confirm_user');
        $linkUser = $request->session()->pull('google.link_user');
        $failure = $linkUser ? '/settings/security' : ($confirmUser ? '/user/confirm-password' : '/login');
        if (! self::enabled()) {
            return redirect($failure)->withErrors(['google' => 'La connexion Google attend la configuration OAuth de l’application.']);
        }
        if ($request->has('error')) {
            return redirect($failure)->withErrors(['google' => 'La connexion Google a été annulée.']);
        }
        try {
            $identity = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return redirect($failure)->withErrors(['google' => 'La session Google a expiré. Cliquez à nouveau sur le bouton de connexion.']);
        } catch (GuzzleException|\UnexpectedValueException) {
            return redirect($failure)->withErrors(['google' => 'Google n’a pas pu confirmer la connexion. Réessayez.']);
        }
        $raw = $identity->getRaw();
        $email = strtolower(trim((string) $identity->getEmail()));
        $id = (string) $identity->getId();
        $verified = in_array($raw['email_verified'] ?? $raw['verified_email'] ?? false, [true, 'true', 1], true);
        $authoritative = str_ends_with($email, '@gmail.com') || (is_string($raw['hd'] ?? null) && trim($raw['hd']) !== '');
        if (! $verified || ! $authoritative || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $id === '' || strlen($id) > 255) {
            return redirect($failure)->withErrors(['google' => 'Utilisez une adresse Gmail ou Google Workspace dont Google confirme la propriété.']);
        }
        if ($linkUser) {
            if (! $request->user() || (int) $request->user()->id !== (int) $linkUser || $request->user()->google_id) {
                return redirect($failure)->withErrors(['google' => 'La session a changé. Recommencez l’association.']);
            }
            try {
                DB::transaction(function () use ($id, $request) {
                    if (User::where('google_id', $id)->exists()) {
                        throw ValidationException::withMessages(['google' => 'Ce compte Google est déjà associé à un autre compte Cap Mentor.']);
                    }
                    $request->user()->forceFill(['google_id' => $id])->save();
                });
            } catch (ValidationException $error) {
                return redirect($failure)->withErrors($error->errors());
            } catch (UniqueConstraintViolationException) {
                return redirect($failure)->withErrors(['google' => 'Ce compte Google est déjà associé.']);
            }
            $request->session()->regenerate();

            return redirect('/settings/security');
        }
        if ($confirmUser) {
            if (! $request->user() || (int) $request->user()->id !== (int) $confirmUser || ! hash_equals((string) $request->user()->google_id, $id)) {
                return redirect($failure)->withErrors(['google' => 'Choisissez le compte Google associé à votre session actuelle.']);
            }
            $request->session()->regenerate();
            $request->session()->put('auth.password_confirmed_at', time());

            return redirect()->intended('/settings/security');
        }
        if (Auth::check()) {
            return redirect('/dashboard');
        }
        try {
            $user = DB::transaction(function () use ($id, $email, $identity) {
                $user = User::where('google_id', $id)->lockForUpdate()->first();
                if ($user) {
                    return $user;
                }
                // L’adresse seule ne rattache jamais un compte local existant.
                if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
                    throw ValidationException::withMessages(['google' => 'Un compte existe déjà avec cette adresse. Connectez-vous avec sa méthode habituelle.']);
                }
                if (! Features::enabled(Features::registration())) {
                    throw ValidationException::withMessages(['google' => 'La création de comptes est désactivée.']);
                }
                $user = (new User)->forceFill(['name' => Str::limit((string) ($identity->getName() ?: 'Utilisateur Google'), 180, ''), 'email' => $email, 'email_verified_at' => now(), 'google_id' => $id, 'password' => Str::random(64)]);
                $user->save();
                event(new Verified($user));

                return $user;
            });
        } catch (ValidationException $error) {
            return redirect('/login')->withErrors($error->errors());
        } catch (UniqueConstraintViolationException) {
            return redirect('/login')->withErrors(['google' => 'Le compte vient de changer. Réessayez la connexion.']);
        }
        $request->session()->regenerate();
        // La preuve d’identité Google vient de réussir : elle permet notamment
        // l’enrôlement MFA sans demander un mot de passe local inconnu.
        $request->session()->put('auth.password_confirmed_at', time());
        if (Features::enabled(Features::twoFactorAuthentication()) && $user->two_factor_secret && $user->two_factor_confirmed_at) {
            $request->session()->put(['login.id' => $user->id, 'login.remember' => false]);
            event(new TwoFactorAuthenticationChallenged($user));

            return redirect()->route('two-factor.login');
        }
        Auth::login($user);

        return redirect()->intended('/dashboard');
    }
}
