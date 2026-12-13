<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SendLoginLink;
use App\Http\Controllers\Controller;
use App\Models\PreapprovedEmail;
use App\Models\User;
use App\Notifications\ReaderLoggedIn;
use App\Notifications\SignupRequested;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

class LoginLinkController extends Controller
{
    public function store(Request $request, SendLoginLink $sendLoginLink): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $sent = fn () => redirect()->route('login')->with('status', 'login-link-sent');

        if ($request->filled('website')) {
            return $sent();
        }

        $email = Str::lower($validated['email']);

        $throttleKey = $email.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            throw ValidationException::withMessages([
                'email' => __('Please wait a moment before requesting another link.'),
            ]);
        }
        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();
        $pending = fn () => redirect()->route('login')->with('status', 'request-pending');

        // Let in ahead of time by an admin: no wait, even if they asked or were declined before.
        $preapproved = PreapprovedEmail::has($email);
        if ($preapproved && $user && ! $user->isApproved() && User::hasRoom()) {
            $user->forceFill(['approved_at' => now(), 'declined_at' => null])->save();
        }

        if ($user?->declined_at !== null && ! $user->isAdmin()) {
            throw ValidationException::withMessages([
                'email' => __("Your request to join Ibid wasn't approved. If you think that's a mistake, write to :email.", ['email' => config('bas.contact_email')]),
            ]);
        }
        if ($user?->isPending()) {
            return $pending();
        }

        $admin = User::isAdminEmail($email);
        if ($user === null && ! $admin && ! User::hasRoom()) {
            throw ValidationException::withMessages([
                'email' => __('Ibid is full for now: sign-ups are limited to :n readers.', ['n' => config('bas.max_users')]),
            ]);
        }

        // New or never-confirmed addresses: at most one email per five minutes,
        // so the form can't be used to flood anyone's inbox (or the admins').
        if ($user === null || $user->email_verified_at === null) {
            $emailThrottleKey = 'unverified-login-link:'.$email;
            if (RateLimiter::tooManyAttempts($emailThrottleKey, 1)) {
                return $user === null && ! $admin && ! $preapproved ? $pending() : $sent();
            }
            RateLimiter::hit($emailThrottleKey, 300);
        }

        if ($user === null && ! $admin && ! $preapproved) {
            // A request to join: an admin approves it, then the reader gets their link.
            $user = User::create(['email' => $email]);
            if (config('bas.admin_emails')) {
                Notification::route('mail', config('bas.admin_emails'))->notify(new SignupRequested($user));
            }

            return $pending();
        }

        if ($user === null) {
            $user = User::create(['email' => $email]);
            $user->forceFill(['approved_at' => now()])->save();
        }

        $sendLoginLink($user);

        return $sent();
    }

    public function authenticate(Request $request, User $user): RedirectResponse
    {
        if (! $user->isApproved()) {
            return redirect()->route('login')->with('status', 'request-pending');
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::login($user, remember: true);
        $first = $user->logins()->doesntExist();
        $login = $user->logins()->create();
        // Tell the admins, except about their own logins. Sent after the page, so a mail problem never holds up a login.
        if (config('bas.admin_emails') && ! $user->isAdmin()) {
            defer(fn () => rescue(fn () => Notification::route('mail', config('bas.admin_emails'))
                ->notify(new ReaderLoggedIn($user, $login->created_at, $first))));
        }
        $request->session()->regenerate();

        return redirect()->intended(route('home', absolute: false));
    }
}
