<?php

namespace App\Http\Controllers;

use App\Models\PreapprovedEmail;
use App\Models\User;
use App\Notifications\SignupApproved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Sign-up requests. Admins approve or decline them from the list (logged in)
 * or from the link in the email they get (signed, so no login needed).
 */
class SignupController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('admin.signups', [
            'pending' => User::pending()->orderBy('created_at')->get(),
            'recent' => User::where(fn ($q) => $q->whereNotNull('approved_at')->orWhereNotNull('declined_at'))
                ->orderByDesc('updated_at')->limit(20)->get(),
            'preapproved' => PreapprovedEmail::orderBy('email')->get(),
        ]);
    }

    public function review(User $user): View
    {
        return view('admin.review', ['user' => $user]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        if ($user->approved_at === null) {
            if (! User::hasRoom()) {
                return back()->with('error', 'Ibid is full: raise BAS_MAX_USERS to let more readers in.');
            }
            $user->forceFill(['approved_at' => now(), 'declined_at' => null])->save();
        } elseif (! $request->boolean('resend')) {
            return $this->done($request, $user, "{$user->email} was already approved.");
        }

        try {
            $user->notify(new SignupApproved(URL::temporarySignedRoute('login.verify', now()->addDays(3), ['user' => $user->id])));
        } catch (\Throwable $e) {
            // Approved either way; the reader can also get a link from the login page.
            report($e);

            return $this->done($request, $user, "Approved {$user->email}, but the email with their login link could not be sent. They can request a link on the login page.");
        }

        return $this->done($request, $user, "Approved {$user->email}: they've been sent a login link.");
    }

    public function decline(Request $request, User $user): RedirectResponse
    {
        if ($user->approved_at === null) {
            $user->forceFill(['declined_at' => now()])->save();
        }

        return $this->done($request, $user, "Declined {$user->email}.");
    }

    /** Let an address in ahead of time. No email is sent: they sign up when they like. */
    public function preapprove(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $email = strtolower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);
        PreapprovedEmail::firstOrCreate(['email' => $email]);

        return redirect()->route('signups.index')->with('status', "{$email} can now sign up without waiting for approval.");
    }

    /** Take an address off the list. An account it already has stays. */
    public function unpreapprove(Request $request, PreapprovedEmail $preapproved): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $preapproved->delete();

        return redirect()->route('signups.index')->with('status', "{$preapproved->email} is off the pre-approved list.");
    }

    private function done(Request $request, User $user, string $status): RedirectResponse
    {
        return $request->user()?->isAdmin()
            ? redirect()->route('signups.index')->with('status', $status)
            : redirect()->to(SignupController::signed('signups.review', $user))->with('status', $status);
    }

    /** A signed link for a request, as used in the email and on the list. */
    public static function signed(string $route, User $user): string
    {
        return URL::temporarySignedRoute($route, now()->addDays(14), ['user' => $user->id]);
    }
}
