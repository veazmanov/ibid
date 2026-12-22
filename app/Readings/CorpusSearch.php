<?php

namespace App\Readings;

use App\Models\User;
use App\Models\UserText;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Retrieval over the library: a full-text index (SQLite FTS5, ranked by
 * BM25) of every transcribed reading and every reader's own text, one row
 * per page, so a passage found comes with the page it can be cited by.
 * Ibid searches it with the `search_readings` tool for what other readings
 * say, beyond the ones in its context. A search only returns readings the
 * person may use, the way attaching does: the library's collections open
 * to them, and their own texts, never anyone else's.
 *
 * The index lives in its own SQLite file (the "corpus" connection). Each
 * text is indexed on its own, with the version of its file, and indexed
 * again only when that changes, so an upload doesn't rebuild the rest.
 */
class CorpusSearch
{
    /** Most pages returned by one search. */
    public const MAX_PASSAGES = 6;

    /** Most characters of one page given to the model. */
    public const MAX_PAGE_CHARS = 5_000;

    private bool $fresh = false;

    /** @var Collection<string, Reading>|null the library's part of indexable() */
    private ?Collection $indexable = null;

    public function __construct(private readonly ReadingLibrary $library) {}

    /** The tool Ibid may call in a chat about a reading. */
    public static function tool(): array
    {
        return [
            'name' => 'search_readings',
            'description' => 'Search the other readings in the library, and the student\'s own uploaded texts (not the ones you already have in full), for passages on a topic, by keyword. Returns whole pages, best match first, each with its reading\'s slug, author and page label, so you can quote and cite them. Use it when the student asks what other authors or other readings say, or how this text relates to them. Never for what the readings you have in full say. Use the words an author would use: a term ("inference to the best explanation"), a name ("Hempel") or a few distinctive words. Put a phrase in double quotes to match it exactly.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Keywords to look for; "quoted phrases" match exactly.'],
                ],
                'required' => ['query'],
            ],
        ];
    }

    /**
     * The pages that best match the query, from the readings this person may
     * use, leaving out those named in $except (already in the context).
     *
     * @param  list<string>  $except  slugs
     * @return list<array{reading: Reading, page: string, text: string}>
     */
    public function search(User $user, string $query, array $except = [], int $limit = self::MAX_PASSAGES): array
    {
        $match = self::matchExpression($query);
        $readable = $this->indexable($user)
            ->filter(fn (Reading $r) => ! in_array($r->slug, $except, true) && $this->library->courseFor($user, $r) !== null);
        if ($match === '' || $readable->isEmpty()) {
            return [];
        }
        $this->ensureFresh();

        return $this->db()->table('pages')
            ->select('slug', 'page', 'text')
            ->whereRaw('pages MATCH ?', [$match])
            ->whereIn('slug', $readable->keys()->all())
            ->orderByRaw('bm25(pages)')
            ->limit($limit)
            ->get()
            ->map(fn (object $row) => [
                'reading' => $readable->get($row->slug),
                'page' => $row->page,
                'text' => mb_strimwidth($row->text, 0, self::MAX_PAGE_CHARS, ' […]'),
            ])
            ->all();
    }

    /** The search results as the tool gives them to the model. */
    public static function forPrompt(array $passages): string
    {
        if ($passages === []) {
            return 'No passages found in the other readings. Try other words, or say that the library does not settle it.';
        }

        return collect($passages)->map(fn (array $p) => sprintf(
            "<passage reading=\"%s\" author=\"%s\" year=\"%s\" page=\"%s\">\n<reference>%s</reference>\n%s\n</passage>",
            $p['reading']->slug, $p['reading']->author, $p['reading']->year, $p['page'], $p['reading']->bibliography(), $p['text'],
        ))->implode("\n");
    }

    /**
     * Turns what the model asked for into an FTS5 query: each word or
     * "quoted phrase" as a literal string (so punctuation can't break the
     * syntax), any of them matching, BM25 ranking pages with more of them first.
     */
    public static function matchExpression(string $query): string
    {
        return collect(Reading::searchTerms(mb_substr($query, 0, 300)))
            ->map(fn (string $term) => trim(preg_replace('/[^\p{L}\p{N}\'’\-]+/u', ' ', $term)))
            ->filter(fn (string $term) => $term !== '')
            ->unique()
            ->take(12)
            ->map(fn (string $term) => '"'.str_replace('"', '', $term).'"')
            ->implode(' OR ');
    }

    /**
     * Brings the index up to date: texts added or changed since they were
     * indexed are indexed (again), texts removed are taken out. Returns the
     * number of pages indexed.
     */
    public function ensureFresh(bool $force = false): int
    {
        if ($this->fresh && ! $force) {
            return 0;
        }
        $db = $this->db();
        $db->statement("CREATE VIRTUAL TABLE IF NOT EXISTS pages USING fts5(slug UNINDEXED, page UNINDEXED, text, tokenize = 'porter unicode61 remove_diacritics 2')");
        $db->statement('CREATE TABLE IF NOT EXISTS indexed (slug TEXT PRIMARY KEY, version TEXT NOT NULL)');

        $texts = $this->indexable();
        $wanted = $texts->map(fn (Reading $r) => $r->textVersion());
        $have = $force ? collect() : $db->table('indexed')->pluck('version', 'slug');
        $stale = $force ? $db->table('indexed')->pluck('slug') : $have->filter(fn (string $version, string $slug) => $wanted->get($slug) !== $version)->keys();
        $missing = $wanted->filter(fn (string $version, string $slug) => $have->get($slug) !== $version);

        $indexed = 0;
        if ($stale->isNotEmpty() || $missing->isNotEmpty()) {
            $db->transaction(function () use ($db, $texts, $stale, $missing, &$indexed) {
                foreach ($stale->chunk(500) as $slugs) {
                    $db->table('pages')->whereIn('slug', $slugs->values()->all())->delete();
                    $db->table('indexed')->whereIn('slug', $slugs->values()->all())->delete();
                }
                foreach ($missing->keys() as $slug) {
                    $rows = collect($texts->get($slug)->pages())->map(fn (string $text, int|string $page) => ['slug' => $slug, 'page' => (string) $page, 'text' => $text]);
                    foreach ($rows->chunk(200) as $chunk) {
                        $db->table('pages')->insert($chunk->values()->all());
                    }
                    $db->table('indexed')->insert(['slug' => $slug, 'version' => $missing->get($slug)]);
                    $indexed += $rows->count();
                }
            });
        }
        $this->fresh = true;

        return $indexed;
    }

    /**
     * The texts in the index, keyed by slug: every library reading with a
     * transcription that is listed (not superseded), and readers' own texts:
     * all of them, or with $owner only theirs.
     *
     * @return Collection<string, Reading>
     */
    private function indexable(?User $owner = null): Collection
    {
        if ($this->indexable === null) {
            $this->indexable = $this->library->all()->filter(fn (Reading $r) => $r->isAvailable() && ! $r->hidden);
        }
        $own = UserText::query()->when($owner, fn ($q) => $q->where('user_id', $owner->id))->get()
            ->map(fn (UserText $t) => $t->toReading())
            ->filter(fn (Reading $r) => $r->isAvailable())
            ->keyBy('slug');

        return $this->indexable->merge($own);
    }

    private function db(): Connection
    {
        $file = config('database.connections.corpus.database');
        if ($file !== ':memory:' && ! is_file($file)) {
            touch($file);
        }

        return DB::connection('corpus');
    }
}
