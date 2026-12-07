<?php

namespace App\Readings;

/**
 * Checks that a quotation Ibid gives really is in the text, and on which page.
 * Matching ignores case, punctuation, whitespace and OCR line-break hyphens,
 * so small transcription noise doesn't fail an honest quote. Failing that, it
 * allows a skipped footnote (a quote running across a page break leaves out
 * the notes at the foot of the page) and a few letters' difference, so a quote
 * of an older transcription still matches after OCR fixes ("Insticution").
 */
class CitationChecker
{
    /**
     * @return array{page: string, quote: string, verified: bool, claimed_page: string}
     */
    public function check(Reading $reading, string $claimedPage, string $quote): array
    {
        $pages = $reading->pages();
        $needle = self::normalize($quote);
        $result = ['page' => $claimedPage, 'quote' => $quote, 'verified' => false, 'claimed_page' => $claimedPage];

        if (mb_strlen($needle) < 8) {
            return $result;
        }

        $claimed = self::label($claimedPage, array_keys($pages));
        if ($claimed !== null && str_contains(self::normalize($pages[$claimed]), $needle)) {
            return ['page' => $claimed, 'verified' => true] + $result;
        }

        // The quote may sit on another page, or run across a page break.
        $labels = array_keys($pages);
        $normalized = array_map(fn ($label) => self::normalize($pages[$label]), $labels);
        foreach ($labels as $i => $label) {
            if (str_contains($normalized[$i], $needle)) {
                return ['page' => $label, 'verified' => true] + $result;
            }
        }
        foreach ($labels as $i => $label) {
            if (isset($labels[$i + 1]) && str_contains($normalized[$i].' '.$normalized[$i + 1], $needle)) {
                $next = preg_replace('/^(ms\. )?p\. /', '', $labels[$i + 1]);

                return ['page' => "{$label}–{$next}", 'verified' => true] + $result;
            }
        }

        // Looser: OCR differences and skipped footnotes. Claimed page first.
        $order = $claimed !== null ? [array_search($claimed, $labels, true)] : [];
        $order = array_unique([...$order, ...array_keys($labels)]);
        foreach ($order as $i) {
            if (self::loosely($normalized[$i], $needle)) {
                return ['page' => $labels[$i], 'verified' => true] + $result;
            }
        }
        foreach (array_keys($labels) as $i) {
            if (isset($labels[$i + 1]) && self::loosely($normalized[$i].' '.$normalized[$i + 1], $needle)) {
                $next = preg_replace('/^(ms\. )?p\. /', '', $labels[$i + 1]);

                return ['page' => "{$labels[$i]}–{$next}", 'verified' => true] + $result;
            }
        }

        return $result;
    }

    /**
     * Whether the (normalized) needle is in the (normalized) text allowing a
     * few letters' difference, and one gap of up to 1,200 characters (the
     * footnotes at a page foot) between two parts of it.
     */
    public static function loosely(string $text, string $needle): bool
    {
        $words = explode(' ', $needle);
        if (count($words) < 6) {
            return false;
        }
        // About one letter in 150: enough for OCR slips, too few to slip in a "not".
        $tolerance = max(1, intdiv(mb_strlen($needle), 150));

        // Anchor on the first runs of three words (one may hold an OCR slip);
        // compare what follows with the needle.
        for ($a = 0; $a + 3 <= min(count($words), 12); $a += 3) {
            $anchor = implode(' ', array_slice($words, $a, 3));
            $before = implode(' ', array_slice($words, 0, $a));
            $offset = 0;
            while (($pos = mb_strpos($text, $anchor, $offset)) !== false) {
                $offset = $pos + 1;
                // The needle as it would sit here, no gap.
                $start = max(0, $pos - mb_strlen($before) - ($before === '' ? 0 : 1));
                // Some slack: close() compares letters only, and the text may have more spaces.
                $window = mb_substr($text, $start, mb_strlen($needle) + 20);
                if (self::close($window, $needle, $tolerance)) {
                    return true;
                }
                // With a gap: the part from the anchor on, then the rest after a skip.
                if (self::withGap(mb_substr($text, $start), $needle, $tolerance)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The needle at the start of $text, letting one stretch of $text be skipped. */
    private static function withGap(string $text, string $needle, int $tolerance): bool
    {
        $words = explode(' ', $needle);
        for ($k = 3; $k <= count($words) - 3; $k++) {
            $head = implode(' ', array_slice($words, 0, $k));
            $tail = implode(' ', array_slice($words, $k));
            if (! self::close(mb_substr($text, 0, mb_strlen($head) + 20), $head, $tolerance)) {
                continue;
            }
            $rest = mb_substr($text, mb_strlen($head), 1200 + mb_strlen($tail));
            $tailStart = implode(' ', array_slice($words, $k, 3));
            $offset = 0;
            while (($pos = mb_strpos($rest, $tailStart, $offset)) !== false) {
                $offset = $pos + 1;
                if (self::close(mb_substr($rest, $pos, mb_strlen($tail) + 20), $tail, $tolerance)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Equal but for at most $tolerance letters, spaces ignored ("asa" = "as a"). */
    private static function close(string $a, string $b, int $tolerance): bool
    {
        $a = str_replace(' ', '', $a);
        $b = str_replace(' ', '', $b);
        if ($a === $b) {
            return true;
        }
        // $a may run on past the end: try it cut to $b's length, give or take the slack.
        for ($d = -$tolerance; $d <= $tolerance; $d++) {
            if (levenshtein(mb_substr($a, 0, mb_strlen($b) + $d), $b) <= $tolerance) {
                return true;
            }
        }

        return false;
    }

    /**
     * The author's footnotes whose calls fall inside or right after the quoted
     * words, on the page(s) the quote was found on: [['n' => 23, 'text' => '...']].
     */
    public static function notes(Reading $reading, string $page, string $quote): array
    {
        $pages = $reading->pages();
        $labels = array_keys($pages);
        $first = self::label(preg_replace('/–.*$/u', '', $page), $labels);
        if ($first === null) {
            return [];
        }
        $i = array_search($first, $labels, true);
        $text = implode("\n\n", array_slice($pages, $i, str_contains($page, '–') ? 2 : 1));
        $needle = ' '.self::normalize($quote).' ';

        // The notes on these pages: "[n] text", running on until a blank line.
        preg_match_all('/^\[(\d{1,3})\] (.+?)(?=\n\s*\n|\n\[\d{1,3}\] |\z)/msu', $text, $m, PREG_SET_ORDER);
        $noteText = [];
        foreach ($m as $note) {
            $noteText[(int) $note[1]] = trim(preg_replace('/\s+/u', ' ', preg_replace('/(\p{L})-\n(\p{Ll})/u', '$1$2', $note[2])));
        }

        // A call counts when the few words before it are in the quote.
        $found = [];
        $body = preg_replace('/^\[\d{1,3}\] .*$/mu', '', $text);
        preg_match_all('/\[(\d{1,3})\]/u', $body, $calls, PREG_OFFSET_CAPTURE);
        foreach ($calls[1] as [$n, $at]) {
            $before = explode(' ', self::normalize(substr($body, max(0, $at - 200), $at - max(0, $at - 200))));
            $tail = implode(' ', array_slice($before, -5));
            if (count($before) >= 5 && str_contains($needle, ' '.$tail.' ') && isset($noteText[(int) $n])) {
                $found[(int) $n] = ['n' => (int) $n, 'text' => $noteText[(int) $n]];
            }
        }

        return array_values($found);
    }

    /** Map "685", "p. 685", "pp. 685" etc. to the label used in the transcription. */
    private static function label(string $claimed, array $labels): ?string
    {
        if (in_array($claimed, $labels, true)) {
            return $claimed;
        }
        if (preg_match('/(\d+)/', $claimed, $m)) {
            foreach ($labels as $label) {
                if (preg_match('/(\d+)$/', $label, $n) && $n[1] === $m[1]) {
                    return $label;
                }
            }
        }

        return null;
    }

    public static function normalize(string $text): string
    {
        // Undo TeX markup in case a quotation carries any: "$X_{i}$" matches "Xi".
        $text = preg_replace('/\\\\[()\[\]]|\$/', '', $text);
        $text = preg_replace('/\\\\[a-zA-Z]+\s*/', '', $text);
        $text = preg_replace('/[_^]\{([^}]*)\}|[_^]/', '$1', $text);
        // Footnote calls ("process.[7]") are not part of the words.
        $text = preg_replace('/\[\d{1,3}\]/', ' ', $text);
        $text = mb_strtolower($text);
        $text = str_replace(["\u{2019}", "\u{2018}", '’', '‘'], "'", $text);
        $text = preg_replace('/(\w)-\s+(\w)/u', '$1$2', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
