<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Turn extends Model
{
    public const BAS = 'bas';

    public const STUDENT = 'student';

    protected $fillable = ['role', 'body', 'beyond', 'sources', 'issues', 'question', 'citations', 'content_blocks', 'usage', 'key_source', 'cost_usd', 'options', 'choice', 'correct', 'verdict', 'aside', 'last_question', 'find', 'excerpt'];

    protected function casts(): array
    {
        return [
            'citations' => 'array',
            'issues' => 'array',
            'sources' => 'array',
            'content_blocks' => 'array',
            'usage' => 'array',
            'options' => 'array',
            'choice' => 'integer',
            'correct' => 'boolean',
            'aside' => 'boolean',
            'last_question' => 'boolean',
            'find' => 'boolean',
            'excerpt' => 'array',
        ];
    }

    /** The part of the reading this question was asked about; null for all of it. */
    public function excerptLabel(Discussion $discussion): ?string
    {
        $reading = $this->excerpt ? $discussion->reading() : null;

        return $reading ? (\App\Readings\Excerpt::fullLabel($reading, $this->excerpt) ?: null) : null;
    }

    /** The verdict on an answer the student marked, or wrote, as "I don't know": not graded, not wrong. */
    public const UNSURE = 'unsure';

    /** Whether a typed answer just says the student doesn't know ("I don't know", "no idea", "idk", "?"). */
    public static function saysDontKnow(string $text): bool
    {
        $t = strtolower(trim(preg_replace('/[\s.!…,]+/u', ' ', str_replace(['’', '‘'], "'", $text))));
        if ($t === '' || mb_strlen($t) > 60) {
            return false;
        }

        return (bool) preg_match(
            "/^(\?+|idk|dunno|pass|no idea|no clue|not sure|i'?m not sure|(honestly |sorry |um+ |hmm+ )?(i )?(really |honestly )?(don'?t|do not|dont) (really )?know( (this|that|it|the answer))?( (one|sorry))?|(i )?(have )?no (idea|clue)|i'?m (stuck|lost)|not a clue)( sorry)?( \?+)?$/u",
            $t,
        );
    }

    public function isUnsure(): bool
    {
        return $this->verdict === self::UNSURE;
    }

    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    /** Marks such as [Q2] in an answer: the quotation that supports that point. */
    public const QUOTE_MARK = '/\s*\[Q(\d+)\]/';

    /**
     * The answer paragraph by paragraph, each with the quotations its [Qn]
     * marks call for, shown right after it; then the quotations no mark
     * called for. An answer without marks is one paragraph with none.
     *
     * @return array{0: list<array{0: string, 1: list<array>}>, 1: list<array>}
     */
    public function inlineQuotes(): array
    {
        $citations = $this->citations ?? [];
        $body = (string) $this->body;
        if (! preg_match(self::QUOTE_MARK, $body)) {
            return [[[$body, []]], $citations];
        }
        $used = [];
        $parts = [];
        foreach (preg_split('/\n\s*\n/', $body) as $paragraph) {
            preg_match_all(self::QUOTE_MARK, $paragraph, $m);
            $here = [];
            foreach ($m[1] as $n) {
                $i = (int) $n - 1;
                if (isset($citations[$i]) && ! isset($used[$i])) {
                    $used[$i] = true;
                    $here[] = $citations[$i];
                }
            }
            $parts[] = [trim(preg_replace(self::QUOTE_MARK, '', $paragraph)), $here];
        }

        return [$parts, array_values(array_diff_key($citations, $used))];
    }

    /** For one of Ibid's answers, the reader's turn it replies to. */
    public function askedBy(): ?self
    {
        return self::where('discussion_id', $this->discussion_id)->where('id', '<', $this->id)
            ->where('role', self::STUDENT)->latest('id')->first();
    }
}
