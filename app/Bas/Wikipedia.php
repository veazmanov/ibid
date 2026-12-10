<?php

namespace App\Bas;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Looks up a Wikipedia article for Ibid's "Beyond the text" box, so what it
 * adds from general knowledge rests on something the reader can check.
 * Free API of the Wikimedia Foundation: identified by a User-Agent with a
 * contact address, one request per lookup, answers cached for a week.
 */
class Wikipedia
{
    /** Most characters of an article given to the model. */
    public const MAX_CHARS = 12_000;

    /** The tool Ibid may call before writing `beyond`. */
    public static function tool(): array
    {
        return [
            'name' => 'wikipedia',
            'description' => 'Look up an English Wikipedia article and read its text. Use it only for what you add from general knowledge (`beyond`, or the answer in a chat with no reading): a person, institution, event, term or debate outside the text. Never for what the reading says. One focused query per topic, such as "Warburg Institute" or "Hempel Oppenheim model".',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'What to look up: an article title or a few search words.'],
                ],
                'required' => ['query'],
            ],
        ];
    }

    /** @return array{title: string, url: string, text: string}|null */
    public function lookup(string $query): ?array
    {
        $query = trim(mb_substr($query, 0, 200));
        if ($query === '') {
            return null;
        }

        return Cache::remember('wikipedia:'.sha1(mb_strtolower($query)), now()->addWeek(), function () use ($query) {
            $response = Http::withHeaders(['User-Agent' => 'Ibid/1.0 (https://ibid.vjbe.net; '.config('bas.contact_email').')'])
                ->timeout(8)
                ->get('https://en.wikipedia.org/w/api.php', [
                    'action' => 'query',
                    'format' => 'json',
                    'formatversion' => 2,
                    'generator' => 'search',
                    'gsrsearch' => $query,
                    'gsrlimit' => 1,
                    'prop' => 'extracts|info',
                    'inprop' => 'url',
                    'explaintext' => 1,
                    'redirects' => 1,
                ]);
            $page = $response->successful() ? ($response->json('query.pages.0') ?? null) : null;
            if (! $page || blank($page['extract'] ?? null)) {
                return null;
            }

            return [
                'title' => $page['title'],
                'url' => $page['fullurl'] ?? 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $page['title'])),
                'text' => mb_substr(trim($page['extract']), 0, self::MAX_CHARS),
            ];
        });
    }
}
