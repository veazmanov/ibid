<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A reader's own tag on a reading. Private to that reader. */
class ReadingTag extends Model
{
    public const MAX_PER_READING = 10;

    public const MAX_LENGTH = 40;

    protected $fillable = ['user_id', 'reading_slug', 'tag'];

    /** "Causation, laws ,, causation" → ['Causation', 'laws']: trimmed, no duplicates (case aside), at most ten. */
    public static function parse(string $input): array
    {
        $tags = [];
        foreach (preg_split('/,/', $input) as $t) {
            $t = mb_substr(trim(preg_replace('/\s+/u', ' ', $t)), 0, self::MAX_LENGTH);
            if ($t !== '' && ! in_array(mb_strtolower($t), array_map('mb_strtolower', $tags), true)) {
                $tags[] = $t;
            }
        }

        return array_slice($tags, 0, self::MAX_PER_READING);
    }
}
