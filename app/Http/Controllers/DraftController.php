<?php

namespace App\Http\Controllers;

use App\Bas\Tutor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Saves what a reader is typing in a box that has no chat yet, so it waits for them. */
class DraftController extends Controller
{
    public function update(Request $request, string $key): JsonResponse
    {
        $draft = (string) $request->validate(['draft' => ['nullable', 'string', 'max:'.Tutor::MAX_CHARS]])['draft'];
        $request->user()->setDraft($key, $draft);

        return response()->json(['saved' => true]);
    }
}
