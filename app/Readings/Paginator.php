<?php

namespace App\Readings;

/**
 * Puts an uploaded text into the format every text on Ibid has: marker
 * lines such as "=== p. 12 ===" before each page (or "=== § 3 ===" for a
 * numbered paragraph). Ways in:
 *
 * - marked: it already has marker lines; kept as is.
 * - breaks: page breaks (form feeds, as PDF-to-text tools write them), numbered from a first page.
 * - numbers: printed page numbers on lines of their own, at the top of each page.
 * - paragraphs: no pages; the paragraphs (split on blank lines) are numbered § 1, § 2, …
 */
class Paginator
{
    public const MODES = [
        'auto' => 'Work it out for me',
        'marked' => 'It already has page markers (=== p. 12 ===)',
        'breaks' => 'Split at page breaks (from a PDF), numbering from the first page below',
        'numbers' => 'Page numbers are on lines of their own, at the top of each page',
        'paragraphs' => 'It has no pages: number the paragraphs (§ 1, § 2, …)',
    ];

    /** @return array{text: string, mode: string, pages: int} */
    public static function paginate(string $text, string $mode = 'auto', int $firstPage = 1): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if ($mode === 'auto') {
            $mode = self::detect($text);
        }
        $out = match ($mode) {
            'marked' => trim($text)."\n",
            'breaks' => self::byBreaks($text, $firstPage),
            'numbers' => self::byNumbers($text) ?? self::byParagraphs($text),
            default => self::byParagraphs($text),
        };
        if ($mode === 'numbers' && self::byNumbers($text) === null) {
            $mode = 'paragraphs';
        }

        return ['text' => $out, 'mode' => $mode, 'pages' => preg_match_all('/^=== .+? ===$/m', $out)];
    }

    public static function detect(string $text): string
    {
        if (preg_match_all('/^=== (?:(?:ms\. )?p\.|§) .+? ===$/m', $text) >= 1) {
            return 'marked';
        }
        if (substr_count($text, "\f") >= 1) {
            return 'breaks';
        }

        return self::byNumbers($text) !== null ? 'numbers' : 'paragraphs';
    }

    private static function byBreaks(string $text, int $first): string
    {
        $out = '';
        foreach (explode("\f", $text) as $i => $page) {
            if (trim($page) !== '') {
                $out .= '=== p. '.($first + $i)." ===\n\n".trim($page)."\n\n";
            }
        }

        return $out;
    }

    /** Lines that are only a number, mostly rising one by one: page numbers. Null if there aren't enough. */
    private static function byNumbers(string $text): ?string
    {
        $lines = explode("\n", $text);
        $hits = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*(\d{1,4})\s*$/', $line, $m)) {
                $hits[$i] = (int) $m[1];
            }
        }
        // Keep the numbers that continue a run (each one more than the last kept).
        $kept = [];
        $last = null;
        foreach ($hits as $i => $n) {
            if ($last === null || $n === $last + 1) {
                $kept[$i] = $n;
                $last = $n;
            }
        }
        if (count($kept) < 3 || count($kept) < 0.6 * count($hits)) {
            return null;
        }
        $out = '';
        $before = trim(implode("\n", array_slice($lines, 0, array_key_first($kept))));
        if ($before !== '') {
            $out .= '=== p. '.(reset($kept) - 1)." ===\n\n{$before}\n\n";
        }
        $starts = array_keys($kept);
        foreach ($starts as $k => $start) {
            $end = $starts[$k + 1] ?? count($lines);
            $out .= '=== p. '.$kept[$start]." ===\n\n".trim(implode("\n", array_slice($lines, $start + 1, $end - $start - 1)))."\n\n";
        }

        return $out;
    }

    private static function byParagraphs(string $text): string
    {
        $out = '';
        $n = 0;
        foreach (preg_split('/\n\s*\n/', trim($text)) as $para) {
            if (trim($para) !== '') {
                $out .= '=== § '.(++$n)." ===\n\n".trim($para)."\n\n";
            }
        }

        return $out;
    }
}
