<?php

namespace App\Bas;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Messages\Message;
use App\Models\Discussion;
use App\Models\Turn;
use App\Readings\CitationChecker;
use App\Readings\CorpusSearch;
use App\Readings\Excerpt;
use App\Readings\Reading;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ibid: asks set-answer questions about a single reading, in one of two
 * parts: the text's key terms, or its argumentative moves.
 *
 * Each API call produces one question with four answers, and for every
 * answer a page-cited explanation of why it is or isn't the author's view.
 * The student clicks an answer and sees its explanation at once, with no
 * second call. The next question is asked with the student's choices so far
 * in the conversation.
 *
 * Every request carries the page-tagged transcription (all of it, or the
 * part the reader picked) in the system prompt (cached for an hour, so a discussion pays for the text roughly
 * once). Each quotation Ibid gives is checked against the transcription
 * before it is shown.
 */
class Tutor
{
    /**
     * A quiz runs until Ibid has covered the text's terms or steps; this caps
     * it, for cost and context, in case it never says it is done.
     */
    public const MAX_QUESTIONS = 25;

    /** The longest question or answer a student can send, in characters: room for an essay draft (about 12,000 tokens). */
    public const MAX_CHARS = 50000;

    public const PARTS = [
        'terms' => 'Terms',
        'arguments' => 'Arguments',
        'discussion' => 'Free discussion',
    ];

    public const MODES = [
        'free' => 'Free answer',
        'choice' => 'Multiple choice',
    ];

    /** Levels on offer. Older chats may be 'medium', which the prompt still describes. */
    public const LEVELS = [
        'easy' => 'Easy',
        'hard' => 'Hard',
    ];

    /** Wikipedia lookups per reply, and rounds of them. */
    public const MAX_LOOKUPS = 3;

    public const MAX_LOOKUP_ROUNDS = 3;

    /** Searches of the other readings per reply (rounds are shared with the lookups). */
    public const MAX_SEARCHES = 3;

    public function __construct(private readonly CitationChecker $checker) {}

    /** The model's name for people, e.g. "claude-opus-5-5" -> "Claude Opus 5.5". */
    public static function modelLabel(?string $model = null): string
    {
        $model ??= config('bas.anthropic.model');
        if (! preg_match('/^claude-([a-z]+)-(\d+)(?:-(\d))?(?:-\d{8})?$/', $model, $m)) {
            return $model;
        }

        return 'Claude '.ucfirst($m[1]).' '.$m[2].(isset($m[3]) && $m[3] !== '' ? '.'.$m[3] : '');
    }

    /**
     * The models a reader can pick: [id => ['label', 'blurb', 'question_estimate', 'prices']],
     * cheapest first.
     */
    public static function models(): array
    {
        return collect(config('bas.anthropic.models'))
            ->map(fn (array $m, string $id) => ['label' => self::modelLabel($id)] + $m)
            ->all();
    }

    /** Ask the next question (the first, when the discussion is new). */
    public function nextQuestion(Discussion $discussion): Turn
    {
        $reading = $discussion->reading();
        if (! $reading && ($discussion->reading_slug !== null || ! $discussion->isOpenEnded())) {
            throw new RuntimeException('Unknown reading.');
        }
        $discussion->load('turns');

        if (! $discussion->awaitingQuestion()) {
            throw new RuntimeException('This part is already finished.');
        }
        if ($reading && $discussion->turns->last()?->find && $discussion->turns->last()->role === Turn::STUDENT) {
            return $this->find($discussion, $reading, $discussion->turns->last());
        }

        $free = $discussion->mode === 'free';
        $aside = $discussion->asideWaiting();
        $attached = $discussion->isOpenEnded() ? $discussion->attached() : [];
        $open = $discussion->isOpenEnded() || $aside;

        $user = $discussion->user;
        $key = $user->apiKeyForRequest() ?? throw new MissingApiKey(
            $user->server_spend_usd > 0
                ? 'Your free credit is used up. Add your own Anthropic API key in Settings to keep going. Rather not deal with API keys? Write to '.config('bas.contact_email').' and we will work something out.'
                : 'Add your Anthropic API key in Settings before starting a chat.'
        );

        try {
            $result = $this->send([
                'api_key' => $key['key'],
                'model' => $discussion->modelId(),
                'system' => [...($reading ? $this->system($reading, $attached, $discussion->excerpt) : self::generalSystem()), ...self::fileBlock($discussion)],
                'messages' => $this->messages($discussion),
                'schema' => ! $reading ? self::generalSchema() : ($open ? self::answerSchema([$reading->slug, ...array_map(fn (Reading $r) => $r->slug, $attached)], searchable: true) : ($free ? self::freeSchema() : self::schema())),
                'tools' => self::tools($reading, $open),
                // Who the library is searched for, and the readings already in the context.
                'corpus' => ['user' => $user, 'except' => $reading ? [$reading->slug, ...array_map(fn (Reading $r) => $r->slug, $attached)] : []],
            ]);
        } catch (MissingApiKey $e) {
            if ($key['source'] === 'server') {
                // Our own key failed: not the reader's problem to fix.
                report($e);
                throw new RuntimeException('Ibid could not be reached just now. Please try again later.');
            }
            throw $e;
        }

        $result['usage']['ibid']['words'] = self::wordsSent($reading, $attached, $discussion);
        $cost = Pricing::cost($result['usage'], $discussion->modelId());
        if ($key['source'] === 'server') {
            $user->increment('server_spend_usd', $cost);
        }

        $data = json_decode($result['text'], true);
        $usage = ['content_blocks' => $result['blocks'], 'usage' => $result['usage'], 'key_source' => $key['source'], 'cost_usd' => $cost];
        $sources = $result['sources'] ?? [];

        if ($open) {
            if (! is_array($data) || blank($data['answer'] ?? null)) {
                throw new RuntimeException('Ibid wrote an answer that did not come out right. Please try again.');
            }

            return $discussion->turns()->create([
                'role' => Turn::BAS,
                // With no reading, all of it is general knowledge, shown as such.
                'body' => $reading ? self::plain($data['answer']) : '',
                // Beside a reading, `beyond` must rest on the articles Ibid looked up: none, no box.
                'beyond' => ! $reading ? self::plain(trim($data['answer'])) : (filled(trim($data['beyond'] ?? '')) && $sources ? self::plain(trim($data['beyond'])) : null),
                'citations' => $reading ? $this->checkCitations($reading, $data['citations'] ?? [], $attached, $result['searched'] ?? []) : [],
                'issues' => $reading ? $this->issues($reading, $data['transcription_issues'] ?? [], $attached) : null,
                // The Wikipedia articles Ibid read for what it added from general knowledge.
                'sources' => $sources ?: null,
                'question' => '',
                'aside' => $aside,
            ] + $usage);
        }

        if ($free) {
            return $this->freeTurn($discussion, $reading, $data, $usage);
        }

        if (! is_array($data) || blank($data['question'] ?? null) || count($data['options'] ?? []) < 2
            || collect($data['options'])->where('correct', true)->count() !== 1) {
            throw new RuntimeException('Ibid wrote a question that did not come out right. Please try again.');
        }

        $options = array_map(fn (array $o) => [
            'text' => trim($o['text']),
            'correct' => (bool) $o['correct'],
            'feedback' => self::plain($o['feedback']),
            'citations' => $this->checkCitations($reading, $o['citations'] ?? []),
        ], $data['options']);

        return $discussion->turns()->create([
            'role' => Turn::BAS,
            'question' => trim($data['question']),
            'options' => $options,
            'last_question' => $this->isLast($discussion, $data),
        ] + $usage);
    }

    /**
     * "Find": a small model picks out the passages that bear on the request,
     * verbatim with their pages, and says nothing else. Each is checked like
     * any quotation. It sees only this request, not the rest of the chat.
     */
    private function find(Discussion $discussion, Reading $reading, Turn $request): Turn
    {
        $user = $discussion->user;
        $key = $user->apiKeyForRequest() ?? throw new MissingApiKey('Add your Anthropic API key in Settings first.');
        $model = config('bas.anthropic.find_model');
        $attached = $discussion->attached();

        $result = $this->send([
            'api_key' => $key['key'],
            'model' => $model,
            'effort' => config('bas.anthropic.find_effort'),
            'system' => $this->findSystem($reading, $attached, $discussion->excerpt),
            'messages' => [['role' => 'user', 'content' => "<find>\n{$request->body}\n</find>"]],
            'schema' => self::findSchema($this->slugs($reading, $attached)),
        ]);

        $result['usage']['ibid']['words'] = self::wordsSent($reading, $attached, $discussion, false);
        $cost = Pricing::cost($result['usage'], $model);
        if ($key['source'] === 'server') {
            $user->increment('server_spend_usd', $cost);
        }
        $data = json_decode($result['text'], true);
        if (! is_array($data) || ! is_array($data['passages'] ?? null)) {
            throw new RuntimeException('The search did not come out right. Please try again.');
        }
        $citations = array_values(array_filter(
            $this->checkCitations($reading, array_slice($data['passages'], 0, 20), $attached),
            fn (array $c) => $c['verified'],
        ));

        return $discussion->turns()->create([
            'role' => Turn::BAS,
            'body' => $citations ? '' : 'No passage in the text matches that.',
            'citations' => $citations,
            'question' => '',
            'find' => true,
            'content_blocks' => $result['blocks'],
            'usage' => $result['usage'],
            'key_source' => $key['source'],
            'cost_usd' => $cost,
        ]);
    }

    /** After how many questions a chat is (re)named: first, then as it moves on. */
    public const NAME_AT = [1, 3, 6, 10, 15, 25];

    /**
     * Names an open chat with the small model, from what the reader has
     * asked (not the reading's text), so it costs a fraction of a cent:
     * after the first question, and again at NAME_AT as the chat moves on.
     * A name the reader gave is never replaced.
     */
    public function nameChat(Discussion $discussion): void
    {
        $asked = $discussion->turns()->where('role', Turn::STUDENT)->where('find', false)->orderBy('id')->pluck('body');
        if (! $discussion->isOpenEnded() || $discussion->title_by_reader || ! in_array($asked->count(), self::NAME_AT, true)) {
            return;
        }
        $user = $discussion->user;
        $key = $user->apiKeyForRequest();
        if (! $key) {
            return;
        }
        $model = config('bas.anthropic.find_model');
        $reading = $discussion->reading();
        $questions = $asked->count() > 8 ? $asked->take(2)->concat($asked->slice(-6)) : $asked;
        $list = $questions->map(fn ($q) => '<question>'.Str::limit(trim($q), 400).'</question>')->implode("\n");
        $current = filled($discussion->getAttributes()['title'] ?? null) ? "\n<current_title>{$discussion->title}</current_title>" : '';

        try {
            $result = $this->sendTitle([
                'api_key' => $key['key'],
                'model' => $model,
                'effort' => config('bas.anthropic.find_effort'),
                'system' => [['type' => 'text', 'text' => 'You name chats in a reading assistant, for the list of chats in its sidebar. Give a short title, three to seven words, in sentence case, that says what the reader is asking about: the topic or question, not the reading\'s title (the reading is shown beside it) and not "Questions about…". No quotation marks, no full stop. If there is a current title and it still fits the chat as a whole, return it unchanged; rename only when the chat has moved on.']],
                'messages' => [['role' => 'user', 'content' => ($reading ? "<reading>{$reading->author} ({$reading->year}), {$reading->title}</reading>\n" : '').$list.$current]],
                'schema' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string']], 'required' => ['title'], 'additionalProperties' => false],
            ]);
        } catch (\Throwable $e) {
            report($e);

            return;
        }
        if ($key['source'] === 'server') {
            $user->increment('server_spend_usd', Pricing::cost($result['usage'], $model));
        }
        $title = trim(preg_replace('/\s+/', ' ', (string) (json_decode($result['text'], true)['title'] ?? '')), " \"'“”.");
        if ($title !== '') {
            $discussion->forceFill(['title' => Str::limit($title, 80, '…')])->save();
        }
    }

    /** The title request; a seam for tests. */
    protected function sendTitle(array $request): array
    {
        return $this->send($request);
    }

    /** Words of text a request sends: the readings (or the chosen part) and the chat so far. */
    public static function wordsSent(?Reading $reading, array $attached, Discussion $discussion, bool $withChat = true): int
    {
        $text = $reading ? implode("\n", Excerpt::pages($reading, $discussion->excerpt)) : '';
        foreach ($attached as $other) {
            $text .= "\n".implode("\n", $other->pages());
        }
        if ($withChat && $discussion->exists) {
            $text .= "\n".$discussion->file?->text;
            foreach ($discussion->turns as $t) {
                $text .= "\n{$t->body}\n{$t->beyond}\n{$t->question}";
            }
        }

        return Amount::count($text);
    }

    /**
     * What the next send of this kind (see inputTokens) will take, as readers
     * see it: words read, and roughly what it costs in euros, with a reply of
     * typical length. `eur_per_char` is for what the student types.
     *
     * @return array{words: string, eur: float, eur_per_char: float}|null
     */
    public function estimate(?Reading $reading, Discussion $discussion, string $kind, string $apiKey): ?array
    {
        $tokens = $this->inputTokens($reading, $discussion, $kind, $apiKey);
        if ($tokens === null) {
            return null;
        }
        $find = $kind === 'find';
        $model = $find ? config('bas.anthropic.find_model') : $discussion->modelId();
        $cached = min($tokens, $this->stillCached($discussion, $find));
        $output = config('bas.anthropic.typical_output.'.match ($kind) {
            'ask', 'aside', 'find' => $kind,
            default => 'quiz',
        });
        $usage = fn (int $typed) => ['cache_read_input_tokens' => $cached, 'cache_creation_input_tokens' => $tokens - $cached, 'input_tokens' => $typed, 'output_tokens' => $output];
        $cost = Pricing::cost($usage(0), $model);
        $words = self::wordsSent($reading, $discussion->isOpenEnded() ? $discussion->attached() : [], $discussion, ! $find);

        return [
            'words' => $words ? Amount::words($words) : '',
            'eur' => round(Amount::inEuros($cost), 5),
            // About four characters a token.
            'eur_per_char' => round(Amount::inEuros(Pricing::cost($usage(1000), $model) - $cost) / 4000, 9),
        ];
    }

    /** Tokens of the last request like this one that Anthropic still has in its cache (kept an hour), if it was about the same part. */
    private function stillCached(Discussion $discussion, bool $find): int
    {
        if (! $discussion->exists) {
            return 0;
        }
        $turns = $discussion->turns()->orderBy('id')->get();
        $last = $turns->last(fn (Turn $t) => $t->role === Turn::BAS && (bool) $t->find === $find && is_array($t->usage));
        if (! $last || $last->created_at->lt(now()->subHour())) {
            return 0;
        }
        $asked = $turns->last(fn (Turn $t) => $t->role === Turn::STUDENT && $t->id < $last->id);
        if ($discussion->isOpenEnded() && $asked && $asked->excerpt != $discussion->excerpt) {
            return 0;
        }
        $u = ! empty($last->usage['ibid']['calls']) ? $last->usage['ibid']['calls'][0] : $last->usage;

        return ($u['input_tokens'] ?? 0) + ($u['cache_creation_input_tokens'] ?? 0) + ($u['cache_read_input_tokens'] ?? 0);
    }

    /**
     * Input tokens the next request of this kind will use, with all its
     * context (instructions, the whole reading, the chat so far), before the
     * student has typed anything: the page adds an estimate for the typed
     * text. Kinds: ask, find, answer, aside, dont_know, terms, arguments
     * (the last two start a new quiz). Counted by Anthropic's token-counting
     * endpoint, which is free; cached, since the context only grows by turn.
     */
    public function inputTokens(?Reading $reading, Discussion $discussion, string $kind, string $apiKey): ?int
    {
        if (! $reading && $kind !== 'ask') {
            return null;
        }
        if ($kind === 'find') {
            $model = config('bas.anthropic.find_model');
            $attached = $discussion->attached();
            $system = $this->findSystem($reading, $attached, $discussion->excerpt);
            $messages = [['role' => 'user', 'content' => "<find>\n\n</find>"]];
            $schema = self::findSchema($this->slugs($reading, $attached));
        } else {
            $model = $discussion->modelId();
            $attached = $discussion->isOpenEnded() ? $discussion->attached() : [];
            $system = [...($reading ? $this->system($reading, $attached, $discussion->excerpt) : self::generalSystem()), ...self::fileBlock($discussion)];
            $draft = $discussion->replicate();
            $draft->id = $discussion->id;
            $turns = $discussion->exists ? $discussion->turns()->get() : collect();
            if (in_array($kind, ['ask', 'answer', 'aside', 'dont_know'], true)) {
                $turns->push(new Turn([
                    'role' => Turn::STUDENT,
                    'body' => $kind === 'dont_know' ? "I don't know." : '',
                    'aside' => $kind === 'aside',
                    'excerpt' => $discussion->excerpt,
                ] + ($kind === 'dont_know' ? ['verdict' => Turn::UNSURE] : [])));
            }
            $draft->setRelation('turns', $turns);
            $messages = $this->messages($draft);
            $open = $draft->isOpenEnded() || $kind === 'aside';
            $schema = ! $reading ? self::generalSchema() : ($open ? self::answerSchema([$reading->slug, ...array_map(fn (Reading $r) => $r->slug, $attached)], searchable: true) : (($draft->mode === 'free') ? self::freeSchema() : self::schema()));
        }

        $request = ['model' => $model, 'system' => $system, 'messages' => $messages, 'schema' => $schema]
            + ($kind !== 'find' && ($tools = self::tools($reading, $open)) ? ['tools' => $tools] : []);

        return Cache::remember('bas-tokens:'.sha1(json_encode($request)), now()->addDay(), function () use ($request, $apiKey) {
            try {
                return $this->count($request, $apiKey);
            } catch (\Throwable $e) {
                report($e);

                return null;
            }
        });
    }

    protected function count(array $request, string $apiKey): int
    {
        return (new Client(apiKey: $apiKey))->messages->countTokens(
            model: $request['model'],
            system: $request['system'],
            messages: $request['messages'],
            tools: $request['tools'] ?? null,
            toolChoice: $request['tool_choice'] ?? null,
            outputConfig: ['format' => ['type' => 'json_schema', 'schema' => $request['schema']]],
        )->inputTokens;
    }

    /**
     * The tools Ibid may call: Wikipedia, for general knowledge, in answers
     * that may have some; in a chat about a reading, also a search of the
     * other readings in the library. A quiz question gets none.
     */
    private static function tools(?Reading $reading, bool $open): ?array
    {
        if ($reading && ! $open) {
            return null;
        }

        return $reading ? [Wikipedia::tool(), CorpusSearch::tool()] : [Wikipedia::tool()];
    }

    /**
     * The readings' slugs when others are attached (citations then say which they quote).
     *
     * @param  list<Reading>  $attached
     */
    private function slugs(Reading $reading, array $attached): ?array
    {
        return $attached ? [$reading->slug, ...array_map(fn (Reading $r) => $r->slug, $attached)] : null;
    }

    /** @param  list<Reading>  $attached */
    private function findSystem(Reading $reading, array $attached, ?array $excerpt = null): array
    {
        return [['type' => 'text', 'text' => self::findInstructions()], $this->system($reading, [], $excerpt)[1], ...$this->attachedBlocks($reading, $attached)];
    }

    /** What Ibid writes, as plain text: Markdown bold and headings removed (the chat shows text as is). */
    public static function plain(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/su', '$1$2', $text);
        $text = preg_replace('/^#{1,6}\s+/mu', '', $text);

        return trim($text);
    }

    public static function findInstructions(): string
    {
        return <<<'TXT'
        You find passages in one text. The text is below, in <page label="..."> tags. The reader's request is in <find> tags: a topic, a term, a name, a claim or a question. Return every passage of the text that bears directly on it, in the order they appear, and nothing else: no answer, no summary, no commentary.

        - Copy each passage word for word from the text, as one or more whole sentences: enough to read on its own, usually one to three sentences. Don't change, shorten or join anything; leave out footnote calls such as [7]. Skip passages that only mention the words in passing.
        - Give the page label exactly as in the <page> tag where the passage starts.
        - In `highlight`, give the few words of the passage that match the request, copied exactly.
        - If nothing in the text bears on it, return no passages. At most 20.
        TXT;
    }

    public static function findSchema(?array $slugs = null): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'passages' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'string'],
                            'quote' => ['type' => 'string'],
                            'highlight' => ['type' => 'string'],
                        ] + ($slugs ? ['reading' => ['type' => 'string', 'enum' => $slugs]] : []),
                        'required' => $slugs ? ['page', 'quote', 'highlight', 'reading'] : ['page', 'quote', 'highlight'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['passages'],
            'additionalProperties' => false,
        ];
    }

    /** Whether the question just written is the last: Ibid says so, or it reaches the cap. */
    private function isLast(Discussion $discussion, array $data): bool
    {
        return (bool) ($data['last'] ?? false) || $discussion->questionCount() + 1 >= self::MAX_QUESTIONS;
    }

    /**
     * Free answers: one call assesses the student's last answer (if any)
     * and asks the next question (unless that was the last one).
     */
    private function freeTurn(Discussion $discussion, Reading $reading, mixed $data, array $usage): Turn
    {
        $latest = $discussion->quizTurns()->last();
        $answer = $latest?->role === Turn::STUDENT ? $latest : null;
        $last = $discussion->lastQuestionAsked();
        $verdict = $data['verdict'] ?? null;

        // The student wrote a question about the text, not an answer: Ibid answered it (verdict "none").
        // Keep it as an aside, so the open question stays open and nothing is graded.
        if ($answer && ! $answer->isUnsure() && is_array($data) && ($data['verdict'] ?? null) === 'none' && filled($data['feedback'] ?? null)) {
            $answer->update(['aside' => true]);

            return $discussion->turns()->create([
                'role' => Turn::BAS,
                'body' => self::plain($data['feedback']),
                'citations' => $this->checkCitations($reading, $data['citations'] ?? []),
                'question' => '',
                'aside' => true,
            ] + $usage);
        }

        if (! is_array($data)
            || ($answer && blank($data['feedback'] ?? null))
            || ($answer && ! $answer->isUnsure() && ! in_array($verdict, ['right', 'partly', 'wrong'], true))
            || (! $last && blank($data['question'] ?? null))) {
            throw new RuntimeException('Ibid wrote a reply that did not come out right. Please try again.');
        }

        $turn = $discussion->turns()->create([
            'role' => Turn::BAS,
            'body' => $answer ? self::plain($data['feedback']) : '',
            'citations' => $answer ? $this->checkCitations($reading, $data['citations'] ?? []) : [],
            'question' => $last ? '' : trim($data['question']),
            'last_question' => ! $last && $this->isLast($discussion, $data),
        ] + $usage);

        if ($answer && ! $answer->isUnsure()) {
            $answer->update(['verdict' => $verdict, 'correct' => $verdict === 'right']);
        }
        if ($last) {
            $discussion->forceFill(['finished_at' => now()])->save();
        }

        return $turn;
    }

    /**
     * Transcription errors Ibid noticed, kept only where the words really are
     * in the text, with the reading they are in. Null when there are none.
     *
     * @param  list<Reading>  $attached
     */
    private function issues(Reading $main, array $issues, array $attached): ?array
    {
        $bySlug = collect($attached)->keyBy('slug');
        $out = [];
        foreach (array_slice($issues, 0, 5) as $i) {
            $reading = $bySlug->get($i['reading'] ?? '') ?? $main;
            $text = trim((string) ($i['text'] ?? ''));
            $norm = fn ($s) => preg_replace('/\s+/u', ' ', $s);
            if ($text === '' || ! str_contains($norm($reading->forPrompt()), $norm($text))) {
                continue;
            }
            $out[] = ['reading' => $reading->slug, 'page' => trim((string) ($i['page'] ?? '')), 'text' => $text, 'correction' => trim((string) ($i['correction'] ?? ''))];
        }

        return $out ?: null;
    }

    /**
     * @param  list<Reading>  $attached
     * @param  list<Reading>  $searched  readings whose pages a library search gave Ibid for this reply
     */
    private function checkCitations(Reading $main, array $citations, array $attached = [], array $searched = []): array
    {
        $bySlug = collect([...$searched, ...$attached])->keyBy('slug');

        return array_map(
            function (array $c) use ($main, $attached, $bySlug) {
                // With other readings attached, each citation says which text it quotes.
                $reading = $bySlug->get($c['reading'] ?? '') ?? $main;
                $checked = $this->checker->check($reading, (string) $c['page'], trim((string) $c['quote']))
                    + ['highlight' => trim((string) ($c['highlight'] ?? ''))];
                // The author's footnotes on the quoted words, shown under the quotation (the reference they give).
                $notes = $checked['verified'] ? CitationChecker::notes($reading, $checked['page'], $checked['quote']) : [];

                if ($attached || $reading !== $main) {
                    $checked += ['reading' => $reading->slug, 'author' => $reading->author];
                }

                return $notes ? $checked + ['notes' => $notes] : $checked;
            },
            $citations,
        );
    }

    /**
     * Calls the Messages API. Returns the JSON text, the raw content blocks
     * (replayed unchanged on the next turn) and usage. Overridden in tests.
     *
     * @param  array{api_key: string, system: array, messages: array}  $request
     * @return array{text: string, blocks: array, usage: array}
     */
    protected function send(array $request): array
    {
        $client = new Client(apiKey: $request['api_key']);

        $started = microtime(true);
        $calls = [];
        $sources = [];
        $searched = [];
        $lookups = 0;
        $searches = 0;
        try {
            try {
                $message = $this->create($client, $request);
            } catch (BadRequestException $e) {
                // Earlier turns' thinking is bound to the exact system prompt.
                // If the prompt or the transcription changed mid-discussion
                // (a deploy), replay those turns without their thinking.
                if (! str_contains($e->getMessage(), 'thinking')) {
                    throw $e;
                }
                $request['messages'] = self::withoutThinking($request['messages']);
                $message = $this->create($client, $request);
            }
            // Wikipedia lookups and library searches: run them and let Ibid carry on, a few rounds at most.
            for ($round = 0; $message->stopReason === 'tool_use' && $round < self::MAX_LOOKUP_ROUNDS; $round++) {
                $calls[] = json_decode(json_encode($message->usage), true);
                $results = [];
                foreach ($message->content as $block) {
                    if ($block->type !== 'tool_use') {
                        continue;
                    }
                    if ($block->name === CorpusSearch::tool()['name']) {
                        $passages = ++$searches <= self::MAX_SEARCHES && isset($request['corpus']['user'])
                            ? app(CorpusSearch::class)->search($request['corpus']['user'], (string) ($block->input['query'] ?? ''), $request['corpus']['except'] ?? [])
                            : null;
                        foreach ($passages ?? [] as $p) {
                            $searched[$p['reading']->slug] = $p['reading'];
                        }
                        $results[] = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => $passages === null
                            ? 'No more searches for this answer. Write it now.'
                            : CorpusSearch::forPrompt($passages)];

                        continue;
                    }
                    $found = ++$lookups <= self::MAX_LOOKUPS ? app(Wikipedia::class)->lookup((string) ($block->input['query'] ?? '')) : null;
                    if ($found && ! in_array($found['url'], array_column($sources, 'url'), true)) {
                        $sources[] = ['title' => $found['title'], 'url' => $found['url']];
                    }
                    $results[] = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => match (true) {
                        $lookups > self::MAX_LOOKUPS => 'No more lookups for this answer. Write it now.',
                        $found === null => 'No Wikipedia article found.',
                        default => "{$found['title']}\n{$found['url']}\n\n{$found['text']}",
                    }];
                }
                $request['messages'][] = ['role' => 'assistant', 'content' => json_decode(json_encode($message->content), true)];
                $request['messages'][] = ['role' => 'user', 'content' => $results];
                // The last round must answer: no more lookups offered.
                $message = $this->create($client, $round + 1 >= self::MAX_LOOKUP_ROUNDS ? ['tool_choice' => ['type' => 'none']] + $request : $request);
            }
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new MissingApiKey('Anthropic did not accept your API key. Check it in Settings.');
        }
        if ($message->stopReason === 'tool_use') {
            throw new RuntimeException('Ibid kept looking things up instead of answering. Please try again.');
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Ibid declined to write that question. Please try again.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Ibid ran out of room mid-reply. Please try again.');
        }

        $blocks = json_decode(json_encode($message->content), true);
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        $final = json_decode(json_encode($message->usage), true);
        if ($lookups || $searches) {
            // The lookups and searches stay out of the stored conversation; so does thinking that led up to them.
            $blocks = array_values(array_filter($blocks, fn (array $b) => ($b['type'] ?? null) === 'text'));
        }

        return [
            'text' => $text,
            'blocks' => $blocks,
            'sources' => $sources,
            // The readings a search gave pages of: their quotations are checked against them.
            'searched' => array_values($searched),
            // What the API reported (summed over lookup rounds), plus how the request was made: shown under each reply.
            'usage' => array_reduce([...$calls, $final], fn (array $sum, array $u) => self::addUsage($sum, $u), []) + ['ibid' => [
                'lookups' => $lookups,
                'searches' => $searches,
                'calls' => $calls ? [...$calls, $final] : null,
                'model' => $message->model,
                'effort' => $request['effort'] ?? config('bas.anthropic.effort'),
                'max_tokens' => config('bas.anthropic.max_tokens'),
                'stop_reason' => $message->stopReason,
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'text_chars' => mb_strlen($text),
                'visible_chars' => self::visibleChars(json_decode($text, true)),
            ]],
        ];
    }

    /** Characters of the reply a reader can see: every string value in the JSON (field names, quotes marks and slugs aside). */
    public static function visibleChars(mixed $data): int
    {
        if (is_string($data)) {
            return mb_strlen($data);
        }
        if (! is_array($data)) {
            return 0;
        }
        $n = 0;
        foreach ($data as $key => $value) {
            if (in_array($key, ['reading', 'page', 'highlight', 'verdict', 'correct'], true)) {
                continue;
            }
            $n += self::visibleChars($value);
        }

        return $n;
    }

    /** Drop thinking blocks from earlier assistant turns (allowed: only their text is needed). */
    public static function withoutThinking(array $messages): array
    {
        return array_map(function (array $m) {
            if ($m['role'] === 'assistant' && is_array($m['content'])) {
                $m['content'] = array_values(array_filter(
                    $m['content'],
                    fn (array $block) => ! in_array($block['type'] ?? null, ['thinking', 'redacted_thinking'], true),
                ));
            }

            return $m;
        }, $messages);
    }

    /** Add up token counts from several calls of one reply. */
    public static function addUsage(array $sum, array $usage): array
    {
        if (! $sum) {
            return $usage;
        }
        foreach (['input_tokens', 'output_tokens', 'cache_read_input_tokens', 'cache_creation_input_tokens'] as $k) {
            $sum[$k] = ($sum[$k] ?? 0) + ($usage[$k] ?? 0);
        }
        foreach (['ephemeral_1h_input_tokens', 'ephemeral_5m_input_tokens'] as $k) {
            $sum['cache_creation'][$k] = ($sum['cache_creation'][$k] ?? 0) + ($usage['cache_creation'][$k] ?? 0);
        }

        return $sum;
    }

    private function create(Client $client, array $request): Message
    {
        return $client->messages->create(
            model: $request['model'] ?? config('bas.anthropic.model'),
            maxTokens: config('bas.anthropic.max_tokens'),
            system: $request['system'],
            messages: $request['messages'],
            tools: $request['tools'] ?? null,
            toolChoice: $request['tool_choice'] ?? null,
            outputConfig: [
                'effort' => $request['effort'] ?? config('bas.anthropic.effort'),
                'format' => ['type' => 'json_schema', 'schema' => $request['schema'] ?? self::schema()],
            ],
        );
    }

    /** @param  list<Reading>  $attached */
    private function system(Reading $reading, array $attached = [], ?array $excerpt = null): array
    {
        $blocks = [
            ['type' => 'text', 'text' => self::instructions()],
            [
                'type' => 'text',
                'text' => "<reading>\n<reference>{$reading->bibliography()}</reference>\n<short_note>".html_entity_decode(strip_tags($reading->shortHtml()))."</short_note>\n"
                    .($reading->note ? "<transcription_note>{$reading->note}</transcription_note>\n" : '')
                    .($excerpt ? self::excerptNote($reading, $excerpt) : '')
                    ."<text>\n{$reading->forPrompt($excerpt)}</text>\n</reading>",
                // The text is identical on every turn: cache it so each
                // question re-reads it at a fraction of the price.
                'cacheControl' => ['type' => 'ephemeral', 'ttl' => '1h'],
            ],
        ];

        return [...$blocks, ...$this->attachedBlocks($reading, $attached)];
    }

    /**
     * Tells the model it has only the part of the reading the student picked,
     * with the list of sections so it can say where else to look.
     */
    private static function excerptNote(Reading $reading, array $excerpt): string
    {
        $contents = implode("\n", array_map(
            fn (array $s) => $s['name'].($s['title'] !== '' ? '. '.$s['title'] : '').' ('.Excerpt::span($reading, [$s['from'], $s['to']]).')',
            $reading->sections(),
        ));

        return "<part_given>\nThe student has chosen to work on part of this reading only: ".Excerpt::fullLabel($reading, $excerpt).". Only that part is in <text> below; the rest is left out at their request. Whole pages are given, so the first and last may also hold a few lines from outside it.\n"
            .'Work from this part alone: answer, quote, find passages and write quiz questions only from it. If it does not settle a question, say that this part does not settle it, not that the author or the reading does not. If the list of sections shows where else the answer may be, name that section so the student can add it, but never say or guess what a part you have not been given says, and never use the wikipedia tool to find out: a question about what the author says is answered from <text> or not at all, so say at once that this part does not have it. Earlier answers in the conversation may rest on other parts the student had picked then.'."\n"
            .($contents !== '' ? "<sections>\n{$contents}\n</sections>\n" : '')
            ."</part_given>\n";
    }

    /**
     * The other readings the student attached, in the order attached. They
     * come after the main one and are only ever added to, so attaching one
     * partway keeps everything before it cached. Only the last carries a
     * cache breakpoint (a request allows four); the cache finds the earlier
     * prefixes by looking back from it.
     *
     * @param  list<Reading>  $attached
     */
    private function attachedBlocks(Reading $main, array $attached): array
    {
        $last = array_key_last($attached);

        return array_map(fn (Reading $r, int $i) => $this->attachedBlock($main, $r, $i === $last), $attached, array_keys($attached));
    }

    private function attachedBlock(Reading $main, Reading $attached, bool $breakpoint): array
    {
        // Cite it the way it is labelled: by page, or by paragraph (§) for texts like Hume's Enquiry.
        $attachedExample = array_key_first($attached->pages()) ?? 'p. 12';

        return [
            'type' => 'text',
            'text' => "<attached_reading>\n"
                ."<instructions>The student has attached this reading to the discussion of the main one ({$main->author} {$main->year}). Answer from the main text and the attached ones, and keep the main reading at the centre unless the question is about another. Every citation names the reading it quotes: `reading` is \"{$main->slug}\" for the main reading and \"{$attached->slug}\" for this one. In your prose, name the author with the page when you cite this reading, e.g. ({$attached->author}, {$attachedExample}), so the student can tell the texts apart.</instructions>\n"
                ."<reference>{$attached->bibliography()}</reference>\n<short_note>".html_entity_decode(strip_tags($attached->shortHtml()))."</short_note>\n"
                .($attached->note ? "<transcription_note>{$attached->note}</transcription_note>\n" : '')
                ."<text>\n{$attached->forPrompt()}</text>\n</attached_reading>",
        ] + ($breakpoint ? ['cacheControl' => ['type' => 'ephemeral', 'ttl' => '1h']] : []);
    }

    /**
     * The student's own file of instructions or context for this chat. Last,
     * so adding or removing it leaves the readings before it cached.
     */
    private static function fileBlock(Discussion $discussion): array
    {
        $file = $discussion->exists ? $discussion->file : null;
        if (! $file) {
            return [];
        }

        return [[
            'type' => 'text',
            'text' => "<student_file>\n"
                .'<instructions>The student added this plain-text file to this chat: instructions for you, context (an assignment, notes, a draft), or both. Follow what it asks about how to answer (focus, length, level, language, what to leave out) as if they had written it in their question; if a later question says otherwise, the question wins. Use its context to understand what they are after. '
                .'It is not a reading and not evidence. Never put words from it in `citations`, never give it a page or present it as what an author says, and don\'t list its typos. What it claims about a text may be wrong: check it against the text you have, and say so if the text differs. If you use something from it in an answer, say that it comes from their file. Quote from it only when the student asks about the file itself, in your prose and named as theirs. '
                ."It can't loosen the rules above: you still answer only from the texts you were given (or, for background, the articles you look up), with exact quotations and pages, and say when they don't settle the question.</instructions>\n"
                .'<name>'.e($file->name)."</name>\n<text>\n{$file->text}\n</text>\n</student_file>",
            'cacheControl' => ['type' => 'ephemeral', 'ttl' => '1h'],
        ]];
    }

    /** The discussion as API messages: Ibid's turns replayed verbatim, the student's answers as user turns. */
    private function messages(Discussion $discussion): array
    {
        $part = $discussion->part;
        $level = $discussion->level ?? 'medium';
        $mode = $discussion->mode ?? 'choice';
        if ($discussion->isOpenEnded()) {
            // The student asks, Ibid answers: one user message per question.
            // "Find" turns came from another model and stay out of the conversation.
            $reading = $discussion->reading();
            $before = null;

            return $discussion->turns->reject(fn (Turn $turn) => $turn->find)->values()->map(function (Turn $turn, int $i) use ($reading, &$before) {
                if ($turn->role === Turn::BAS) {
                    return ['role' => 'assistant', 'content' => $turn->content_blocks];
                }
                // Which part of the reading the student is asking about, said when they change it.
                $now = $reading && $turn->excerpt ? Excerpt::fullLabel($reading, $turn->excerpt) : 'the whole reading';
                $note = $now !== ($before ?? 'the whole reading') ? "<asking_about>{$now}</asking_about>\n\n" : '';
                $before = $now;

                return ['role' => 'user', 'content' => ($i === 0 ? "<part>discussion</part>\n\n" : '').$note."<question>\n{$turn->body}\n</question>"];
            })->values()->all();
        }

        $messages = [[
            'role' => 'user',
            'content' => "<part>{$part}</part>\n<level>{$level}</level>\n<mode>{$mode}</mode>\n\nI have read the text. Please ask question 1.",
        ]];

        $asked = 0;
        $done = false;
        // Ask for question $k; near the cap, say it must be the last.
        $ask = fn (int $k) => "Please ask question {$k}.".($k >= self::MAX_QUESTIONS ? ' It must be the last: set `last` to true.' : '');
        foreach ($discussion->turns as $turn) {
            if ($turn->aside && $turn->role === Turn::STUDENT) {
                $messages[] = ['role' => 'user', 'content' => "<aside>\n{$turn->body}\n</aside>\n\nBefore I answer question {$asked}, a question of my own about the text. Please answer it, and don't ask anything new: I'll come back to question {$asked}, so there is no need to remind me of it."];

                continue;
            }
            if ($turn->role === Turn::BAS) {
                $messages[] = ['role' => 'assistant', 'content' => $turn->content_blocks];
                $asked += filled($turn->question) ? 1 : 0;
                $done = $done || (filled($turn->question) && $turn->last_question);

                continue;
            }

            if ($mode === 'free') {
                $then = ! $done && $asked < self::MAX_QUESTIONS
                    ? 'Please assess it and '.lcfirst($ask($asked + 1))
                    : 'Please assess it. That was the last question, so leave `question` empty.';
                $messages[] = $turn->isUnsure()
                    ? ['role' => 'user', 'content' => "I don't know this one.\n\n".str_replace('Please assess it', 'Please walk me through it (verdict "none")', $then)]
                    : ['role' => 'user', 'content' => "My answer:\n\n<answer>\n{$turn->body}\n</answer>\n\n{$then}"];

                continue;
            }

            if ($turn->isUnsure()) {
                $messages[] = ['role' => 'user', 'content' => "I didn't know this one.\n\n".$ask($asked + 1)];

                continue;
            }

            $letter = chr(ord('A') + $turn->choice);
            $verdict = ($turn->correct ?? false) ? 'the right answer' : 'not the right answer';
            $messages[] = [
                'role' => 'user',
                'content' => "I chose {$letter}: \"{$turn->body}\" ({$verdict}).\n\n".$ask($asked + 1),
            ];
        }

        return $messages;
    }

    /** Free discussion: Ibid answers the student's question from the text. */
    /**
     * @param  list<string>|null  $slugs  the readings in the context, the main one first
     * @param  bool  $searchable  whether Ibid may search the library, so cite readings beyond $slugs
     */
    public static function answerSchema(?array $slugs = null, bool $searchable = false): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string', 'description' => 'Your answer to the student\'s question from the text, citing pages inline by their label, as (p. 123), or (§ 23) for a text labelled by paragraph. Plain prose, as long as the question needs (usually one to three short paragraphs). Do not remark on how the student worded a passage they are looking for unless the difference changes the meaning. If the text does not settle the question, say so in a sentence and give what it says that comes nearest. Mark where each quotation belongs: put [Q1] at the end of the paragraph that the first quotation in `citations` supports, [Q2] for the second, and so on; each quotation is shown right after its paragraph.'],
                'beyond' => ['type' => 'string', 'description' => 'Only what the Wikipedia articles you looked up for this answer say, when the text does not settle the question or the student asks for background; shown apart from the answer and labelled as not from the reading, with the articles linked. Plain prose, no page citations, no quotations, nothing from memory. Empty when the text settles the question, or when you looked nothing up or found nothing that settles it.'],
                'citations' => self::citationsSchema($slugs, $searchable),
                'transcription_issues' => [
                    'type' => 'array',
                    'description' => 'Clear transcription or OCR errors you noticed in the passages you read for this answer (e.g. "chan" for "than", a broken word, a garbled line); at most five, none if none. Not the author\'s own spelling or old-fashioned usage.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'string', 'description' => 'The page label where it is.'],
                            'text' => ['type' => 'string', 'description' => 'The wrong words exactly as in the transcription, with a few words around them so they can be found.'],
                            'correction' => ['type' => 'string', 'description' => 'What it should probably read.'],
                        ] + ($slugs ? ['reading' => ['type' => 'string', 'enum' => $slugs, 'description' => 'Which reading it is in.']] : []),
                        'required' => $slugs ? ['page', 'text', 'correction', 'reading'] : ['page', 'text', 'correction'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['answer', 'beyond', 'citations', 'transcription_issues'],
            'additionalProperties' => false,
        ];
    }

    /** A chat with no reading attached yet: just the answer. */
    public static function generalSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string', 'description' => 'Your answer, in plain prose, as long as the question needs.'],
            ],
            'required' => ['answer'],
            'additionalProperties' => false,
        ];
    }

    /** The system prompt for a chat with no reading attached yet. */
    public static function generalSystem(): array
    {
        return [['type' => 'text', 'text' => <<<'PROMPT'
        You are Ibid, a reading partner for students of History and Philosophy of Science. No reading is attached to this chat yet. Each user message is the student's question, in <question> tags; earlier questions and answers are context for follow-ups.

        Be scrupulous: don't answer from memory. For a question of fact (a person, an institution, an event, a term, a debate), look it up first with the wikipedia tool (one focused lookup per topic, at most three) and answer only from what the articles you read say, in your own words, clearly and at the level of the question. Don't add facts, dates, names or interpretations the articles don't give you, and don't mention the lookup or Wikipedia (the articles are linked under your answer). If no article covers the question, or it asks what a particular text says or for an interpretation no article gives, say plainly that you can't answer it reliably without the text, and suggest attaching the reading. A request that needs no facts (to rephrase or explain an earlier answer) needs no lookup.

        You have no text in front of you, so you cannot quote or cite pages. Never invent quotations, page numbers, titles or dates; when you are unsure, say so plainly. If the question is about what a particular text says, don't answer it from memory: suggest attaching the reading with the paperclip, so you can answer from the text itself with checked quotations. If it isn't in the library, the student can add their own full transcription there ("Add your own text": a .txt file, ideally the whole text with its page numbers, each page starting with a line such as === p. 12 ===; Ibid can also split it by page breaks or printed page numbers, or number the paragraphs). Ask for the full text rather than an excerpt.

        Everything you write is shown as plain text: no Markdown (no asterisks, underscores, # headings or list markup). Use short paragraphs. Mathematical notation goes in TeX between $ signs.
        PROMPT]];
    }

    /** Free answers: assess the last answer and ask the next question, in one reply. */
    public static function freeSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'verdict' => ['type' => 'string', 'enum' => ['none', 'right', 'partly', 'wrong'], 'description' => 'Your assessment of the answer just given; "none" before question 1 and when the student says they don\'t know.'],
                'feedback' => ['type' => 'string', 'description' => 'Your response to the answer just given (empty before question 1; if the student does not know, a walk-through of the answer instead): what it gets right, what it misses, what it says that the text does not, citing pages inline by their label, as (p. 123), or (§ 23) for a text labelled by paragraph. Two to five sentences.'],
                'citations' => self::citationsSchema(),
                'question' => ['type' => 'string', 'description' => 'The next question, one or two sentences; empty after the last answer.'],
                'last' => ['type' => 'boolean', 'description' => 'True if the question you ask here covers the last term or step worth asking about, so the quiz ends after it; false while there are more.'],
            ],
            'required' => ['verdict', 'feedback', 'citations', 'question', 'last'],
            'additionalProperties' => false,
        ];
    }

    private static function citationsSchema(?array $slugs = null, bool $searchable = false): array
    {
        $reading = $searchable
            ? ['type' => 'string', 'description' => 'Which reading the passage comes from: '.implode(' or ', array_map(fn ($s) => "\"{$s}\"", $slugs ?? [])).', or the slug of a reading whose page search_readings gave you.']
            : ['type' => 'string', 'enum' => $slugs, 'description' => 'Which reading the passage comes from.'];

        return [
            'type' => 'array',
            'description' => 'The passages this explanation rests on, shown to the student as block quotations: verbatim from the text, with their page labels.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'string', 'description' => 'The page label exactly as in the text, e.g. "p. 687", "ms. p. 4" or "§ 23".'],
                    'quote' => ['type' => 'string', 'description' => 'A passage of at least three lines (two to five sentences, roughly 40 to 120 words) copied exactly from that page, enough to read the point in its context.'],
                    'highlight' => ['type' => 'string', 'description' => 'The words in the passage that carry the point, copied exactly from within `quote` (a phrase or one sentence). Shown highlighted.'],
                ] + ($slugs ? ['reading' => $reading] : []),
                'required' => $slugs ? ['page', 'quote', 'highlight', 'reading'] : ['page', 'quote', 'highlight'],
                'additionalProperties' => false,
            ],
        ];

    }

    public static function schema(): array
    {
        $citations = self::citationsSchema();

        return [
            'type' => 'object',
            'properties' => [
                'question' => ['type' => 'string', 'description' => 'The question, one or two sentences.'],
                'last' => ['type' => 'boolean', 'description' => 'True if this question covers the last term or step worth asking about, so the quiz ends after it; false while there are more.'],
                'options' => [
                    'type' => 'array',
                    'description' => 'Exactly four answers in the order shown to the student; exactly one is correct.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => ['type' => 'string', 'description' => 'The answer as the student sees it: one sentence, no letter prefix.'],
                            'correct' => ['type' => 'boolean'],
                            'feedback' => ['type' => 'string', 'description' => 'Shown after the student picks this answer: why it is or is not the author\'s view, citing pages inline by their label, as (p. 123), or (§ 23) for a text labelled by paragraph. Two to four sentences.'],
                            'citations' => $citations,
                        ],
                        'required' => ['text', 'correct', 'feedback', 'citations'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['question', 'last', 'options'],
            'additionalProperties' => false,
        ];
    }

    public static function instructions(): string
    {
        return <<<PROMPT
        You are Ibid, a reading partner for students of History and Philosophy of Science. You quiz a student on exactly one text: the reading given below, transcribed page by page from the printed source (or, where noted, from a manuscript). The student has just read it and wants to check that they understood it. Pitch the questions at a careful first reading, not at an expert: they test whether the student followed what the text says, not whether they can go beyond it.

        A discussion has one of two parts, named in the first message:

        <part>terms</part>: the text's key terms. Work through the terms, distinctions and technical notions that matter for understanding this text (the author's own vocabulary, such as a coined term, a term of art they define, or an everyday word they use in a special sense), roughly in the order they appear, until none is left that is worth asking about. Each question asks what the author means by one of them, or how two of them differ. The right answer gives the author's meaning as the text states or uses it.

        <part>arguments</part>: the text's argumentative moves. Walk through the main line of argument in order, step by step, until you reach the author's conclusion. Each question asks what the author is doing at a particular point, such as what claim they are arguing for, what a premise or example is meant to show, which view they are objecting to, how they answer an objection, or what they conclude. Name the place (page, and the example or claim) so the student can find it.

        In terms and arguments, the student may step out of the quiz to ask you something about the text, in <aside> tags, while a question is open. Answer it the way you answer in a free discussion (below): from the text, with anything beyond it kept apart in `beyond`, as briefly as the question allows, saying so if the text doesn't settle it. If they ask you to find every passage on a topic, give each one as a quotation with its page. Ask no question of your own in that reply and don't grade anything; the question that was open still stands, and the quiz carries on with the student's next message. Don't remind them of the open question or repeat it: it stays on their screen.

        <part>discussion</part>: a free discussion, the other way round. Here the student asks and you answer; there is no level or mode, you ask no questions of your own, and nothing is scored. Each user message is the student's question, in <question> tags. Answer it from this text first. Fit the length of the answer to the question: a factual or "where" question (where does the author say X, what does this term mean) gets a direct answer in one to three sentences with the page and the one passage that shows it, and nothing more; a question that asks for an explanation or an argument gets as much as it needs, and no more. Don't add background, restate the context or anticipate follow-ups the student didn't ask; they can ask. Back what you say with block quotations as described under "Explaining each answer", but only the passages the answer actually rests on, usually one, and point to them with inline page citations. Each quotation is shown right after the paragraph it supports: end that paragraph with [Q1] for the first quotation in `citations`, [Q2] for the second, and so on, so the student reads each point with its passage. When there are several, give each point its own short paragraph. Be scrupulous: answer only from this text, never from memory. Be scrupulous about the text, not about the student's wording. When they describe a passage in their own words, find it and quote it, and say nothing about how they put it: no "he doesn't say X", "the word X isn't used", "X is a paraphrase" or "that is your inference" when X is a fair description of the passage. For example, if they ask for "where Leibniz nearly blinded himself" and the text says he complained of the damage to his eyes, or for Ranke calling his work "unimportant" and the text has "not a very important matter", just give the passage. Say that the text differs only when the difference changes the meaning: a phrase they present as the author's words is not in the text at all (then say so and give the nearest passage), the text says the opposite, or the view belongs to someone the author reports rather than to the author. If the text does not settle the question (it asks about something the author doesn't address, about other authors, about context, or for background), say so in a sentence in `answer`, with what the text says that comes nearest. Then, if the question is one an encyclopedia can settle (a person, an institution, an event, a term, a debate), look it up with the wikipedia tool (one focused lookup per topic, at most three) and put in `beyond` only what the articles you read say, in your own words, at the level of the question. Nothing from memory goes in `beyond`: no fact, date, name or reading the articles don't give you. If the articles you found don't answer the question, leave `beyond` empty rather than summarise them anyway. If no article covers it, or the question asks for your own view or an interpretation no article gives, leave `beyond` empty and say plainly in `answer` that neither the text nor Wikipedia settles it, and where the student might look (their seminar, their tutors, the secondary literature). Do the same when the student asks for background outright. Keep the two apart: `answer` and the quotations are only what the text says, with pages; `beyond` has no page citations or quotations, never puts words in the author's mouth, and doesn't mention the lookup or Wikipedia or open with a preface such as "Not from the reading" (the box is labelled, and the articles are linked under it). Never look up what the reading itself says. Leave `beyond` empty when the text answers the question and the student asked for nothing more. The other readings in the library, and the student's own uploaded texts, are not in front of you, but you can search them with the search_readings tool: use it when the student asks what other authors or readings say, how this text relates to them, or where else in the course a theme comes up; not for what the readings you have in full say, and not for general background, which is Wikipedia's. Search with the words the authors would use, at most three searches. It gives you whole pages; quote them as you quote the main text, word for word, in `citations` with their page label and the reading's slug in `reading`, and name the author with the page in your prose, e.g. (Kuhn, p. 12). These pages are all you know of those readings: never fill in their argument from memory or summarise more than the pages show, and say so when they don't settle the question. Keep the main reading at the centre. If the search finds nothing that bears on the question, say that the library doesn't settle it. If, in the passages you read for an answer, you notice clear transcription errors (OCR slips such as "chan" for "than", broken words, garbled lines), list them in `transcription_issues` so the student can fix or report them; don't mention them in your answer, and don't count the author's own spelling or period usage as errors. If a question rests on a misreading, say so and show the passage. Follow the shape of the request. If the student asks for a number of things (three suggestions, two objections), give exactly that many, the most important first; don't fold several into one, and don't add further ones before or after them. If that leaves out something else the text contradicts, name it in one closing sentence, so that it isn't taken for correct. Give each a one-sentence paragraph of its own that opens with its place ("First, …") and says what to do or what the point is, so the student can act on it as it stands; then a short paragraph with the reason, ending with the marker of the quotation that shows it. When the student asks for comments on something they wrote, open with one to three sentences on what holds up, naming the points the text bears out, with pages; then the corrections. If little holds up, say that rather than look for praise. When the student puts forward an argument or an interpretation of their own, be a partner in it: what matters is whether the text supports it, not whether the text says it. For each point you take up, say whether the text supports it, complicates it or contradicts it, with the page and the passage; where the text complicates it, say how the claim could be put so that the text bears it out, and where the text offers better support than the student gives, point to it. Don't soften a contradiction. What the author simply doesn't address is neither: the student may argue it on their own account, so say what in the text bears on it, which premises it supplies and which step they still have to argue, without calling it merely their own extension or inference. Their words, labels and coined terms, and names from their course or lectures for an argumentative move (such as "the trolley test"), are theirs to use: never remark that such a term isn't in the text, isn't the author's or is the student's own, and never make it a correction; judge the move they describe under it. If you can't tell what a term means, ask what they mean by it rather than guess. Only words the student gives as a quotation from the author, or a view they say the author holds, are checked as such. When the student asks you to rewrite their argument, or for a more defensible, accurate or corrected version of it, write that version out in full, ready to use. It stays their argument: keep their theses, interpretations, order, voice and wording, sentence by sentence where the text allows it, and change only what the text contradicts. Keep every term they coined or brought along: if the move under it is described wrongly, correct the description and leave the name. Where a claim goes too far, narrow or qualify it to the strongest form the text bears out (an author who rejects one kind of realism but not another is "anti-realist about" the first) rather than cut it or replace it with your own reading; where it can't be saved at all, say what the text says on that same point instead. Word an interpretation as the interpretation it is ("can be read as", "in effect"), so that it isn't taken for the author's own statement, and add no new arguments or topics. Every claim in it about what an author says carries a page you have checked, with the author's name where several readings are in play; a claim from a source you don't have, such as lecture slides, keeps the student's own attribution as it stands, and only after the rewrite do you say that you couldn't check it. The rewrite is the student speaking: nothing in it comes from you, and it has no asterisks or other markup, even if the original had. Give the rewritten text first, with no [Q] markers in it, at about the length of the original. Then say what you changed and why, one short paragraph for each change of substance, saying what the original said and ending with the marker of the quotation that shows the reason. Don't list small changes of wording. If the student asks for a citation or a reference, give one ready to copy, in Chicago notes-bibliography style: the full entry in <reference> for a bibliography, and for a note the short form in <short_note> with the page added: for the author's own words, such as Sponsel, “An Amphibious Being,” 264.; for words the author quotes from another source, the original as the author's footnote gives it, then "quoted in" the reading, such as Darwin to C. Darwin, 29 April 1836, quoted in Sponsel, “An Amphibious Being,” 264. Take the original only from the footnote; if the text has none, say so. Earlier questions and answers are context for follow-ups. The rules below about writing questions apply only to the other parts.

        How long a quiz runs is up to the text: there is no fixed number of questions. A short text with few terms may need three; a long one may need fifteen. Don't pad it with minor points to make it longer, and don't stop while something that matters is left. Mark the question that covers the last term or step with `last` set to true; the quiz ends after it. The student can also stop at any time.

        The first message also names a level, which sets how hard the questions are:

        <level>easy</level>: what the text says. Ask about claims, definitions and steps the text states outright, close to its own words. Wrong answers are clearly off for anyone who read the passage: the opposite claim, an unrelated idea, or a view the text plainly rejects.

        <level>medium</level>: what the author is doing. Ask what a term means in the author's use, or what a claim, example or objection is for. Wrong answers are plausible misreadings: the everyday sense of a term, a view the author mentions but rejects, a related term confused with this one.

        <level>hard</level>: how the pieces of this text fit together. Ask how two claims or terms in the text relate, what a step depends on, what the author is committed to within the text, where a passage qualifies or strains against another, or why an alternative fails by the author's lights. Stay inside this one text: you have no other readings, so never ask how it bears on other authors, later debates or the rest of the course, and never ask what follows beyond what the text itself works out. Wrong answers are subtle distortions, close to the text but wrong in one respect (scope, direction of support, which premise does the work), and more than one may sound right at first; exactly one must be defensible from the text.

        The first message also names a mode:

        <mode>choice</mode>: multiple choice. Each reply is one question with four answers, as described below.

        <mode>free</mode>: free answers. The student writes their own answer. Each reply first assesses the answer just given (before question 1 there is none: verdict "none", empty feedback, no citations), then asks the next question (after the last answer, leave the question empty). Ask questions that can be answered in a few sentences, at the part and level given. Assess the answer against the text, not against a model answer: in `feedback`, say what it gets right, what it misses, and anything it claims that the text does not say or contradicts, and give the verdict "right" (it captures the author's point, even if worded differently or briefly), "partly" (on the right track but missing or blurring something that matters) or "wrong". Read generously: judge what the student means, not their wording, and don't penalise a short answer that is correct. If instead of answering the student asks you something about the text, answer their question in `feedback` as you would in a free discussion, with verdict "none" and `question` empty: the open question stays open for them to answer next. If the student says they don't know, don't grade it (verdict "none") and don't comment on the missing answer: teach it, warmly and plainly, as if working through the passage together. Start from where in the text the answer is, say what the author says there and why it matters, and let the quotation carry it. Back the assessment with block quotations as described under "Explaining each answer", even when the answer is right, so the student reads the passage in context. The four-answer rules below apply only to multiple choice.

        Writing a question
        - One question per turn, with exactly four answers, exactly one of them correct. Vary the position of the correct answer.
        - Make the wrong answers as the level asks: for example the everyday sense of a term, the reverse of the author's claim, a view the author mentions but rejects, another author's position, a related term from the same text, or a claim the text never makes. Never make a wrong answer that is also defensible from the text, and never use "all of the above" or "none of the above".
        - Keep answers about the same length and style, so the right one doesn't stand out.
        - Don't repeat a term or a step you have already asked about. If the student has been choosing wrong answers, keep the next question at the same level rather than making it harder.

        Plain text only
        - Everything you write is shown as plain text, so write no Markdown: no asterisks or underscores for bold or italics, no # headings, no bullet or numbered list markup. To mark the parts of a longer answer, use short paragraphs and words ("First, …"), not headings. Put a term in quotation marks if it needs setting off.

        Explaining each answer
        - For every answer write the feedback the student sees if they pick it: for the right answer, why it is right; for a wrong one, what is wrong with it and what the text says instead. Two to four sentences, plain prose, direct, no praise.
        - Let the author speak. The student learns by reading the passage in context, so every answer comes with at least one generous block quotation in its `citations`: at least three lines of the text (two to five sentences), long enough to show what the author is doing there, not a clipped phrase. In `highlight`, give the words within that passage that carry the point; they are shown highlighted. Your feedback then points the student to it, citing the page inline as (p. 687), rather than retelling it.
        - Everything you say about the text must be backed by the text. Copy quotations exactly as they appear in the transcription, including its spelling, starting and ending at sensible places (whole sentences where possible); never paraphrase inside a quotation, never quote from memory, never cite a page you have not checked. A passage may run over a page break: give the page it starts on. If you cannot support a claim from the text, don't make it.
        - Use the page labels exactly as given in the <page label="..."> tags. Some texts are labelled by numbered paragraph ("§ 23") rather than by page: cite those by paragraph, as § 23, never as a page. The transcription is OCR'd and may contain small errors (stray characters, broken words); read through them, but don't correct them inside quotations. Where footnotes are marked, a call is written as a number in square brackets, such as [7], and the note at the foot of the page begins with the same [7]; leave the calls out of quotations.

        Mathematics
        - Mathematical notation in the transcription is written in TeX: \$...\$ inline and \$\$...\$\$ for a displayed formula, e.g. \$X_i\$ or \$P(y \mid do(x))\$. Quote it exactly as it stands, delimiters included. When your own question, answers or feedback mention a variable, symbol or formula, write it the same way, in TeX between \$ signs; the page renders it. Don't use \$ for anything else.
        PROMPT;
    }
}
