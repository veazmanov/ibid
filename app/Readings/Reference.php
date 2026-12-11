<?php

namespace App\Readings;

/**
 * A reading's reference, kept as data ("ref" in readings.json) and written
 * out in either style: APA 7, or Chicago 17 notes-bibliography (the
 * bibliography entry). Titles are stored in sentence case, as APA wants
 * them; Chicago's headline case is derived. *Asterisks* mark italics.
 *
 * Fields: type (article, chapter, book, manuscript), authors and editors
 * [{family, given, full?}] (given: initials; full: full given names, used
 * by Chicago when known), year, suffix (2024a), title, container (journal
 * or book), volume, issue, pages, article (article number), editor_role
 * (editor, translator-editor), translators, edition (3rd), section,
 * publisher, url, original (year first published), note (APA only).
 */
class Reference
{
    public const APA = 'apa';

    public const CHICAGO = 'chicago';

    public const STYLES = [self::APA => 'APA 7', self::CHICAGO => 'Chicago 17'];

    public function __construct(private readonly array $ref) {}

    public function format(string $style): string
    {
        return $style === self::CHICAGO ? $this->chicago() : $this->apa();
    }

    // ---------------------------------------------------------------- APA 7

    public function apa(): string
    {
        $r = $this->ref;
        $out = self::apaAuthors($r['authors']).' ('.$r['year'].($r['suffix'] ?? '').'). ';

        if ($r['type'] === 'manuscript') {
            $out .= '*'.$r['title'].'* [Unpublished manuscript].'.(isset($r['note']) ? ' '.$r['note'] : '');
        } elseif ($r['type'] === 'article') {
            $out .= self::end($r['title']).' *'.$r['container'].', '.$r['volume'].'*'
                .(isset($r['issue']) ? '('.$r['issue'].')' : '').', '
                .(isset($r['article']) ? 'Article '.$r['article'] : $r['pages']).'.';
        } else {
            $parens = array_filter([
                isset($r['translators']) ? self::initialsFirst($r['translators']).', Trans.' : null,
                implode(', ', array_filter([
                    isset($r['edition']) ? $r['edition'].' ed.' : null,
                    $r['section'] ?? null,
                    isset($r['pages']) ? 'pp. '.$r['pages'] : null,
                ])),
            ]);
            if ($r['type'] === 'chapter') {
                $out .= self::end($r['title']).' In ';
                if (isset($r['editors'])) {
                    $role = ($r['editor_role'] ?? 'editor') === 'translator-editor' ? 'Trans. & Eds.' : (count($r['editors']) > 1 ? 'Eds.' : 'Ed.');
                    $out .= self::initialsFirst($r['editors'])." ({$role}), ";
                }
                $out .= '*'.$r['container'].'*';
            } else {
                $out .= '*'.$r['title'].'*';
            }
            $out .= ($parens ? ' ('.implode('; ', $parens).')' : '').'.';
            if (isset($r['publisher'])) {
                $out .= ' '.$r['publisher'].'.';
            }
        }
        if (isset($r['url'])) {
            $out .= ' '.$r['url'];
        }
        if (isset($r['original'])) {
            $out .= ' (Original work published '.$r['original'].')';
        }

        return $out;
    }

    /** "Hempel, C. G.", "Castellani, B., & Gerrits, L.", three or more with commas. */
    private static function apaAuthors(array $people): string
    {
        $names = array_map(fn ($p) => $p['family'].', '.$p['given'], $people);
        $last = array_pop($names);
        $list = $names ? implode(', ', $names).', & '.$last : $last;

        return str_ends_with($list, '.') ? substr($list, 0, -1).'.' : $list.'.';
    }

    /** Editors and translators in APA: "M. Curd & J. A. Cover", "A, B, & C". */
    private static function initialsFirst(array $people): string
    {
        $names = array_map(fn ($p) => $p['given'].' '.$p['family'], $people);
        $last = array_pop($names);

        return ! $names ? $last : implode(', ', $names).(count($names) > 1 ? ',' : '').' & '.$last;
    }

    /** A title followed by a period, unless it already ends with ? or !. */
    private static function end(string $title): string
    {
        return preg_match('/[?!]$/', $title) ? $title : $title.'.';
    }

    // ----------------------------------------------- Chicago 17 (bibliography)

    public function chicago(): string
    {
        $r = $this->ref;
        $out = self::chicagoAuthors($r['authors']).' ';
        $title = self::headline($r['title']);

        if ($r['type'] === 'manuscript') {
            return $out.self::quoted($title).' Unpublished manuscript, '.$r['year'].'.';
        }
        if ($r['type'] === 'article') {
            $out .= self::quoted($title).' *'.$r['container'].'* '.$r['volume']
                .(isset($r['issue']) ? ', no. '.$r['issue'] : '')
                .' ('.$r['year'].'): '.($r['article'] ?? self::pages($r['pages'])).'.';
        } else {
            if ($r['type'] === 'chapter') {
                $parts = ['*'.self::headline($r['container']).'*'];
                if (isset($r['edition'])) {
                    $parts[] = $r['edition'].' ed.';
                }
                if (isset($r['editors'])) {
                    $parts[] = (($r['editor_role'] ?? 'editor') === 'translator-editor' ? 'translated and edited by ' : 'edited by ').self::fullNames($r['editors']);
                }
                if (isset($r['translators'])) {
                    $parts[] = 'translated by '.self::fullNames($r['translators']);
                }
                if (isset($r['section'])) {
                    $parts[] = lcfirst($r['section']);
                } elseif (isset($r['pages'])) {
                    $parts[] = self::pages($r['pages']);
                }
                $out .= self::quoted($title).' In '.implode(', ', $parts).'.';
            } else {
                $out .= '*'.$title.'*.'.(isset($r['edition']) ? ' '.$r['edition'].' ed.' : '');
            }
            $out .= ' '.(isset($r['publisher']) ? $r['publisher'].', ' : '').$r['year'].'.';
        }
        if (isset($r['original'])) {
            $out .= ' Originally published '.$r['original'].'.';
        }
        if (isset($r['url'])) {
            $out .= ' '.$r['url'].'.';
        }

        return $out;
    }

    /** The Chicago short note (17, 14.29–14.31): surnames, a short title, the page. */
    public function short(?string $page = null): string
    {
        $r = $this->ref;
        $people = $r['authors'];
        $names = array_column($people, 'family');
        $who = count($names) >= 4 ? $names[0].' et al.' : (count($names) === 3 ? "{$names[0]}, {$names[1]}, and {$names[2]}" : implode(' and ', $names));

        return self::shortFrom($who, self::headline($r['title']), in_array($r['type'], ['book'], true) || ! in_array($r['type'], ['article', 'chapter', 'manuscript'], true), $page);
    }

    /**
     * A short note from its parts. The short title is the main title (before
     * any colon), cut to its first four words when longer; quoted for an
     * article or chapter, italic for a book.
     */
    public static function shortFrom(string $who, string $title, bool $book, ?string $page = null): string
    {
        $main = trim(preg_split('/[:?!]\s/u', $title)[0]);
        if (preg_match('/[?!]/u', mb_substr($title, mb_strlen($main), 1))) {
            $main .= mb_substr($title, mb_strlen($main), 1);
        }
        $words = preg_split('/\s+/u', $main);
        if (count($words) > 5) {
            $words = array_slice($words, 0, 4);
            while (count($words) > 1 && in_array(mb_strtolower(end($words)), self::MINOR, true)) {
                array_pop($words);
            }
            $main = implode(' ', $words);
        }
        $page = $page !== null && $page !== '' ? Cite::page($page, self::CHICAGO) : null;
        if ($book) {
            return $who.', *'.$main.'*'.($page ? ', '.$page : '').'.';
        }
        $main = str_replace(['“', '”'], ['‘', '’'], preg_replace(['/"([^"]*)"/', "/(?<![\\pL])'([^']*)'(?![\\pL])/u"], ['‘$1’', '‘$1’'], $main));
        $mark = $page ? ',' : '.';
        $inner = preg_match('/[?!]’?$/u', $main) ? $main : (str_ends_with($main, '’') ? mb_substr($main, 0, -1).$mark.'’' : $main.$mark);

        return $who.', “'.$inner.'”'.($page ? ' '.$page.'.' : '');
    }

    /** Page ranges abbreviated as Chicago does (9.61): 685–94, 1064–87, 101–8, 100–104, 9–24. */
    public static function pages(string $pages): string
    {
        return preg_replace_callback('/(\d+)–(\d+)/u', function ($m) {
            [$a, $b] = [$m[1], $m[2]];
            if ((int) $a < 100 || (int) $a % 100 === 0 || strlen($a) !== strlen($b)) {
                return "{$a}–{$b}";
            }
            // Keep at least the last two digits (one if the first number's are 01–09), and all that changed.
            $keep = (int) substr($a, -2) < 10 ? 1 : 2;
            $i = 0;
            while ($i < strlen($a) - $keep && $a[$i] === $b[$i]) {
                $i++;
            }

            $tail = substr($b, $i);

            return $a.'–'.(strlen($a) === 4 && strlen($tail) >= 3 ? $b : $tail);
        }, $pages);
    }

    /** "Hempel, Carl G.", "Castellani, Brian, and Lasse Gerrits.", "A, B, C, and D." */
    private static function chicagoAuthors(array $people): string
    {
        $first = array_shift($people);
        $names = [$first['family'].', '.self::given($first)];
        foreach ($people as $p) {
            $names[] = self::given($p).' '.$p['family'];
        }
        $last = array_pop($names);
        $list = ! $names ? $last : implode(', ', $names).', and '.$last;

        return str_ends_with($list, '.') ? $list : $list.'.';
    }

    private static function fullNames(array $people): string
    {
        $names = array_map(fn ($p) => self::given($p).' '.$p['family'], $people);
        $last = array_pop($names);

        return ! $names ? $last : implode(', ', $names).(count($names) > 1 ? ',' : '').' and '.$last;
    }

    private static function given(array $p): string
    {
        return $p['full'] ?? $p['given'];
    }

    /** A title in double quotes, its period inside (none after ? or !); inner double quotes become single. */
    private static function quoted(string $title): string
    {
        $title = str_replace(['“', '”'], ['‘', '’'], preg_replace(['/"([^"]*)"/', "/(?<![\\pL])'([^']*)'(?![\\pL])/u"], ['‘$1’', '‘$1’'], $title));

        if (preg_match('/[?!]’?$/u', $title)) {
            return '“'.$title.'”';
        }

        // The period goes inside any closing quotation marks: “Newton and the ‘Pipes of Pan.’”
        return '“'.(str_ends_with($title, '’') ? mb_substr($title, 0, -1).'.’' : $title.'.').'”';
    }

    /** Words Chicago keeps lower case in a headline-style title (unless first or last, or after a colon). */
    private const MINOR = ['a', 'an', 'the', 'and', 'but', 'or', 'nor', 'for', 'so', 'yet', 'as', 'at', 'by', 'in', 'of', 'off', 'on', 'per', 'to', 'up', 'via', 'with', 'from', 'into', 'onto', 'upon', 'over', 'than', 'about', 'against', 'between', 'beyond', 'without', 'within', 'concerning', 'toward', 'towards', 'through', 'among', 'versus', 'since', 'till', 'until', 'like', 'near', 'past', 'circa', 'de', 'des', 'du'];

    /** Prefixes that cannot stand alone: the word after the hyphen stays lower case ("Re-orienting", "Anti-realism"). */
    private const PREFIXES = ['anti', 'co', 'de', 'inter', 'medico', 'multi', 'non', 'post', 'pre', 're', 'semi', 'sub', 'un'];

    /** Sentence case to Chicago headline case. Words already capitalized (names, acronyms) are kept. */
    public static function headline(string $title): string
    {
        $tokens = preg_split('/(\s+)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE);
        $words = array_keys(array_filter($tokens, fn ($t) => trim($t) !== ''));
        $firstIdx = reset($words);
        $lastIdx = end($words);
        $afterBreak = true;
        foreach ($tokens as $i => $tok) {
            if (trim($tok) === '') {
                continue;
            }
            $force = $afterBreak || $i === $lastIdx || $i === $firstIdx;
            $parts = explode('-', $tok);
            $tokens[$i] = implode('-', array_map(function ($part, $k) use ($force, $parts) {
                if ($k > 0 && in_array(mb_strtolower(self::bare($parts[$k - 1])), self::PREFIXES, true)) {
                    return $part;
                }

                return self::capWord($part, $force || $k > 0 && ! in_array(mb_strtolower(self::bare($part)), self::MINOR, true), $k > 0);
            }, $parts, array_keys($parts)));
            $afterBreak = (bool) preg_match('/[:;?!—]$|\.$/u', $tok);
        }

        return implode('', $tokens);
    }

    private static function bare(string $w): string
    {
        return preg_replace('/^[^\pL\d]+|[^\pL\d]+$/u', '', $w);
    }

    private static function capWord(string $w, bool $force, bool $inCompound): string
    {
        $core = self::bare($w);
        if ($core === '' || preg_match('/\p{Lu}/u', $core) || preg_match('/^\d/', $core) || str_starts_with($w, 'http')) {
            return $w;
        }
        // Prefixes stay lower case after the hyphen ("Re-orienting"), as do minor words inside a compound.
        if ($inCompound && in_array(mb_strtolower($core), self::MINOR, true) && ! $force) {
            return $w;
        }
        if (! $force && in_array(mb_strtolower($core), self::MINOR, true)) {
            return $w;
        }
        $pos = mb_strpos($w, $core);

        return mb_substr($w, 0, $pos).mb_strtoupper(mb_substr($core, 0, 1)).mb_substr($w, $pos + 1);
    }
}
