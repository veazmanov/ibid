<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address an admin has let in ahead of time. Stored in lower case. */
class PreapprovedEmail extends Model
{
    protected $fillable = ['email'];

    public static function has(string $email): bool
    {
        return self::where('email', strtolower(trim($email)))->exists();
    }
}
