<?php

namespace App\Readings;

use App\Models\User;
use App\Models\UserText;
use Illuminate\Support\Collection;

class ReadingLibrary
{
    /** @var Collection<string, Reading>|null */
    private ?Collection $readings = null;

    /** @var Collection<string, array<string, mixed>>|null */
    private ?Collection $courses = null;

    /** @var array<string, mixed>|null the decoded readings.json */
    private ?array $data = null;

    public function __construct(private readonly string $path, private readonly string $textsPath) {}

    /** @return Collection<string, Reading> keyed by slug, in syllabus order */
    public function all(): Collection
    {
        // Public-domain texts from Plain Old Text, for collections that list them ("catalogue").
        $withCatalogue = array_filter($this->data()['courses'] ?? [], fn ($c) => ! empty($c['catalogue']));
        $catalogue = $withCatalogue ? Catalogue::make()->readings($withCatalogue) : [];
        $own = array_column($this->data()['readings'], 'slug');
        $catalogue = array_filter($catalogue, fn ($r) => ! in_array($r['slug'], $own, true));

        return $this->readings ??= collect([...$this->data()['readings'], ...$catalogue])
            ->mapWithKeys(fn (array $r) => [$r['slug'] => new Reading(
                slug: $r['slug'],
                course: $r['course'],
                week: $r['week'],
                weekTitle: $r['week_title'],
                author: $r['author'],
                title: $r['title'],
                year: (string) $r['year'],
                apa: isset($r['ref']) ? (new Reference($r['ref']))->apa() : $r['apa'],
                note: $r['note'] ?? null,
                path: $r['path'] ?? (($r['file'] ?? null) ? $this->textsPath.'/'.$r['file'] : null),
                hidden: (bool) ($r['hidden'] ?? false),
                // "also": further collections it is listed in, each with its own week.
                reference: isset($r['ref']) ? new Reference($r['ref']) : null,
                listedSections: $r['sections'] ?? [],
                publicDomain: (bool) ($r['public_domain'] ?? false),
                listings: [['course' => $r['course'], 'week' => $r['week'], 'week_title' => $r['week_title']], ...($r['also'] ?? [])],
            )]);
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return $this->data ??= json_decode(file_get_contents($this->path.'/readings.json'), true);
    }

    /**
     * The courses in order, each with its listed readings grouped by week:
     * [slug => ['title' => 'POS II', 'name' => ..., 'url' => ..., 'weeks' => [week => [slug => Reading]]]].
     * A course with no listed readings is left out.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function courses(): Collection
    {
        return $this->courses ??= collect($this->data()['courses'] ?? [])
            ->mapWithKeys(fn (array $c) => [$c['slug'] => [
                'title' => $c['title'],
                'name' => $c['name'] ?? $c['title'],
                'url' => $c['url'] ?? null,
                'restricted' => (bool) ($c['restricted'] ?? false),
                'hidden' => (bool) ($c['hidden'] ?? false),
                // "private": its readings belong to the Private collection of
                // whoever can use it (with their own uploads), not a card of its own.
                'private' => (bool) ($c['private'] ?? false),
                // "flat": one list, no week headings (an essay's sources).
                // Public-domain works have no weeks either.
                'flat' => (bool) ($c['flat'] ?? false) || ! empty($c['catalogue']),
                // Public-domain texts from Plain Old Text: grouped by work, not week.
                'catalogue' => ! empty($c['catalogue']),
                'intro' => $c['intro'] ?? null,
                'weeks' => $this->byWeek($c['slug']),
            ]])
            ->filter(fn (array $c) => $c['weeks']->isNotEmpty());
    }

    /**
     * Greeting quotes from quotes.json in the texts folder (private, like
     * the texts). Quotes from readings that are unknown or have no text
     * are left out.
     *
     * @return Collection<int, Quote>
     */
    public function quotes(): Collection
    {
        $file = $this->textsPath.'/quotes.json';
        if (! is_file($file)) {
            return collect();
        }

        return collect(json_decode(file_get_contents($file), true)['quotes'] ?? [])
            ->map(function (array $q) {
                // A saying from no reading (an adage): shown with its name and note.
                if (! isset($q['reading'])) {
                    return isset($q['name'])
                        ? new Quote(null, null, $q['quote'], null, $q['name'], (bool) ($q['home'] ?? false), $q['note'] ?? null)
                        : null;
                }
                $reading = $this->find($q['reading']);

                return $reading?->isAvailable()
                    ? new Quote($reading, $q['page'], $q['quote'], $q['source'] ?? null, $q['name'] ?? null, (bool) ($q['home'] ?? false), $q['note'] ?? null)
                    : null;
            })
            ->filter()
            ->values();
    }

    /**
     * The demo conversations for the landing page, one JSON file each in resources/demos.
     *
     * @return Collection<string, array> keyed by file name
     */
    public function demos(): Collection
    {
        return collect(glob(resource_path('demos/*.json')) ?: [])
            ->mapWithKeys(fn (string $file) => [basename($file, '.json') => json_decode(file_get_contents($file), true)])
            ->filter(fn ($demo) => is_array($demo) && ! empty($demo['messages']));
    }

    /**
     * Readings this person can attach to a chat: transcribed, in a
     * collection they can use, not hidden, and not the main reading.
     *
     * @return list<array{slug: string, label: string, title: string, collection: string}>
     */
    public function attachable(User $user, string|array|null $except = null): array
    {
        $courses = $this->courses();
        $except = (array) $except;

        return $this->all()
            ->filter(fn (Reading $r) => ! in_array($r->slug, $except, true) && $r->isAvailable() && ! $r->hidden)
            ->map(fn (Reading $r) => ($slug = $this->courseFor($user, $r)) ? [
                'slug' => $r->slug,
                'label' => "{$r->author} ({$r->year})",
                'title' => $r->title,
                'collection' => $courses->get($slug)['private'] ? 'Private' : $courses->get($slug)['title'],
            ] : null)
            ->filter()
            ->concat($user->texts()->latest('id')->get()
                ->reject(fn ($t) => in_array($t->slug(), $except, true))
                ->map(fn ($t) => ['slug' => $t->slug(), 'label' => "{$t->author} (".($t->year ?: 'n.d.').')', 'title' => $t->title, 'collection' => 'Private']))
            ->values()->all();
    }

    /**
     * Whether a reading and those attached to it fit in one request, with
     * room left for the chat: every model offered reads up to a million
     * tokens, and the texts may take at most about half of that.
     */
    public static function fitTogether(Reading ...$readings): bool
    {
        return array_sum(array_map(fn (Reading $r) => mb_strlen($r->forPrompt()), $readings)) <= self::MAX_TEXT_CHARS;
    }

    /** About 500,000 tokens of text, at roughly four characters a token. */
    public const MAX_TEXT_CHARS = 2_000_000;

    /**
     * The library readings in this person's Private collection: those of
     * private collections they can use.
     *
     * @return Collection<int, Reading>
     */
    public function privateReadings(User $user): Collection
    {
        return $this->courses()
            ->filter(fn (array $c, string $slug) => $c['private'] && $user->canReadCourse($c, $slug))
            ->flatMap(fn (array $c) => $c['weeks']->flatten(1))
            ->unique('slug')->values();
    }

    public function find(string $slug): ?Reading
    {
        // A reader's own upload. Who may use it is checked by courseFor().
        if (($id = UserText::idFromSlug($slug)) !== null) {
            return UserText::find($id)?->toReading();
        }

        return $this->all()->get($slug);
    }

    /**
     * The readings to list, grouped by week. Hidden readings (superseded
     * versions) are left out but still found by slug, so old discussions of
     * them still open.
     *
     * @return Collection<int, Collection<string, Reading>>
     */
    public function byWeek(?string $course = null): Collection
    {
        $listed = $course === null
            ? $this->all()
            : $this->all()->map(function (Reading $r) use ($course) {
                $listing = collect($r->listings)->firstWhere('course', $course);

                return $listing ? $r->asListedIn($listing) : null;
            })->filter();

        // A collection with "order": "year" (an essay's sources) lists each week oldest first.
        $byYear = $course !== null && (collect($this->data()['courses'] ?? [])->firstWhere('slug', $course)['order'] ?? null) === 'year';

        return $listed
            ->reject(fn (Reading $r) => $r->hidden)
            ->sortBy($byYear ? [fn ($a, $b) => [$a->week, (int) $a->year] <=> [$b->week, (int) $b->year]] : fn (Reading $r) => $r->week)
            ->groupBy(fn (Reading $r) => $r->week, preserveKeys: true);
    }

    /**
     * The collection to show this reading under for this person: its own if
     * they can use it, else the first other collection it is listed in that
     * they can. Null when none lets them read it. Access is granted by any.
     */
    public function visibleTo(User $user, Reading $reading): bool
    {
        if (str_starts_with($reading->course, 'own:')) {
            return $reading->course === 'own:'.$user->id;
        }
        $courses = $this->courses();

        return collect($reading->courses())->contains(fn (string $slug) => ($c = $courses->get($slug)) && $user->canSeeCourse($c, $slug));
    }

    /** As courseFor(), but answering 404 when no collection of it is visible, and 403 when one is but none can be read. */
    public function courseOrAbort(User $user, Reading $reading): string
    {
        $slug = $this->courseFor($user, $reading);
        if ($slug === null) {
            abort($this->visibleTo($user, $reading) ? 403 : 404, 'Unavailable.');
        }

        return $slug;
    }

    public function courseFor(User $user, Reading $reading): ?string
    {
        if (str_starts_with($reading->course, 'own:')) {
            return $reading->course === 'own:'.$user->id ? $reading->course : null;
        }
        $courses = $this->courses();
        foreach ($reading->courses() as $slug) {
            $course = $courses->get($slug);
            if ($course && $user->canSeeCourse($course, $slug) && $user->canReadCourse($course, $slug)) {
                return $slug;
            }
        }

        return null;
    }
}
