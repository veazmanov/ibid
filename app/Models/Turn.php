<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Turn extends Model
{
    public const BAS = 'bas';

    public const STUDENT = 'student';

    protected $fillable = ['role', 'body', 'beyond', 'sources', 'issues', 'question', 'citations', 'content_blocks', 'usage', 'key_source', 'cost_usd', 'options', 'choice', 'correct', 'verdict', 'aside', 'last_question', 'find'];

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
        ];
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
}
