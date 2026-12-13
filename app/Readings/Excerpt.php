<?php

namespace App\Readings;

/**
 * The part of a reading a chat is about: one or more stretches of its pages
 * (or numbered paragraphs), as the reader picked them: a section, several,
 * or from one page to another. Stored as pairs of labels,
 * [["§ 20", "§ 33"], ["§ 48", "§ 61"]]; the page sends pairs of indexes,
 * "19-32,47-60".
 */
class Excerpt
{
    /** The most stretches one chat can pick. */
    public const MAX = 30;

    /**
     * What the page sent, as pairs of labels, in the text's order. Null for
     * the whole text (nothing picked, or everything). False when it isn't valid.
     */
    public static function parse(Reading $reading, ?string $picked): array|null|false
    {
        $picked = trim((string) $picked);
        if ($picked === '') {
            return null;
        }
        $labels = array_keys($reading->pages());
        $ranges = [];
        foreach (explode(',', $picked) as $pair) {
            if (! preg_match('/^(\d{1,5})-(\d{1,5})$/', $pair, $m) || (int) $m[1] > (int) $m[2] || ! isset($labels[(int) $m[2]])) {
                return false;
            }
            $ranges[$pair] = [(int) $m[1], (int) $m[2]];
        }
        // One that lies inside another adds nothing.
        $ranges = array_values(array_filter($ranges, fn ($r) => ! collect($ranges)->contains(fn ($o) => $o !== $r && $o[0] <= $r[0] && $r[1] <= $o[1])));
        sort($ranges);
        if (count($ranges) > self::MAX) {
            return false;
        }
        if (count(self::indexes($ranges)) === count($labels)) {
            return null;
        }

        return array_map(fn ($r) => [$labels[$r[0]], $labels[$r[1]]], $ranges);
    }

    /**
     * The stretches as pairs of page indexes; labels no longer in the text
     * (it was edited since) are left out.
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function ranges(Reading $reading, ?array $excerpt): array
    {
        $at = array_flip(array_keys($reading->pages()));

        return array_values(array_filter(array_map(
            fn ($r) => isset($at[$r[0]], $at[$r[1]]) && $at[$r[0]] <= $at[$r[1]] ? [$at[$r[0]], $at[$r[1]]] : null,
            $excerpt ?? [],
        )));
    }

    /** @return array<string, string> the pages in the excerpt, each once, in order; all of them when there is none */
    public static function pages(Reading $reading, ?array $excerpt): array
    {
        $pages = $reading->pages();
        if (! $excerpt) {
            return $pages;
        }
        $labels = array_keys($pages);
        $keep = array_map(fn ($i) => $labels[$i], self::indexes(self::ranges($reading, $excerpt)));
        if ($keep === []) {
            throw new \RuntimeException('The part of the text you picked is no longer there. Pick it again.');
        }

        return array_intersect_key($pages, array_flip($keep));
    }

    /** "Section IV; Section VII, Part II; § 20–25": by the section's name where a stretch is exactly one. */
    public static function label(Reading $reading, ?array $excerpt): string
    {
        return implode('; ', array_map(fn ($r) => self::name($reading, $r), self::ranges($reading, $excerpt)));
    }

    /** The label with the pages it covers: "Section IV (§ 20–33)". */
    public static function fullLabel(Reading $reading, ?array $excerpt): string
    {
        return implode('; ', array_map(function ($r) use ($reading) {
            $name = self::name($reading, $r);
            $span = self::span($reading, $r);

            return $name === $span ? $name : "{$name} ({$span})";
        }, self::ranges($reading, $excerpt)));
    }

    /** @param  array{0: int, 1: int}  $range */
    private static function name(Reading $reading, array $range): string
    {
        $section = collect($reading->sections())->first(fn ($s) => $s['from'] === $range[0] && $s['to'] === $range[1]);

        return $section ? (preg_match('/^\d/', $section['name']) ? 'Section '.$section['name'] : $section['name']) : self::span($reading, $range);
    }

    /** "§ 20–33", "p. 45–52", "Part II, § 3–9", or "§ 20" for one. */
    public static function span(Reading $reading, array $range): string
    {
        $labels = array_keys($reading->pages());
        [$from, $to] = [$labels[$range[0]], $labels[$range[1]]];
        if ($from === $to) {
            return $from;
        }
        // Drop what the two have in common: "Part II, § 3" and "Part II, § 9" end in "–9".
        $cut = fn ($l) => preg_match('/^(.*?)(\d+|[ivxlc]+)$/u', $l, $m) ? [$m[1], $m[2]] : ['', $l];
        [$a, $b] = [$cut($from), $cut($to)];

        return $from.'–'.($a[0] === $b[0] ? $b[1] : $to);
    }

    /** @return list<int> */
    private static function indexes(array $ranges): array
    {
        $all = array_merge([], ...array_map(fn ($r) => range($r[0], $r[1]), $ranges));
        $all = array_values(array_unique($all));
        sort($all);

        return $all;
    }
}
