<?php

namespace App\Http\Controllers;

use App\Models\Turn;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The admin's page for checking costs: token counts and list prices, which readers don't see. */
class UsageController extends Controller
{
    private const DAYS = 30;

    public function index(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 404);

        $replies = Turn::where('role', Turn::BAS)->whereNotNull('cost_usd')
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->with('discussion')->latest('id')->get()
            ->map(fn (Turn $t) => $this->row($t));

        return view('admin.usage', [
            'days' => self::DAYS,
            'models' => $replies->groupBy('model')->map(fn ($rows) => [
                'replies' => $rows->count(),
                ...collect(['new', 'written', 'read', 'out', 'thinking', 'cost'])->mapWithKeys(fn ($k) => [$k => $rows->sum($k)]),
            ])->sortByDesc('cost'),
            'replies' => $replies->take(50),
        ]);
    }

    /** Numbers only: nothing about who asked, or what. */
    private function row(Turn $turn): array
    {
        $u = $turn->usage ?? [];

        return [
            'at' => $turn->created_at,
            'kind' => match (true) {
                (bool) $turn->find => 'Find',
                (bool) $turn->discussion?->isOpenEnded() => 'Ask',
                (bool) $turn->aside => 'Aside',
                default => 'Quiz',
            },
            'model' => $u['ibid']['model'] ?? ($turn->find ? config('bas.anthropic.find_model') : $turn->discussion?->modelId()),
            'new' => (int) ($u['input_tokens'] ?? 0),
            'written' => (int) ($u['cache_creation_input_tokens'] ?? 0),
            'read' => (int) ($u['cache_read_input_tokens'] ?? 0),
            'out' => (int) ($u['output_tokens'] ?? 0),
            'thinking' => (int) ($u['output_tokens_details']['thinking_tokens'] ?? 0),
            'cost' => (float) $turn->cost_usd,
            'key' => $turn->key_source === 'server' ? 'ours' : 'their own',
        ];
    }
}
