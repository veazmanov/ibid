<?php

namespace Tests\Support;

use App\Bas\Tutor;
use App\Readings\ReadingLibrary;
use RuntimeException;

/** A Tutor that never calls the API: it records requests and returns scripted replies. */
class FakeTutor extends Tutor
{
    /** @var list<array> */
    public array $requests = [];

    /** Usage reported for every reply; the default costs exactly $0.25. */
    public array $usage = ['input_tokens' => 0, 'output_tokens' => 12_500, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0];

    /** @var list<array|\Throwable> */
    public array $replies = [];

    /** The titles the small model "gives", in order; requests are recorded in $titleRequests. */
    public array $titles = [];

    public array $titleRequests = [];

    protected function sendTitle(array $request): array
    {
        $this->titleRequests[] = $request;

        return ['text' => json_encode(['title' => array_shift($this->titles) ?? '']), 'blocks' => [], 'usage' => ['input_tokens' => 100, 'output_tokens' => 10], 'sources' => []];
    }

    /** Wikipedia articles each reply "looked up", in order. */
    public array $sources = [];

    /** Slugs of the readings each reply's library search "gave pages of", in order. */
    public array $searched = [];

    protected function send(array $request): array
    {
        $this->requests[] = $request;
        $reply = array_shift($this->replies) ?? throw new RuntimeException('No scripted reply left.');
        if ($reply instanceof \Throwable) {
            throw $reply;
        }
        $text = json_encode($reply);

        return [
            'text' => $text,
            'blocks' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-'.count($this->requests)], ['type' => 'text', 'text' => $text]],
            'usage' => $this->usage,
            'sources' => array_shift($this->sources) ?? [],
            'searched' => array_map(fn (string $slug) => app(ReadingLibrary::class)->find($slug), array_shift($this->searched) ?? []),
        ];
    }

    /** @var list<array> */
    public array $counted = [];

    /** Token counting without the API: a quarter of the request's length. */
    protected function count(array $request, string $apiKey): int
    {
        $this->counted[] = $request;

        return intdiv(strlen(json_encode($request)), 4);
    }

    /** A question with four answers; the one at $correct is right and cites a real Hempel passage. */
    public static function reply(string $question = 'What does Hempel mean by the explanandum?', int $correct = 1, array $citations = [], bool $last = false): array
    {
        $citations = $citations ?: [['page' => 'p. 685', 'quote' => 'This placeholder page stands in for the real transcription', 'highlight' => 'stands in for']];
        $options = [];
        foreach (range(0, 3) as $i) {
            $options[] = [
                'text' => "Answer {$i}",
                'correct' => $i === $correct,
                'feedback' => $i === $correct ? 'Right, see (p. 685).' : "Answer {$i} is not what the text says (p. 685).",
                'citations' => $citations,
            ];
        }

        return ['question' => $question, 'options' => $options, 'last' => $last];
    }

    /** A free-answer reply: an assessment of the last answer (if any) and the next question (if any). */
    public static function freeReply(string $verdict = 'none', string $feedback = '', string $question = 'What does Hempel mean by the explanandum?', bool $last = false): array
    {
        return [
            'last' => $last,
            'verdict' => $verdict,
            'feedback' => $feedback,
            'citations' => $verdict === 'none' ? [] : [['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686']],
            'question' => $question,
        ];
    }
}
