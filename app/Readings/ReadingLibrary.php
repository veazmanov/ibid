<?php

namespace App\Readings;

use Illuminate\Support\Collection;

class ReadingLibrary
{
    /** @var Collection<string, Reading>|null */
    private ?Collection $readings = null;

    /** @var array<string, mixed>|null the decoded readings.json */
    private ?array $data = null;

    public function __construct(private readonly string $path, private readonly string $textsPath) {}

    /** @return Collection<string, Reading> keyed by slug, in syllabus order */
    public function all(): Collection
    {
        return $this->readings ??= collect($this->data()['readings'])
            ->mapWithKeys(fn (array $r) => [$r['slug'] => new Reading(
                slug: $r['slug'],
                course: $r['course'],
                week: $r['week'],
                weekTitle: $r['week_title'],
                author: $r['author'],
                title: $r['title'],
                year: (string) $r['year'],
                apa: $r['apa'],
                note: $r['note'] ?? null,
                path: ($r['file'] ?? null) ? $this->textsPath.'/'.$r['file'] : null,
                hidden: (bool) ($r['hidden'] ?? false),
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
        return collect($this->data()['courses'] ?? [])
            ->mapWithKeys(fn (array $c) => [$c['slug'] => [
                'title' => $c['title'],
                'name' => $c['name'] ?? $c['title'],
                'url' => $c['url'] ?? null,
                'restricted' => (bool) ($c['restricted'] ?? false),
                'hidden' => (bool) ($c['hidden'] ?? false),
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
     * Readings this person can attach to a thread: transcribed, in a
     * collection they can use, not hidden, and not the main reading.
     *
     * @return list<array{slug: string, label: string, title: string, collection: string}>
     */
    public function attachable(\App\Models\User $user, ?string $except = null): array
    {
        $courses = $this->courses();

        return $this->all()
            ->filter(fn (Reading $r) => $r->slug !== $except && $r->isAvailable() && ! $r->hidden
                && ($course = $courses->get($r->course)) && $user->canSeeCourse($course, $r->course) && $user->canReadCourse($course, $r->course))
            ->map(fn (Reading $r) => [
                'slug' => $r->slug,
                'label' => "{$r->author} ({$r->year})",
                'title' => $r->title,
                'collection' => $courses->get($r->course)['title'],
            ])
            ->values()->all();
    }

    public function find(string $slug): ?Reading
    {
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
        return $this->all()
            ->reject(fn (Reading $r) => $r->hidden || ($course !== null && $r->course !== $course))
            ->groupBy(fn (Reading $r) => $r->week, preserveKeys: true);
    }
}
