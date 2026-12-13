<?php

namespace App\Models;

use Illuminate\Support\Str;
use App\Bas\Tutor;
use App\Readings\Reading;
use App\Readings\ReadingLibrary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discussion extends Model
{
    protected $fillable = ['reading_slug', 'attached_slugs', 'title', 'part', 'level', 'mode', 'model', 'finished_at', 'excerpt'];

    protected function casts(): array
    {
        return [
            'title_by_reader' => 'boolean', 'finished_at' => 'datetime', 'attached_slugs' => 'array', 'excerpt' => 'array'];
    }

    /**
     * The turns in reading order: [kind, turn] with kind body (Ibid's
     * feedback), question, student or aside. A question that was open while
     * the reader asked on the side is shown after those asides, just above
     * where it is answered, rather than before them.
     *
     * @return list<array{0: string, 1: Turn}>
     */
    public function timeline(): array
    {
        $out = [];
        $open = null;
        foreach ($this->turns as $turn) {
            if ($turn->aside) {
                $out[] = ['aside', $turn];

                continue;
            }
            if ($open) {
                $out[] = ['question', $open];
                $open = null;
            }
            if ($turn->role === Turn::STUDENT) {
                $out[] = ['student', $turn];

                continue;
            }
            // Ibid's reply: its words, what it adds beyond the text, or passages alone (Find).
            if (filled($turn->body) || filled($turn->beyond) || (! filled($turn->question) && ! empty($turn->citations))) {
                $out[] = ['body', $turn];
            }
            if (filled($turn->question)) {
                $open = $turn;
            }
        }
        if ($open) {
            $out[] = ['question', $open];
        }

        return $out;
    }

    /** The model this chat runs on: the one it started with. */
    public function modelId(): string
    {
        return $this->model ?? config('bas.anthropic.model');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(Turn::class)->orderBy('id');
    }

    /** The reader's own .txt file of instructions or context for this chat, if any. */
    public function file(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ChatFile::class);
    }

    public function reading(): ?Reading
    {
        return $this->reading_slug === null ? null : app(ReadingLibrary::class)->find($this->reading_slug);
    }

    /** The part of the reading this chat is about, e.g. "Section IV (§ 20–33)"; null for all of it. */
    public function excerptLabel(bool $full = true): ?string
    {
        $reading = $this->excerpt ? $this->reading() : null;

        return $reading ? ($full ? \App\Readings\Excerpt::fullLabel($reading, $this->excerpt) : \App\Readings\Excerpt::label($reading, $this->excerpt)) : null;
    }

    /** Most readings a chat can have attached besides its own. */
    public const MAX_ATTACHED = 5;

    /**
     * The other readings attached to this chat, in the order attached.
     *
     * @return list<Reading>
     */
    public function attached(): array
    {
        $library = app(ReadingLibrary::class);

        return array_values(array_filter(array_map(fn ($slug) => $library->find($slug), $this->attached_slugs ?? [])));
    }

    public function canAttachMore(): bool
    {
        return $this->isOpenEnded() && count($this->attached_slugs ?? []) < self::MAX_ATTACHED;
    }

    /** A title for the chat list: the quiz kind, or the first thing the student asked. */
    public function title(): string
    {
        if (filled($this->attributes['title'] ?? null)) {
            return $this->attributes['title'];
        }
        if (! $this->isOpenEnded()) {
            return $this->part === 'terms' ? 'Quiz (factual)' : ($this->part === 'arguments' ? 'Quiz (conceptual)' : $this->partLabel());
        }
        $first = $this->turns->firstWhere('role', Turn::STUDENT);

        return $first ? Str::limit(preg_replace('/\s+/', ' ', $first->body), 80) : 'Discussion';
    }

    /** The quiz itself: every turn except questions asked on the side and their answers. */
    public function quizTurns(): \Illuminate\Support\Collection
    {
        return $this->turns->reject(fn (Turn $t) => $t->aside)->values();
    }

    /** The reader's answers to quiz questions (not their questions on the side). */
    public function answers(): \Illuminate\Support\Collection
    {
        return $this->turns->where('role', Turn::STUDENT)->reject(fn (Turn $t) => $t->aside);
    }

    /** The reader has asked a question on the side and Ibid hasn't answered it yet. */
    public function asideWaiting(): bool
    {
        $last = $this->turns->last();

        return $last?->role === Turn::STUDENT && $last->aside;
    }

    /** Mid-quiz, with a question open and nothing pending: the reader may step out and ask Ibid something. */
    public function canAskAside(): bool
    {
        return ! $this->isOpenEnded() && ! $this->isFinished() && ! $this->awaitingQuestion() && $this->openQuestion() !== null;
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    public function questionCount(): int
    {
        return $this->turns->where('role', Turn::BAS)->filter(fn (Turn $t) => filled($t->question))->count();
    }

    public function partLabel(): string
    {
        return Tutor::PARTS[$this->part] ?? ucfirst($this->part);
    }

    public function isFree(): bool
    {
        return $this->mode === 'free';
    }

    /** A free discussion: the student asks, Ibid answers from the text; no count, no score, ends when the student ends it. */
    public function isOpenEnded(): bool
    {
        return $this->part === 'discussion';
    }

    /** Part, level and mode for lists and headers, e.g. "Terms · Hard · Free answer". */
    public function settingsLabel(): string
    {
        return implode(' · ', array_filter([
            $this->partLabel(),
            $this->isOpenEnded() ? null : $this->levelLabel(),
            $this->isOpenEnded() ? null : $this->modeLabel(),
        ]));
    }

    /** "finished, 3 of 5 right", "finished" or "in progress". */
    public function statusLabel(): string
    {
        if (! $this->isFinished()) {
            return 'in progress';
        }

        $answered = $this->answers()->count();

        return $this->isOpenEnded() || $answered === 0
            ? 'finished'
            : 'finished, '.$this->score().' of '.$answered.' right';
    }

    public function modeLabel(): string
    {
        return Tutor::MODES[$this->mode ?? 'choice'] ?? ucfirst($this->mode);
    }

    public function levelLabel(): string
    {
        return Tutor::LEVELS[$this->level ?? 'easy'] ?? ucfirst($this->level);
    }

    /**
     * Waiting on Ibid (shown as a typing indicator): for the next question,
     * with free answers for his assessment of the last answer, and in a free
     * discussion for his answer to the student's question.
     */
    public function awaitingQuestion(): bool
    {
        if ($this->isFinished()) {
            return false;
        }
        if ($this->asideWaiting()) {
            return true;
        }
        if ($this->openQuestion() !== null) {
            return false;
        }

        if ($this->isOpenEnded()) {
            return $this->turns->last()?->role === Turn::STUDENT;
        }

        return $this->isFree()
            ? $this->quizTurns()->isEmpty() || $this->quizTurns()->last()->role === Turn::STUDENT
            : ! $this->lastQuestionAsked();
    }

    /** Ibid has asked the question it marked as the last (the text's terms or steps have run out), or the cap is reached. */
    public function lastQuestionAsked(): bool
    {
        return $this->questionCount() >= Tutor::MAX_QUESTIONS
            || $this->turns->contains(fn (Turn $t) => $t->role === Turn::BAS && filled($t->question) && $t->last_question);
    }

    /** The question waiting for an answer, if the last turn is Ibid's and asks one. */
    public function openQuestion(): ?Turn
    {
        $last = $this->quizTurns()->last();

        return $last?->role === Turn::BAS && filled($last->question) ? $last : null;
    }

    /** In a free discussion: Ibid has answered (or not been asked yet), so the student can ask. */
    public function canAsk(): bool
    {
        return $this->isOpenEnded() && ! $this->isFinished() && ! $this->awaitingQuestion();
    }

    public function partlyCount(): int
    {
        return $this->turns->where('role', Turn::STUDENT)->where('verdict', 'partly')->count();
    }

    /** Questions the student said they didn't know: not graded. */
    public function unsureCount(): int
    {
        return $this->turns->where('role', Turn::STUDENT)->where('verdict', Turn::UNSURE)->count();
    }

    public function score(): int
    {
        return $this->turns->where('role', Turn::STUDENT)->where('correct', true)->count();
    }

    /**
     * Pages worth rereading: where the right answers to missed questions are.
     *
     * @return list<string>
     */
    public function pagesToReread(): array
    {
        $pages = [];
        $turns = $this->quizTurns();

        if ($this->isFree()) {
            // Ibid's assessment follows each answer; take its pages unless the answer was right.
            foreach ($turns as $i => $turn) {
                $answer = $turns[$i - 1] ?? null;
                if ($turn->role === Turn::BAS && $answer?->role === Turn::STUDENT && $answer->verdict !== 'right') {
                    foreach ($turn->citations ?? [] as $c) {
                        if ($c['verified']) {
                            $pages[] = $c['page'];
                        }
                    }
                }
            }
            $pages = array_values(array_unique($pages));
            natsort($pages);

            return array_values($pages);
        }

        foreach ($turns as $i => $turn) {
            $answer = $turns[$i + 1] ?? null;
            if ($turn->role !== Turn::BAS || ! $answer || $answer->correct) {
                continue;
            }
            foreach ($turn->options ?? [] as $option) {
                if ($option['correct']) {
                    foreach ($option['citations'] as $c) {
                        if ($c['verified']) {
                            $pages[] = $c['page'];
                        }
                    }
                }
            }
        }

        $pages = array_values(array_unique($pages));
        natsort($pages);

        return array_values($pages);
    }
}
