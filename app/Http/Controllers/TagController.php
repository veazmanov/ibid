<?php

namespace App\Http\Controllers;

use App\Models\ReadingTag;
use App\Readings\Reading;
use App\Readings\ReadingLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Each reader's own tags on readings: thematic groups, private to them. */
class TagController extends Controller
{
    /** Replace the reader's tags on one reading they can use. */
    public function update(Request $request, string $slug, ReadingLibrary $library): JsonResponse
    {
        $reading = $library->find($slug);
        abort_unless($reading && $library->courseFor($request->user(), $reading), 404);
        $data = $request->validate(['tags' => ['nullable', 'string', 'max:1000']]);
        $tags = ReadingTag::parse($data['tags'] ?? '');
        $request->user()->setTags($slug, $tags);

        return response()->json(['tags' => $tags]);
    }

    /** Every reading the reader gave this tag, wherever it is. */
    public function show(Request $request, string $tag, ReadingLibrary $library): View
    {
        $user = $request->user();
        $readings = $user->readingTags()->where('tag', $tag)->pluck('reading_slug')
            ->map(fn (string $slug) => $library->find($slug))
            ->filter(fn (?Reading $r) => $r && $library->courseFor($user, $r))
            ->sortBy(fn (Reading $r) => $r->author.$r->year)->values();

        return view('tags.show', ['tag' => $tag, 'readings' => $readings]);
    }
}
