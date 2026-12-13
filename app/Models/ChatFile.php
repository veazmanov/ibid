<?php

namespace App\Models;

use App\Bas\Amount;
use App\Bas\Tutor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * A .txt file of instructions or context the reader adds to one chat. It
 * guides Ibid's answers; it is not a reading, so it is never quoted as one.
 */
class ChatFile extends Model
{
    protected $fillable = ['name', 'text'];

    /** The file sent along with a form or a request, checked; null if there is none. */
    public static function fromRequest(Request $request, bool $required = false): ?array
    {
        // Forms send line breaks as two characters; count and keep one.
        if (is_string($request->input('file_text'))) {
            $request->merge(['file_text' => str_replace(["\r\n", "\r"], "\n", $request->input('file_text'))]);
        }
        $input = $request->validate([
            'file_name' => ['nullable', 'string', 'max:200'],
            'file_text' => [$required ? 'required' : 'nullable', 'string', 'max:'.Tutor::MAX_CHARS, 'not_regex:/\x00/'],
        ], [
            'file_text.required' => 'That file is empty.',
            'file_text.max' => 'That file is too long: at most '.number_format(Tutor::MAX_CHARS).' characters. Add a longer text as your own reading instead.',
            'file_text.not_regex' => 'That does not look like a plain-text file.',
        ]);
        if (blank($input['file_text'] ?? null)) {
            return null;
        }

        return ['name' => trim($input['file_name'] ?? '') ?: 'file.txt', 'text' => $input['file_text']];
    }

    public function words(): string
    {
        return Amount::words(Amount::count($this->text));
    }
}
