<?php

namespace App\Http\Controllers;

use App\Models\Discussion;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The reader's own data: download it, or delete the account. */
class AccountController extends Controller
{
    public function export(Request $request, string $format): Response
    {
        $user = $request->user();
        $chats = $user->discussions()->with(['turns', 'file'])->oldest()->get();
        $name = 'ibid-chats-'.now()->format('Y-m-d');

        if ($format === 'json') {
            return (new JsonResponse($this->data($user, $chats), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                ->header('Content-Disposition', "attachment; filename=\"{$name}.json\"");
        }

        return response(view('account.export', ['user' => $user, 'chats' => $chats])->render(), 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$name}.md\"",
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['confirm' => ['required', 'string']]);
        if (strtolower(trim($request->input('confirm'))) !== strtolower($user->email)) {
            return back()->withErrors(['confirm' => 'Type your email address to confirm.']);
        }

        Auth::logout();
        $user->deleteAccount();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your account and your chats are deleted.');
    }

    /** Everything stored about the reader, without the model's raw replies (their content is in the fields). */
    private function data(User $user, $chats): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'email' => $user->email,
                'created_at' => $user->created_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'has_own_api_key' => $user->hasApiKey(),
                'free_credit_spent_usd' => round($user->server_spend_usd, 4),
            ],
            'chats' => $chats->map(fn (Discussion $d) => [
                'reading' => $d->reading_slug,
                'reference' => $d->reading()?->bibliography(),
                'file' => $d->file?->only(['name', 'text']),
                'part' => $d->part,
                'level' => $d->isOpenEnded() ? null : $d->level,
                'mode' => $d->isOpenEnded() ? null : $d->mode,
                'started_at' => $d->created_at?->toIso8601String(),
                'finished_at' => $d->finished_at?->toIso8601String(),
                'turns' => $d->turns->map(fn (Turn $t) => array_filter([
                    'from' => $t->role === Turn::BAS ? 'ibid' : 'you',
                    'at' => $t->created_at?->toIso8601String(),
                    'question' => $t->question ?: null,
                    'options' => $t->options ?: null,
                    'text' => $t->body ?: null,
                    'beyond' => $t->beyond ?: null,
                    'citations' => $t->citations ?: null,
                    'choice' => $t->choice,
                    'correct' => $t->correct,
                    'verdict' => $t->verdict,
                    'cost_usd' => $t->cost_usd,
                    'paid_with' => $t->key_source,
                ], fn ($v) => $v !== null))->values(),
            ])->values(),
        ];
    }
}
