<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\OAuthPasswordSetupNotification;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProfileController extends Controller
{
    public function show()
    {
        return view('profile.show', ['user' => auth()->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:20',
            'bio' => 'nullable|string|max:500',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $newEmail = strtolower(trim((string) $validated['email']));
        $currentEmail = strtolower(trim((string) $user->email));
        $emailChanged = $newEmail !== $currentEmail;

        if (config('hosted_demo.enabled') && $emailChanged && !config('hosted_demo.email_enabled', false)) {
            return response()->view('errors.hosted-demo-feature', ['feature' => 'Email delivery'], 503);
        }

        if (config('hosted_demo.enabled') && $request->hasFile('avatar') && !config('hosted_demo.profile_uploads_enabled', false)) {
            return response()->view('errors.hosted-demo-feature', ['feature' => 'Profile image uploads'], 503);
        }

        if ($emailChanged) {
            if (!$user->has_local_password) {
                return back()
                    ->withInput($request->except('current_password'))
                    ->withErrors(['email' => 'Please set up a local password first (under Account Security below) before changing your email address.']);
            }

            $request->validate(['current_password' => 'required|string']);

            if (!Hash::check((string) $request->input('current_password'), $user->password)) {
                return back()
                    ->withInput($request->except('current_password'))
                    ->withErrors(['current_password' => 'Current password is incorrect. Email change was not saved.']);
            }

            $duplicateExists = User::query()
                ->whereRaw('LOWER(email) = ?', [$newEmail])
                ->where('id', '!=', $user->id)
                ->exists();

            if ($duplicateExists) {
                return back()
                    ->withInput($request->except('current_password'))
                    ->withErrors(['email' => 'This email address is already registered to another account.']);
            }

            $validated['email'] = $newEmail;
        } else {
            // Preserve existing verified address cleanly if normalized email is unchanged
            $validated['email'] = $user->email;
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::disk('public')->delete($user->avatar);
            }
            $validated['avatar'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update($validated);

        if ($emailChanged) {
            $user->forceFill([
                'email_verified_at' => null,
            ])->setRememberToken(Str::random(60));
            $user->save();

            AuditLogger::log(
                'user.email_changed',
                "User '{$user->name}' changed account email and requires re-verification.",
                'User',
                $user->id,
                ['verified_reset' => true],
                $user,
                $request
            );

            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                Log::warning('Verification dispatch after email update failed.', [
                    'user_id' => $user->id,
                    'exception' => class_basename($exception),
                ]);

                return redirect()
                    ->route('verification.notice')
                    ->withErrors(['verification' => 'Email updated, but the verification link could not be sent right now. Please use Resend below.']);
            }

            return redirect()
                ->route('verification.notice')
                ->with('status', 'verification-link-sent');
        }

        return back()->with('success', 'Profile updated successfully!');
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        // Never bypass current_password checks merely because google_id exists.
        if (!$user->has_local_password) {
            abort(403, 'Set a local password first using the single-use verified email setup link.');
        }

        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
            'has_local_password' => true,
        ])->setRememberToken(Str::random(60));
        $user->save();

        $this->invalidateOtherSessions($request, $user);

        AuditLogger::log(
            'user.password_updated',
            "User '{$user->name}' updated their account password.",
            'User',
            $user->id,
            [],
            $user,
            $request
        );

        return back()->with('success', 'Password updated successfully!');
    }

    public function requestPasswordSetup(Request $request)
    {
        $user = $request->user();
        if (!$user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        if ($user->has_local_password) {
            return back()->with('info', 'Your account already has a local password configured. Use Change Password instead.');
        }

        $rawToken = Str::random(64);
        $tokenHash = hash('sha256', $rawToken);
        $expireMinutes = 30;

        DB::transaction(function () use ($user, $tokenHash, $expireMinutes) {
            DB::table('oauth_password_setup_tokens')
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->delete();

            DB::table('oauth_password_setup_tokens')->insert([
                'user_id' => $user->id,
                'token_hash' => $tokenHash,
                'expires_at' => now()->addMinutes($expireMinutes),
                'created_at' => now(),
            ]);
        });

        $setupUrl = route('profile.password-setup.show', ['token' => $rawToken]);

        try {
            $user->notify(new OAuthPasswordSetupNotification($setupUrl, $expireMinutes));
        } catch (Throwable $exception) {
            Log::warning('OAuth local password setup email dispatch failed.', [
                'user_id' => $user->id,
                'exception' => class_basename($exception),
            ]);

            return back()->withErrors(['password_setup' => 'Unable to send the password setup email right now. Please try again later.']);
        }

        AuditLogger::log(
            'user.password_setup_requested',
            "Single-use local password setup link dispatched to verified address for '{$user->name}'.",
            'User',
            $user->id,
            [],
            $user,
            $request
        );

        return back()->with('success', 'A single-use password setup link has been sent to your verified email address.');
    }

    public function showPasswordSetup(Request $request, string $token)
    {
        $user = $request->user();
        if ($user->has_local_password) {
            return redirect()->route('profile')->with('info', 'Local password is already configured.');
        }

        $record = $this->findValidSetupToken($user, $token);
        if (!$record) {
            return redirect()->route('profile')->withErrors([
                'password_setup' => 'This local password setup link is invalid, already used, or has expired.',
            ]);
        }

        return view('profile.password-setup', ['token' => $token]);
    }

    public function storePasswordSetup(Request $request)
    {
        $user = $request->user();
        if ($user->has_local_password) {
            return redirect()->route('profile')->with('info', 'Local password is already configured.');
        }

        $validated = $request->validate([
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $tokenHash = hash('sha256', $validated['token']);

        $consumed = DB::transaction(function () use ($user, $tokenHash, $validated) {
            $tokenRow = DB::table('oauth_password_setup_tokens')
                ->where('user_id', $user->id)
                ->where('token_hash', $tokenHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (!$tokenRow) {
                return false;
            }

            DB::table('oauth_password_setup_tokens')
                ->where('id', $tokenRow->id)
                ->update(['used_at' => now()]);

            DB::table('oauth_password_setup_tokens')
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->delete();

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'has_local_password' => true,
            ])->setRememberToken(Str::random(60));
            $user->save();

            return true;
        });

        if (!$consumed) {
            return redirect()->route('profile')->withErrors([
                'password_setup' => 'This local password setup link is invalid, already used, or has expired.',
            ]);
        }

        $this->invalidateOtherSessions($request, $user);

        AuditLogger::log(
            'user.local_password_set',
            "Google-linked user '{$user->name}' completed single-use local password setup.",
            'User',
            $user->id,
            [],
            $user,
            $request
        );

        return redirect()->route('profile')->with('success', 'Local password set up successfully! Other sessions have been invalidated.');
    }

    private function findValidSetupToken(User $user, string $rawToken): ?object
    {
        $tokenHash = hash('sha256', $rawToken);

        return DB::table('oauth_password_setup_tokens')
            ->where('user_id', $user->id)
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    private function invalidateOtherSessions(Request $request, User $user): void
    {
        if ($request->hasSession()) {
            $currentSessionId = $request->session()->getId();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $currentSessionId)
                    ->delete();
            }
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }
    }

    public function notifications()
    {
        $notifications = UserNotification::where('user_id', auth()->id())
            ->latest()
            ->paginate(20);

        return view('profile.notifications', compact('notifications'));
    }

    public function markNotificationRead(Request $request, UserNotification $notification)
    {
        if ($notification->user_id !== auth()->id()) {
            abort(403);
        }

        $notification->update(['is_read' => true]);

        if ($notification->link && $this->isSafeRedirectUrl($notification->link, $request)) {
            return redirect($notification->link);
        }

        return back();
    }

    private function isSafeRedirectUrl(string $link, Request $request): bool
    {
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            return true;
        }

        $parsed = parse_url($link);
        if (!$parsed || empty($parsed['host'])) {
            return false;
        }

        return strcasecmp($parsed['host'], $request->getHost()) === 0;
    }

    public function markAllRead()
    {
        UserNotification::where('user_id', auth()->id())
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return back()->with('success', 'All notifications marked as read.');
    }
}
