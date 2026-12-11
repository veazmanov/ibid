<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use App\Readings\Reading;
use App\Readings\ReadingLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Each reader's own reading lists, made from the readings they can use. */
class ReadingListController extends Controller
{
    public function index(Request $request): View
    {
        return view('lists.index', ['lists' => $request->user()->readingLists()->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->readingLists()->count() >= ReadingList::MAX_LISTS) {
            throw ValidationException::withMessages(['name' => 'You can keep up to '.ReadingList::MAX_LISTS.' reading lists.']);
        }
        $list = $user->readingLists()->create($request->validate(['name' => ['required', 'string', 'max:100']]) + ['slugs' => []]);

        return redirect()->route('lists.show', $list);
    }

    public function show(Request $request, ReadingList $list, ReadingLibrary $library): View
    {
        $user = $this->own($request, $list)->user;
        $readings = collect($list->slugs())->map(fn ($slug) => $library->find($slug))
            ->filter(fn (?Reading $r) => $r && $library->courseFor($user, $r))->values();
        $in = $readings->pluck('slug')->all();

        return view('lists.show', [
            'list' => $list,
            'readings' => $readings,
            'addable' => collect($library->attachable($user))->reject(fn ($a) => in_array($a['slug'], $in, true))->values(),
        ]);
    }

    public function update(Request $request, ReadingList $list): RedirectResponse
    {
        $this->own($request, $list)->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return back();
    }

    public function destroy(Request $request, ReadingList $list): RedirectResponse
    {
        $this->own($request, $list)->delete();

        return redirect()->route('lists.index')->with('status', 'List deleted.');
    }

    public function add(Request $request, ReadingList $list, ReadingLibrary $library): RedirectResponse
    {
        $this->own($request, $list);
        $slug = $request->validate(['reading' => ['required', Rule::in(array_column($library->attachable($request->user()), 'slug'))]])['reading'];
        $slugs = $list->slugs();
        if (count($slugs) >= ReadingList::MAX_READINGS) {
            throw ValidationException::withMessages(['reading' => 'A list holds up to '.ReadingList::MAX_READINGS.' readings.']);
        }
        if (! in_array($slug, $slugs, true)) {
            $list->update(['slugs' => [...$slugs, $slug]]);
        }

        return back();
    }

    public function remove(Request $request, ReadingList $list, string $slug): RedirectResponse
    {
        $this->own($request, $list)->update(['slugs' => array_values(array_diff($list->slugs(), [$slug]))]);

        return back();
    }

    private function own(Request $request, ReadingList $list): ReadingList
    {
        abort_unless($list->user_id === $request->user()->id, 404);

        return $list;
    }
}
