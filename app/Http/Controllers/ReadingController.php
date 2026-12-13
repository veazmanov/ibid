<?php

namespace App\Http\Controllers;

use App\Readings\Reading;
use App\Readings\ReadingLibrary;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReadingController extends Controller
{
    public function index(Request $request, ReadingLibrary $library): View
    {
        \App\Readings\StacksSync::soon($request->user());

        return view('courses.index', [
            'courses' => $library->courses()->filter(fn ($c, $slug) => ! $c['private'] && $request->user()->canSeeCourse($c, $slug)),
            'private' => $request->user()->texts()->count() + $library->privateReadings($request->user())->count(),
            'logins' => $request->user()->isAdmin()
                ? \App\Models\Login::with('user')->latest('id')->limit(20)->get()
                : null,
        ]);
    }

    /** One course: its readings by week. */
    public function course(string $course, ReadingLibrary $library): View|\Illuminate\Http\RedirectResponse
    {
        $data = $library->courses()->get($course) ?? abort(404);
        abort_unless(request()->user()->canSeeCourse($data, $course), 404);
        // A private collection is part of the reader's one Private collection.
        if ($data['private']) {
            return redirect()->route('texts.index');
        }
        $query = trim((string) request()->query('q', ''));
        $terms = Reading::searchTerms($query);
        if ($terms !== []) {
            $data['weeks'] = $data['weeks']
                ->map(fn ($readings) => collect($readings)->filter(fn (Reading $r) => $r->referenceMatches($terms)))
                ->filter(fn ($readings) => $readings->isNotEmpty());
        }

        return view('courses.show', [
            'course' => $data,
            'open' => request()->user()->canReadCourse($data, $course),
            'query' => $query,
        ]);
    }

    /** The whole page-numbered transcription: for everyone if the work is in the public domain, else for the admin only. */
    public function text(string $slug, ReadingLibrary $library): View
    {
        // Readers' own texts are theirs alone, admins included.
        abort_unless(\App\Models\UserText::idFromSlug($slug) === null, 404);
        $reading = $library->find($slug);
        abort_unless($reading && $reading->transcriptionOpenTo(request()->user()), 404);

        return view('readings.text', [
            'reading' => $reading,
            'pages' => $reading->pages(),
            'canChat' => ! $reading->hidden && $library->courseFor(request()->user(), $reading) !== null,
        ]);
    }

    /** What a reader can pick from to ask about part of a reading: its sections, and every page or paragraph. */
    public function parts(string $slug, ReadingLibrary $library): \Illuminate\Http\JsonResponse
    {
        $reading = $library->find($slug);
        abort_unless($reading && $reading->isAvailable(), 404);
        $library->courseOrAbort(request()->user(), $reading);

        return response()->json($this->partsOf($reading));
    }

    public function partsOf(Reading $reading): array
    {
        return [
            'labels' => array_map(strval(...), array_keys($reading->pages())),
            'sections' => array_map(fn (array $s) => [
                'name' => preg_match('/^\d/', $s['name']) ? 'Section '.$s['name'] : $s['name'],
                'title' => $s['title'], 'level' => $s['level'], 'from' => $s['from'], 'to' => $s['to'],
                'span' => \App\Readings\Excerpt::span($reading, [$s['from'], $s['to']]),
            ], $reading->sections()),
        ];
    }

    /** The chat setup page for one reading: part, level and answers. */
    public function show(string $slug, ReadingLibrary $library): View|\Illuminate\Http\RedirectResponse
    {
        if (($id = \App\Models\UserText::idFromSlug($slug)) !== null) {
            return redirect()->route('texts.show', $id);
        }
        $reading = $library->find($slug);
        abort_unless($reading && $reading->isAvailable() && ! $reading->hidden, 404);
        // Shown under the first collection it is listed in that this person can use.
        $courseSlug = $library->courseOrAbort(request()->user(), $reading);
        $course = $library->courses()->get($courseSlug);
        $reading = $reading->asListedIn(collect($reading->listings)->firstWhere('course', $courseSlug));

        $mine = request()->user()->discussions()->with('turns')->latest('id');

        return view('readings.show', [
            'reading' => $reading,
            'course' => $course,
            'courseSlug' => $courseSlug,
            'attachable' => $library->attachable(request()->user(), $reading->slug),
            'chats' => (clone $mine)->where('reading_slug', $slug)->get(),
            'mentioned' => (clone $mine)->where('attached_slugs', 'like', '%"'.$slug.'"%')->get(),
        ]);
    }
}
