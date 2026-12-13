<?php

namespace App\Http\Controllers;

use App\Bas\Tutor;
use App\Models\Discussion;
use App\Readings\ReadingLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * How many input tokens each send will use, with all its context, shown
 * beside the send buttons. The page adds an estimate for the typed text.
 */
class TokenController extends Controller
{
    /** A new chat from the reading page: Ask, Find, or either quiz. */
    public function reading(Request $request, string $slug, ReadingLibrary $library, Tutor $tutor): JsonResponse
    {
        $reading = $library->find($slug);
        abort_unless($reading && $reading->isAvailable(), 404);
        abort_if($library->courseFor($request->user(), $reading) === null, 404);
        $input = $request->validate([
            'model' => ['nullable', Rule::in(array_keys(Tutor::models()))],
            // Comma-separated, as the page builds the URL.
            'attach' => ['nullable', 'string'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
        ]);
        $allowed = array_column($library->attachable($request->user(), $slug), 'slug');
        $attach = array_values(array_unique(array_filter(explode(',', $input['attach'] ?? ''))));
        abort_unless(count($attach) <= Discussion::MAX_ATTACHED && ! array_diff($attach, $allowed), 422);
        $model = $input['model'] ?? config('bas.anthropic.model');

        $excerpt = \App\Readings\Excerpt::parse($reading, $input['excerpt'] ?? null);
        abort_if($excerpt === false, 422);

        $new = fn (string $part) => new Discussion(['part' => $part, 'level' => 'easy', 'mode' => 'free', 'model' => $model, 'reading_slug' => $slug, 'excerpt' => $excerpt,
            'attached_slugs' => $part === 'discussion' && $attach ? $attach : null]);
        $key = $this->key($request);

        return response()->json([
            'ask' => $tutor->inputTokens($reading, $new('discussion'), 'ask', $key),
            'find' => $tutor->inputTokens($reading, $new('discussion'), 'find', $key),
            'terms' => $tutor->inputTokens($reading, $new('terms'), 'terms', $key),
            'arguments' => $tutor->inputTokens($reading, $new('arguments'), 'arguments', $key),
        ]);
    }

    /** A new chat from the home page: with the readings picked so far (the first is the main one), or none. */
    public function start(Request $request, ReadingLibrary $library, Tutor $tutor): JsonResponse
    {
        $attach = array_values(array_unique(array_filter(explode(',', (string) $request->query('attach', '')))));
        if ($attach) {
            $request->query->set('attach', implode(',', array_slice($attach, 1)));

            return $this->reading($request, $attach[0], $library, $tutor);
        }
        $model = in_array($request->query('model'), array_keys(Tutor::models()), true) ? $request->query('model') : config('bas.anthropic.model');
        $new = new Discussion(['part' => 'discussion', 'level' => 'easy', 'mode' => 'free', 'model' => $model]);

        return response()->json(['ask' => $tutor->inputTokens(null, $new, 'ask', $this->key($request))]);
    }

    /** The next send in an existing chat. */
    public function chat(Request $request, Discussion $discussion, Tutor $tutor): JsonResponse
    {
        abort_unless($discussion->user_id === $request->user()->id, 404);
        $reading = $discussion->reading();
        abort_if($reading === null && $discussion->reading_slug !== null, 404);
        $key = $this->key($request);
        $kinds = $discussion->canAsk() ? ($reading ? ['ask', 'find'] : ['ask']) : [];
        if (! $discussion->isOpenEnded() && $discussion->openQuestion() && ! $discussion->isFinished() && ! $discussion->awaitingQuestion()) {
            $kinds = $discussion->mode === 'free' ? ['answer', 'dont_know'] : [];
            if ($discussion->canAskAside()) {
                $kinds[] = 'aside';
            }
        }

        return response()->json(collect($kinds)->mapWithKeys(fn ($k) => [$k => $tutor->inputTokens($reading, $discussion, $k, $key)]));
    }

    /** Counting is free: any working key will do. */
    private function key(Request $request): string
    {
        return $request->user()->apiKeyForRequest()['key'] ?? (string) config('bas.anthropic.server_key');
    }
}
