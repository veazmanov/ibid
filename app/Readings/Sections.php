<?php

namespace App\Readings;

/**
 * A reading's sections, found from the headings in its transcription:
 * "Section IV. Sceptical Doubts…" and "Part I" (Hume), "4.1.2 Compression…",
 * or "II. STUDYING DRY LAND…". Each covers whole pages (or numbered
 * paragraphs), so where a section starts mid-page, that page belongs to
 * both. Texts without such headings have none, and are split by page only.
 */
class Sections
{
    private const ROMAN = '[IVXLC]+';

    /**
     * @param  array<string, string>  $pages  label => text
     * @param  list<array{0: string, 1: string, 2: string}>  $listed  [number, title, page label] from readings.json, where the headings can't be read reliably
     * @return list<array{name: string, title: string, level: int, from: int, to: int}> from and to are page indexes
     */
    public static function of(array $pages, array $listed = []): array
    {
        // One heading doesn't divide a text.
        $heads = collect([self::listed($pages, $listed), self::named($pages), self::decimal($pages), self::roman($pages)])
            ->first(fn ($h) => count($h) >= 2, []);
        $out = [];
        foreach ($heads as $i => $h) {
            $to = count($pages) - 1;
            foreach (array_slice($heads, $i + 1) as $next) {
                if ($next['level'] <= $h['level']) {
                    $to = max($h['page'], $next['opens'] ? $next['page'] - 1 : $next['page']);
                    break;
                }
            }
            $name = $h['name'];
            if ($h['level'] > 1) {
                // "Section IV, Part I": the part alone would be ambiguous. Decimal numbers already say it.
                $parent = collect(array_slice($heads, 0, $i))->last(fn ($p) => $p['level'] < $h['level']);
                $name = $parent && ! preg_match('/\d\.\d/', $name) ? $parent['name'].', '.$name : $name;
            }
            $out[] = ['name' => $name, 'title' => $h['title'], 'level' => $h['level'], 'from' => $h['page'], 'to' => $to];
        }

        return $out;
    }

    private static function listed(array $pages, array $listed): array
    {
        $at = array_flip(array_keys($pages));

        return collect($listed)->filter(fn ($s) => isset($at[$s[2]]))
            ->map(fn ($s) => ['name' => $s[0], 'title' => $s[1], 'level' => 1 + (preg_match('/^\d+(\.\d+)+$/', $s[0]) ? substr_count($s[0], '.') : 0), 'page' => $at[$s[2]], 'opens' => false])
            ->values()->all();
    }

    /** "Section IV. Title", "PART II", "Chapter 3: Title". */
    private static function named(array $pages): array
    {
        $found = [];
        foreach (self::lines($pages) as [$page, $line, $opens, $after]) {
            if (! preg_match('/^(Section|Part|Book|Chapter|Essay)\s+('.self::ROMAN.'|\d{1,2})(?:[.:]\s+(\S.*)|[.:]?)$/i', $line, $m)
                || ! preg_match('/^\p{Lu}/u', $line) || mb_strlen($line) > 140) {
                continue;
            }
            $title = $m[3] ?? '';
            // The title may stand on the next line, in capitals.
            if ($title === '' && $after !== '' && $after === mb_strtoupper($after) && preg_match('/\p{Lu}{3}/u', $after)
                && ! preg_match('/^(SECTION|PART|BOOK|CHAPTER|ESSAY)\b/', $after)) {
                $title = Reference::headline(mb_strtolower($after));
            }
            $found[] = ['kind' => ucfirst(strtolower($m[1])), 'name' => ucfirst(strtolower($m[1])).' '.strtoupper($m[2]), 'title' => rtrim($title, ' .,'), 'page' => $page, 'opens' => $opens];
        }
        // Parts divide sections or chapters, where a text has those; else they are its main divisions.
        $nested = collect($found)->contains(fn ($h) => $h['kind'] !== 'Part');

        return array_map(fn ($h) => $h + ['level' => $nested && $h['kind'] === 'Part' ? 2 : 1], $found);
    }

    /** "4.1 Title", "4.1.2 Title", all under one chapter number, each once and in order. */
    private static function decimal(array $pages): array
    {
        $found = [];
        $last = null;
        foreach (self::lines($pages) as [$page, $line, $opens]) {
            if (! preg_match('/^(\d{1,2}(?:\.\d{1,2}){1,2})\.?\s+(\p{Lu}.{2,90})$/u', $line, $m) || preg_match('/[.;]$/', $line)
                || ($last !== null && (version_compare($m[1], $last, '<=') || strtok($m[1], '.') !== strtok($last, '.')))) {
                continue;
            }
            // A number skipped is a heading missed: the section before it would run on too far. Better none.
            if ($last !== null && ! self::follows($last, $m[1])) {
                return [];
            }
            $last = $m[1];
            $found[] = ['name' => $m[1], 'title' => self::title($m[2]), 'level' => substr_count($m[1], '.'), 'page' => $page, 'opens' => $opens];
        }

        return $found;
    }

    /** Whether heading $b comes right after $a: 4.1 then 4.2 or 4.1.1; 4.1.3 then 4.1.4 or 4.2. */
    private static function follows(string $a, string $b): bool
    {
        $a = explode('.', $a);
        $b = explode('.', $b);
        $last = (int) array_pop($b);
        if (count($b) === count($a)) {
            return $b === $a && $last === 1;
        }
        $same = array_slice($a, 0, count($b));

        return $same === $b && $last === (int) ($a[count($b)] ?? 0) + 1;
    }

    /** "I. Title", "II. Title"…: at least three, in unbroken order from I. */
    private static function roman(array $pages): array
    {
        $numerals = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV'];
        $found = [];
        foreach (self::lines($pages) as [$page, $line, $opens]) {
            $want = $numerals[count($found)] ?? null;
            if ($want && preg_match('/^'.$want.'\.\s+(\p{Lu}.{3,90})$/u', $line, $m) && ! preg_match('/[.,;]$/', $line)) {
                $found[] = ['name' => 'Section '.$want, 'title' => self::title($m[1]), 'level' => 1, 'page' => $page, 'opens' => $opens];
            }
        }

        return count($found) >= 3 ? $found : [];
    }

    /** A heading in capitals, in headline style. */
    private static function title(string $title): string
    {
        // "Th e": a ligature the PDF split.
        $title = preg_replace('/\bTh e\b/u', 'The', rtrim($title, ' ,'));

        return $title === mb_strtoupper($title) ? Reference::headline(mb_strtolower($title)) : $title;
    }

    /**
     * Every line: its page, itself, whether only headings come before it on
     * the page, and the next line that isn't blank.
     *
     * @return list<array{0: int, 1: string, 2: bool, 3: string}>
     */
    private static function lines(array $pages): array
    {
        $out = [];
        foreach (array_values($pages) as $page => $text) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
            $opens = true;
            foreach ($lines as $i => $line) {
                $out[] = [$page, $line, $opens, $lines[$i + 1] ?? ''];
                $opens = $opens && (bool) preg_match('/^(Section|Part|Book|Chapter|Essay)\s+('.self::ROMAN.'|\d{1,2})\b/i', $line);
            }
        }

        return $out;
    }
}
