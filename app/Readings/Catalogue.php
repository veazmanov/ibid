<?php

namespace App\Readings;

/**
 * Public-domain texts from Plain Old Text (sources.vjbe.net), read from its
 * built articles folder, which Ibid shares on the same server
 * (BAS_CATALOGUE_PATH: index.json, collections.json and <slug>/main.md).
 * A collection in readings.json with "catalogue": [Plain Old Text
 * collections] has one reading per collection (one work): its articles'
 * Markdown, converted to Ibid's page-marked text and joined, once (again
 * when any of them changes) in storage/app/catalogue.
 */
class Catalogue
{
    public function __construct(private readonly ?string $path, private readonly string $cache) {}

    public static function make(): self
    {
        $path = config('bas.catalogue_path');

        // One cache per source folder, so the tests' fixture never stands in for the real text.
        return new self($path, storage_path('app/catalogue/'.substr(md5((string) $path), 0, 8)));
    }

    /**
     * Reading data for the given courses, as readings.json has it, plus 'path', 'ref' and 'catalogue_id'.
     *
     * @param  array<int, array>  $courses  readings.json courses that have "catalogue"
     * @return list<array>
     */
    public function readings(array $courses): array
    {
        if (! $this->path || ! is_file($this->path.'/index.json')) {
            return [];
        }
        $index = json_decode(file_get_contents($this->path.'/index.json'), true)['articles'] ?? [];
        $collections = is_file($this->path.'/collections.json') ? json_decode(file_get_contents($this->path.'/collections.json'), true) : [];
        $out = [];
        foreach ($courses as $course) {
            foreach (array_values($course['catalogue']) as $collection) {
                $articles = array_values(array_filter($index, fn (array $a) => ($a['data']['collection'] ?? null) === $collection
                    && is_file($this->path.'/'.$a['slug'].'/main.md')));
                if ($articles) {
                    $out[] = $this->reading($collection, $collections[$collection] ?? [], $articles, $course['slug']);
                }
            }
        }

        return $out;
    }

    /**
     * One work, one reading: its articles (sections, parts) joined in order,
     * each opening with its heading. Where the parts number their paragraphs
     * afresh, the labels carry the part ("Part II, § 3").
     */
    private function reading(string $collection, array $c, array $articles, string $course): array
    {
        $file = $this->cache.'/'.$collection.'.txt';
        $newest = max(array_map(fn (array $a) => filemtime($this->path.'/'.$a['slug'].'/main.md'), $articles));
        if (! is_file($file) || filemtime($file) < $newest || filemtime($file) < filemtime(__FILE__)) {
            $parts = [];
            foreach ($articles as $a) {
                [$text] = self::convert(file_get_contents($this->path.'/'.$a['slug'].'/main.md'));
                $parts[] = [rtrim($a['data']['title'] ?? $a['slug'], '.'), $text];
            }
            $labels = [];
            foreach ($parts as [, $text]) {
                preg_match_all('/^=== (.+) ===$/m', $text, $m);
                array_push($labels, ...$m[1]);
            }
            $clash = count($labels) !== count(array_unique($labels));
            $joined = '';
            foreach ($parts as $i => [$title, $text]) {
                // "Part II", "Section IV"; an unnumbered opening piece (Pamphilus to Hermippus) is the prologue.
                $prefix = match (true) {
                    (bool) preg_match('/^((?:Part|Section|Book|Chapter|Essay)\s+(?:[IVXLC]+|\d+))\b/i', $title, $m) => $m[1],
                    $i === 0 => 'Prologue',
                    default => strtok($title, ' ,.'),
                };
                if ($clash) {
                    $text = preg_replace('/^=== (.+) ===$/m', "=== {$prefix}, \$1 ===", $text);
                }
                // The part's heading opens its first page.
                $joined .= preg_replace('/^(=== .+ ===\n\n)/', "\$1{$title}\n\n", $text, 1);
            }
            if (! is_dir($this->cache)) {
                @mkdir($this->cache, 0775, true);
                @chmod($this->cache, 0775);
                @chmod(dirname($this->cache), 0775);
            }
            file_put_contents($file, $joined);
            // Group-writable: the web server and the deploy user both refresh it.
            @chmod($file, 0664);
        }
        $d = $articles[0]['data'];
        $author = $d['author'] ?? 'Anonymous';
        $names = preg_split('/\s+/', trim($author));
        $family = array_pop($names);
        $title = $c['title'] ?? $d['full_title'] ?? $collection;
        $url = 'https://sources.vjbe.net/stable/'.($c['id'] ?? $d['id'] ?? '');
        $note = trim(implode(' ', array_filter([
            isset($c['source']) ? 'From '.self::plain($c['source']) : null,
            isset($c['transcribed_from']) ? 'Transcribed from '.self::plain($c['transcribed_from']) : null,
            isset($c['copyright']) ? self::plain($c['copyright']) : null,
        ])));

        return [
            'slug' => $collection,
            'course' => $course,
            'week' => 1,
            'week_title' => '',
            'author' => $family,
            'title' => $title,
            'year' => (string) ($d['year'] ?? 'n.d.'),
            'note' => trim($note.' Public domain, from Plain Old Text: '.$url),
            'path' => $file,
            'public_domain' => true,
            'ref' => array_filter([
                'type' => 'book',
                'authors' => [['family' => $family, 'given' => implode(' ', array_map(fn ($p) => mb_substr($p, 0, 1).'.', $names)), 'full' => implode(' ', $names) ?: null]],
                'year' => (string) ($d['year'] ?? 'n.d.'),
                'title' => $title,
                'url' => $url,
            ]),
        ];
    }

    /**
     * Plain Old Text Markdown to Ibid's format. Pages come from its page
     * markers ([]{.page n=10}); else from numbered paragraphs ("20\." as in
     * Selby-Bigge's Hume), labelled § 20; else each paragraph is numbered.
     * The editorial note is returned apart. Footnotes become [n] calls with
     * the note at the end of the page that calls it; Markdown marks go.
     *
     * @return array{0: string, 1: string} the text, and the editorial note
     */
    public static function convert(string $md): array
    {
        $md = str_replace("\r\n", "\n", $md);
        $note = '';
        $md = preg_replace_callback('/^:::\s*\{\.editorial-note\}\n(.*?)\n:::\s*$/ms', function ($m) use (&$note) {
            $note = self::plain($m[1]);

            return '';
        }, $md);
        $notes = [];
        $md = preg_replace_callback('/^\[\^([^\]]+)\]:[ \t]*(.*(?:\n(?:[ \t]{2,}.*|))*)/m', function ($m) use (&$notes) {
            $notes[$m[1]] = self::plain(trim(preg_replace('/\n[ \t]+/', ' ', $m[2])));

            return '';
        }, $md);
        $md = preg_replace('/^# .*$/m', '', $md, 1);

        $pages = [];
        if (preg_match('/\[\]\{\.page[^}]*n=/', $md)) {
            $chunks = preg_split('/\[\]\{\.page[^}]*?n=["\']?([^\s"\'}]+)["\']?[^}]*\}/', $md, -1, PREG_SPLIT_DELIM_CAPTURE);
            $lead = trim($chunks[0]);
            for ($i = 1; $i < count($chunks); $i += 2) {
                $pages[] = ['p. '.$chunks[$i], ($i === 1 && $lead !== '' ? $lead."\n\n" : '').trim($chunks[$i + 1] ?? '')];
            }
        } else {
            $blocks = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $md)), fn ($b) => $b !== ''));
            $numbered = (bool) preg_grep('/^\d+\\\\?\.\s/', $blocks);
            $pending = '';
            $n = 0;
            foreach ($blocks as $b) {
                $isHeading = (bool) preg_match('/^#{1,6}\s/', $b);
                if ($numbered && preg_match('/^(\d+)\\\\?\.\s/', $b, $m)) {
                    $pages[] = ['§ '.$m[1], ltrim($pending."\n\n".$b)];
                    $pending = '';
                } elseif ($isHeading || ($numbered && $pages === [])) {
                    $pending .= "\n\n".$b;
                } elseif ($numbered) {
                    $pages[count($pages) - 1][1] .= "\n\n".$b;
                } else {
                    $pages[] = ['§ '.(++$n), ltrim($pending."\n\n".$b)];
                    $pending = '';
                }
            }
        }

        $out = '';
        foreach ($pages as [$label, $body]) {
            $body = self::plain($body);
            preg_match_all('/\[\^([^\]]+)\]/', $body, $calls);
            $body = preg_replace('/\[\^([^\]]+)\]/', '[$1]', $body);
            $foot = '';
            foreach (array_unique($calls[1]) as $c) {
                if (isset($notes[$c])) {
                    $foot .= "\n\n[{$c}] {$notes[$c]}";
                }
            }
            $out .= "=== {$label} ===\n\n".trim($body).$foot."\n\n";
        }

        return [$out, $note];
    }

    /** Markdown marks out: headings, emphasis, links, images, spans and escapes. */
    private static function plain(string $s): string
    {
        $s = preg_replace('/^#{1,6}\s+/m', '', $s);
        $s = preg_replace('/!\[([^\]]*)\]\([^)]*\)(\{[^}]*\})?/', '[Figure: $1]', $s);
        $s = preg_replace('/(?<!\^)\[([^\]^][^\]]*)\]\([^)]*\)/', '$1', $s);
        $s = preg_replace('/\[([^\]]*)\]\{[^}]*\}/', '$1', $s);
        $s = preg_replace('/\*\*(.+?)\*\*/s', '$1', $s);
        $s = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '$1', $s);
        $s = preg_replace('/\\\\([\\\\`*_{}\[\]()#+\-.!"\'])/', '$1', $s);

        return trim($s);
    }
}
