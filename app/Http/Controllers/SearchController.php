<?php

namespace App\Http\Controllers;

use App\Readings\Reading;
use App\Readings\ReadingLibrary;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Full-text search across the transcriptions of every reading the reader can open. */
class SearchController extends Controller
{
    /** At most this many matching pages are listed. */
    public const LIMIT = 60;

    public function __invoke(Request $request, ReadingLibrary $library): View
    {
        $query = trim((string) $request->query('q', ''));
        $terms = self::terms($query);
        $courses = $library->courses();
        $results = [];
        $total = 0;

        if ($terms !== []) {
            foreach ($library->all() as $reading) {
                if (! $reading->isAvailable() || $reading->hidden
                    || ! $request->user()->canReadCourse($courses->get($reading->course), $reading->course)) {
                    continue;
                }
                foreach ($reading->pages() as $page => $text) {
                    $flat = self::flatten($text);
                    if (collect($terms)->every(fn ($t) => mb_stripos($flat, $t) !== false)) {
                        $total++;
                        if ($total <= self::LIMIT) {
                            $results[$reading->slug]['reading'] = $reading;
                            $results[$reading->slug]['course'] = $courses->get($reading->course)['title'] ?? $reading->course;
                            $results[$reading->slug]['pages'][] = ['page' => $page, 'snippet' => self::snippet($flat, $terms)];
                        }
                    }
                }
            }
        }

        return view('search.index', ['query' => $query, 'terms' => $terms, 'results' => $results, 'total' => $total]);
    }

    /** Words to look for, all of which must be on the page; "quoted phrases" are kept whole. */
    public static function terms(string $query): array
    {
        preg_match_all('/"([^"]+)"|(\S+)/u', $query, $m, PREG_SET_ORDER);

        return array_values(array_filter(array_map(
            fn ($x) => trim($x[1] !== '' ? $x[1] : ($x[2] ?? '')),
            $m
        ), fn ($t) => mb_strlen($t) >= 2));
    }

    /** One line of page text: words broken across lines joined, whitespace collapsed. */
    public static function flatten(string $text): string
    {
        $text = preg_replace('/(\p{L})-\s*\n\s*(\p{Ll})/u', '$1$2', $text);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** About 240 characters around the first match, as [before, match, after] pieces for highlighting. */
    public static function snippet(string $text, array $terms): array
    {
        $at = mb_stripos($text, $terms[0]);
        $start = max(0, $at - 110);
        $piece = mb_substr($text, $start, 260);
        if ($start > 0) {
            $piece = '…'.preg_replace('/^\S*\s/u', '', $piece);
        }
        if ($start + 260 < mb_strlen($text)) {
            $piece = preg_replace('/\s\S*$/u', '', $piece).'…';
        }

        // Split around every term so the view can mark them.
        $pattern = '/('.implode('|', array_map(fn ($t) => preg_quote($t, '/'), $terms)).')/iu';

        return preg_split($pattern, $piece, -1, PREG_SPLIT_DELIM_CAPTURE);
    }
}
