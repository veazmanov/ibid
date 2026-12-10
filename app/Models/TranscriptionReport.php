<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A possible transcription error in a library text, reported by a reader to the collection owner. */
class TranscriptionReport extends Model
{
    protected $fillable = ['user_id', 'turn_id', 'reading_slug', 'page', 'text', 'correction'];
}
