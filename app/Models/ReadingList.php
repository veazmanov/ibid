<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reader's own list of readings, in their order. Private to them; nothing else shows it. */
class ReadingList extends Model
{
    public const MAX_LISTS = 50;

    public const MAX_READINGS = 200;

    protected $fillable = ['name', 'slugs'];

    protected function casts(): array
    {
        return ['slugs' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> */
    public function slugs(): array
    {
        return array_values($this->slugs ?? []);
    }
}
