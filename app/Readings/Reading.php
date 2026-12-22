<?php

namespace App\Readings;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * One reading from the course list: its reference (shown in Chicago 17, notes and
 * bibliography) and, if we have it,
 * the page-numbered transcription in resources/readings/texts/<slug>.txt (private repository).
 *
 * A transcription is plain text split by marker lines such as
 * "=== p. 685 ===" (printed page) or "=== ms. p. 3 ===" (manuscript page).
 */
class Reading
{
    /** @var array<string, string>|null page label => text */
    private ?array $pages = null;

    public function __construct(
        public readonly string $slug,
        public readonly int $week,
        public readonly string $weekTitle,
        public readonly string $author,
        public readonly string $title,
        public readonly string $year,
        public readonly string $apa,
        public readonly ?string $note,
        private readonly ?string $path,
        public readonly bool $hidden = false,
        public readonly string $course = '',
        /** Every collection it is listed in, its own first: [['course' => ..., 'week' => ..., 'week_title' => ...]]. */
        public readonly array $listings = [],
        public readonly ?Reference $reference = null,
        /** Out of copyright, its translation too: every reader may open the transcription. */
        public readonly bool $publicDomain = false,
        /** Its sections as listed by hand, for texts whose headings can't be read reliably: [[number, title, page label]]. */
        public readonly array $listedSections = [],
    ) {}

    /** @var list<array>|null */
    private ?array $sections = null;

    /** @return list<array{name: string, title: string, level: int, from: int, to: int}> see Sections; empty when it has none we can tell */
    public function sections(): array
    {
        return $this->sections ??= Sections::of($this->pages(), $this->listedSections);
    }

    /**
     * Whether this person may open the whole transcription: everyone for a
     * public-domain work, else only admins (the rest is copyrighted). Never
     * here for a reader's own text, which has its own page.
     */
    public function transcriptionOpenTo(?User $user): bool
    {
        return $user !== null && $this->isAvailable() && ! str_starts_with($this->slug, 'own-')
            && ($this->publicDomain || $user->isAdmin());
    }

    /** The reference in a citation style (Chicago 17 bibliography by default), as HTML with italics. */
    public function referenceHtml(string $style = Reference::CHICAGO): string
    {
        $text = $this->reference ? $this->reference->format($style) : $this->apa;

        return preg_replace('/\*(.+?)\*/', '<em>$1</em>', e($text));
    }

    /** @return list<string> the collections this reading is listed in */
    public function courses(): array
    {
        return array_values(array_unique([$this->course, ...array_column($this->listings, 'course')]));
    }

    /** The same reading as listed in another collection, with that collection's week. */
    public function asListedIn(array $listing): self
    {
        return new self($this->slug, (int) $listing['week'], $listing['week_title'], $this->author, $this->title, $this->year,
            $this->apa, $this->note, $this->path, $this->hidden, $listing['course'], $this->listings, $this->reference, $this->publicDomain, $this->listedSections);
    }

    /** The APA 7 reference as HTML (kept for the model's prompt; readers see Chicago). */
    public function apaHtml(): string
    {
        return $this->referenceHtml(Reference::APA);
    }

    /** The Chicago bibliography entry as plain text (no italics marks). */
    public function bibliography(): string
    {
        return str_replace('*', '', $this->reference ? $this->reference->chicago() : $this->apa);
    }

    /**
     * The Chicago short note, for every note after the first: surname(s),
     * short title and, if given, the page: Taschetto, “Rewriting the Quantum
     * ‘Revolution,’” 75. As HTML with italics.
     */
    public function shortHtml(?string $page = null): string
    {
        $text = $this->reference ? $this->reference->short($page) : Reference::shortFrom($this->author, $this->title, false, $page);

        return preg_replace('/\*(.+?)\*/', '<em>$1</em>', e($text));
    }

    /** The reference as plain text, folded for searching: no italics marks, no accents, lower case. */
    public function referenceForSearch(): string
    {
        return self::fold(str_replace('*', '', $this->apa));
    }

    /** Whether every search term is in the reference (not the text). */
    public function referenceMatches(array $terms): bool
    {
        $ref = $this->referenceForSearch();

        return collect($terms)->every(fn (string $t) => str_contains($ref, self::fold($t)));
    }

    /** Words to look for, all of which must match; "quoted phrases" are kept whole. */
    public static function searchTerms(string $query): array
    {
        preg_match_all('/"([^"]+)"|(\S+)/u', $query, $m, PREG_SET_ORDER);

        return array_values(array_filter(array_map(
            fn ($x) => trim($x[1] !== '' ? $x[1] : ($x[2] ?? '')),
            $m
        ), fn ($t) => $t !== ''));
    }

    private static function fold(string $text): string
    {
        return mb_strtolower(Str::ascii(preg_replace('/\s+/u', ' ', $text)));
    }

    public function isAvailable(): bool
    {
        return $this->path !== null && is_file($this->path);
    }

    /** Changes whenever the transcription file does (its path, size and time), so an index of it can tell it is stale. */
    public function textVersion(): ?string
    {
        return $this->isAvailable() ? $this->path.':'.filesize($this->path).':'.filemtime($this->path) : null;
    }

    /** @return array<string, string> e.g. ['p. 685' => '...'] */
    public function pages(): array
    {
        if ($this->pages !== null) {
            return $this->pages;
        }

        if (! $this->isAvailable()) {
            return $this->pages = [];
        }

        $parts = preg_split('/^=== (.+?) ===$/m', file_get_contents($this->path), -1, PREG_SPLIT_DELIM_CAPTURE);
        $pages = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $pages[trim($parts[$i])] = trim($parts[$i + 1] ?? '');
        }

        return $this->pages = $pages;
    }

    public function pageRange(): string
    {
        $labels = array_keys($this->pages());
        if ($labels === []) {
            return '';
        }

        return $labels[0].'–'.preg_replace('/^((ms\. )?p\. |§ )/u', '', end($labels));
    }

    /** The text as it is given to the model, one tag per page: all of it, or the part picked (see Excerpt). */
    public function forPrompt(?array $excerpt = null): string
    {
        $out = '';
        foreach (Excerpt::pages($this, $excerpt) as $label => $text) {
            $out .= "<page label=\"{$label}\">\n{$text}\n</page>\n";
        }

        return $out;
    }
}
