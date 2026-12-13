<?php

namespace App\Models;

use App\Readings\Reading;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A transcription a reader uploaded themselves: a .txt in the same
 * page-marked format as the library's, kept private to them (copyright).
 * As a Reading its slug is "own-<id>" and its collection "own:<user id>".
 */
class UserText extends Model
{
    /** Largest upload, in bytes (about 15,000 lines). */
    public const MAX_BYTES = 1_048_576;

    /** Most texts one reader can keep. */
    public const MAX_PER_USER = 20;

    protected $fillable = ['author', 'title', 'year', 'reference', 'paginated_as', 'bytes'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime', 'stacks_chapters' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (UserText $t) => @unlink($t->path()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function slug(): string
    {
        return 'own-'.$this->id;
    }

    public static function idFromSlug(string $slug): ?int
    {
        return preg_match('/^own-(\d+)$/', $slug, $m) ? (int) $m[1] : null;
    }

    public function path(): string
    {
        return storage_path('app/private/texts/'.$this->user_id.'/'.$this->id.'.txt');
    }

    public function text(): string
    {
        return is_file($this->path()) ? file_get_contents($this->path()) : '';
    }

    public function saveText(string $text): void
    {
        @mkdir(dirname($this->path()), 0770, true);
        file_put_contents($this->path(), $text);
        $this->forceFill(['bytes' => strlen($text)])->save();
    }

    /** The reference as given, or one made from author, year and title. */
    public function referenceText(): string
    {
        return filled($this->reference) ? $this->reference : "{$this->author} (".($this->year ?: 'n.d.')."). *{$this->title}*.";
    }

    public function toReading(): Reading
    {
        return new Reading(
            slug: $this->slug(),
            week: 0,
            weekTitle: '',
            author: $this->author,
            title: $this->title,
            year: $this->year ?: 'n.d.',
            apa: $this->referenceText(),
            note: $this->stacks_id ? 'From your Stacks library.' : 'The reader\'s own transcription.',
            path: $this->path(),
            course: 'own:'.$this->user_id,
            listedSections: $this->stacks_chapters ?? [],
        );
    }
}
