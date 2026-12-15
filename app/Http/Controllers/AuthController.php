<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showAdminLogin()
    {
        return view('auth.admin-login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            if (!Auth::user()->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'Your account has been deactivated.']);
            }

            if (Auth::user()->isAdmin()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'Admin accounts must sign in from the admin login page.']);
            }

            if (!Auth::user()->hasVerifiedEmail()) {
                return redirect()->route('verification.notice');
            }

            return redirect()->intended('/dashboard');
        }

        return back()->withErrors(['email' => 'The provided credentials do not match our records.']);
    }

    public function adminLogin(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            if (!Auth::user()->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'Your account has been deactivated.']);
            }

            if (!Auth::user()->isAdmin()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'Use the user/contributor login page for this account.']);
            }

            return redirect()->intended(route('admin.users'));
        }

        return back()->withErrors(['email' => 'The provided credentials do not match our records.']);
    }

    public function showRegister()
    {
        return view('auth.register', [
            'emailRegistrationAvailable' => !config('hosted_demo.enabled') || config('hosted_demo.email_enabled'),
        ]);
    }

    public function redirectToGoogle()
    {
        if (blank(Config::get('services.google.client_id')) || blank(Config::get('services.google.client_secret'))) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Google sign-in is not configured yet. Please add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.']);
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(Request $request)
    {
        if ($request->filled('error')) {
            Log::info('Google OAuth cancelled or denied by user.', [
                'error' => mb_substr((string) $request->query('error'), 0, 64),
            ]);

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Google sign-in was cancelled or denied. Please try again.']);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            Log::warning('Google OAuth callback validation failed.', [
                'exception' => class_basename($exception),
            ]);

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Google sign-in failed or session expired. Please try again.']);
        }

        $googleId = trim((string) $googleUser->getId());
        $email = strtolower(trim((string) $googleUser->getEmail()));
        $rawUser = (array) ($googleUser->user ?? []);
        $verifiedFlag = $rawUser['email_verified'] ?? $rawUser['verified_email'] ?? null;

        if ($email === '' || $googleId === '') {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Unable to fetch your Google account details.']);
        }

        if ($verifiedFlag !== null && !filter_var($verifiedFlag, FILTER_VALIDATE_BOOLEAN)) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Your Google email address must be verified before signing in.']);
        }

        $user = User::where('google_id', $googleId)->first();
        if (!$user) {
            $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        }

        $isNewUser = false;
        if ($user) {
            if ($user->google_id && $user->google_id !== $googleId) {
                return redirect()
                    ->route('login')
                    ->withErrors(['email' => 'This email address is already linked to a different Google account.']);
            }

            if (!$user->is_active) {
                return redirect()
                    ->route('login')
                    ->withErrors(['email' => 'Your account has been deactivated.']);
            }

            if ($user->isAdmin()) {
                return redirect()
                    ->route('admin.login')
                    ->withErrors(['email' => 'Admin accounts must sign in from the admin login page.']);
            }

            $dirty = false;
            if (!$user->google_id) {
                $user->google_id = $googleId;
                $dirty = true;
            }
            if (!$user->email_verified_at && strcasecmp((string) $user->email, $email) === 0) {
                $user->email_verified_at = now();
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
        } else {
            $isNewUser = true;
            $user = User::create([
                'name' => trim((string) ($googleUser->getName() ?: 'Google User')),
                'email' => $email,
                'password' => Hash::make(Str::password(32)),
                'has_local_password' => false,
                'role' => 'viewer',
                'is_active' => true,
                'email_verified_at' => now(),
                'google_id' => $googleId,
            ]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        AuditLogger::log(
            $isNewUser ? 'user.google_registered' : 'user.google_login',
            $isNewUser
                ? "User '{$user->name}' registered via Google OAuth as Viewer."
                : "User '{$user->name}' signed in via Google OAuth.",
            'User',
            $user->id,
            ['provider' => 'google'],
            $user,
            $request
        );

        return redirect()->intended(route('dashboard'));
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:user,contributor',
        ]);

        // Keep compatibility with DB enum values while exposing business-friendly labels in UI.
        $storedRole = $validated['role'] === 'contributor' ? 'contributor' : 'viewer';

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $storedRole,
            'is_active' => true,
        ]);

        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            Log::warning('Registration verification email dispatch failed.', [
                'user_id' => $user->id,
                'exception' => class_basename($exception),
            ]);
            Auth::login($user);

            return redirect()
                ->route('verification.notice')
                ->withErrors(['verification' => 'Account created, but verification email delivery failed. Please try resending shortly.']);
        }

        Auth::login($user);

        return redirect('/dashboard');
    }

    // ── Email Verification ──
    public function showVerificationNotice(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        return view('auth.verify-email');
    }

    public function verifyEmail(EmailVerificationRequest $request)
    {
        $request->fulfill();

        AuditLogger::log(
            'user.email_verified',
            "User '{$request->user()->name}' verified their email address.",
            'User',
            $request->user()->id,
            [],
            $request->user(),
            $request
        );

        return redirect()->route('dashboard')->with('success', 'Your email address has been verified!');
    }

    public function resendVerificationEmail(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard'));
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::warning('Resend verification email dispatch failed.', [
                'user_id' => $request->user()->id,
                'exception' => class_basename($exception),
            ]);

            return back()->withErrors(['verification' => 'Unable to send verification email right now. Please try again later.']);
        }

        return back()->with('status', 'verification-link-sent');
    }

    // ── Forgot & Reset Password ──
    public function showForgotPassword()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (Throwable $exception) {
            Log::warning('Password reset email dispatch failed.', [
                'exception' => class_basename($exception),
            ]);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Unable to send password reset email right now. Please try again later.']);
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => __($status)]);
        }

        // Uniform response prevents account/email enumeration across registered and non-existent emails.
        return back()->with('status', 'If an account matches that email address, a password reset link has been sent.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'has_local_password' => true,
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));

                AuditLogger::log(
                    'user.password_reset',
                    "Password reset completed for user '{$user->name}' (#{$user->id}).",
                    'User',
                    $user->id,
                    [],
                    $user
                );
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
