<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Readings\CourseAccess;
use App\Readings\ReadingLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The admin's page for who may use which collection. */
class AccessController extends Controller
{
    public function edit(Request $request, ReadingLibrary $library, CourseAccess $access): View
    {
        abort_unless($request->user()->isAdmin(), 404);
        $courses = $library->courses();
        $readers = $access->readers();

        // Everyone approved, plus addresses given access before they signed up.
        $people = User::whereNotNull('approved_at')->pluck('email')->map(fn ($e) => strtolower($e))
            ->merge(collect($readers)->flatten())
            ->unique()->sort()->values();

        return view('admin.access', [
            'courses' => $courses,
            'modes' => $courses->map(fn ($c, $slug) => $access->mode($slug, $c)),
            'readers' => $readers,
            'people' => $people,
            'signedUp' => User::pluck('email')->map(fn ($e) => strtolower($e))->flip(),
        ]);
    }

    public function update(Request $request, ReadingLibrary $library, CourseAccess $access): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 404);
        $slugs = $library->courses()->keys()->all();
        $input = $request->validate([
            'modes' => ['array'],
            'modes.*' => [Rule::in(array_keys(CourseAccess::MODES))],
            'readers' => ['array'],
            'readers.*' => ['array'],
            'readers.*.*' => ['email'],
            'new_email' => ['nullable', 'email'],
            'new_courses' => ['array'],
            'new_courses.*' => [Rule::in($slugs)],
        ]);

        $readers = collect($input['readers'] ?? [])->only($slugs)->map(fn ($emails) => array_values($emails))->all();
        if (! empty($input['new_email'])) {
            foreach ($input['new_courses'] ?? [] as $slug) {
                $readers[$slug][] = strtolower($input['new_email']);
            }
        }
        $access->save(collect($input['modes'] ?? [])->only($slugs)->all(), $readers);

        return redirect()->route('access.edit')->with('status', 'Saved.');
    }
}
