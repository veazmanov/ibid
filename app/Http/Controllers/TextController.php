<?php

namespace App\Http\Controllers;

use App\Models\Discussion;
use App\Models\UserText;
use App\Readings\Paginator;
use App\Readings\ReadingLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Readers' own transcriptions: uploaded as .txt, put into the page-marked
 * format, kept private to them, and fixable by them.
 */
class TextController extends Controller
{
    public function index(Request $request): View
    {
        \App\Readings\StacksSync::soon($request->user());
        return view('texts.index', [
            'texts' => $request->user()->texts()->latest('id')->get(),
            'papers' => app(ReadingLibrary::class)->privateReadings($request->user()),
            'chat' => $this->chat($request),
        ]);
    }

    public function store(Request $request, ReadingLibrary $library): RedirectResponse
    {
        $user = $request->user();
        // Texts copied in from Stacks don't count against the upload limit.
        if ($user->texts()->whereNull('stacks_id')->count() >= UserText::MAX_PER_USER) {
            throw ValidationException::withMessages(['file' => 'You can keep up to '.UserText::MAX_PER_USER.' texts. Delete one to add another.']);
        }
        $input = $request->validate([
            'file' => ['required', 'file', 'mimetypes:text/plain', 'extensions:txt', 'max:'.(UserText::MAX_BYTES / 1024)],
            'author' => ['required', 'string', 'max:200'],
            'title' => ['required', 'string', 'max:300'],
            'year' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:1000'],
            'pages' => ['required', Rule::in(array_keys(Paginator::MODES))],
            'first_page' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ]);
        $text = self::utf8(file_get_contents($request->file('file')->getRealPath()));
        $paged = Paginator::paginate($text, $input['pages'], (int) ($input['first_page'] ?? 1));
        if ($paged['pages'] === 0 || strlen($paged['text']) > UserText::MAX_BYTES * 1.1) {
            throw ValidationException::withMessages(['file' => 'That file has no text Ibid can use.']);
        }

        $t = $user->texts()->create([
            'author' => trim($input['author']), 'title' => trim($input['title']), 'year' => $input['year'] ?? null,
            'reference' => $input['reference'] ?? null, 'paginated_as' => $paged['mode'], 'bytes' => 0,
        ]);
        $t->saveText($paged['text']);

        // Added from a chat's paperclip: attach it there and go back.
        if ($chat = $this->chat($request)) {
            app(DiscussionController::class)->attachSlug($chat, $t->slug(), $library);

            return redirect()->route('discussions.show', $chat)->with('status', "“{$t->title}” is added and attached.");
        }

        return redirect()->route('texts.show', $t)->with('status', 'Added. Check how it was split into pages below; you can fix the text at any time.');
    }

    public function show(Request $request, UserText $text): View
    {
        $this->owner($request, $text);
        $reading = $text->toReading();

        return view('texts.show', ['text' => $text, 'reading' => $reading, 'pages' => $reading->pages()]);
    }

    public function edit(Request $request, UserText $text): View
    {
        $this->owner($request, $text);

        return view('texts.edit', ['text' => $text, 'body' => $text->text()]);
    }

    public function update(Request $request, UserText $text): RedirectResponse
    {
        $this->owner($request, $text);
        $input = $request->validate([
            'author' => ['required', 'string', 'max:200'],
            'title' => ['required', 'string', 'max:300'],
            'year' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:'.(int) (UserText::MAX_BYTES * 1.1)],
        ]);
        $paged = Paginator::paginate($input['body'], 'auto');
        if ($paged['mode'] !== 'marked') {
            throw ValidationException::withMessages(['body' => 'Keep the page markers: each page starts with a line such as === p. 12 === (or === § 3 ===).']);
        }
        $text->update(['author' => trim($input['author']), 'title' => trim($input['title']), 'year' => $input['year'] ?? null, 'reference' => $input['reference'] ?? null]);
        $text->saveText($paged['text']);

        return redirect()->route('texts.show', $text)->with('status', 'Saved. Chats on it use the corrected text from their next question.');
    }

    public function destroy(Request $request, UserText $text): RedirectResponse
    {
        $this->owner($request, $text);
        $text->delete();

        return redirect()->route('texts.index')->with('status', 'Text deleted. Chats on it keep what Ibid already said, but can\'t ask about it any more.');
    }

    private function owner(Request $request, UserText $text): void
    {
        abort_unless($text->user_id === $request->user()->id, 404);
    }

    /** The chat the upload was started from (its paperclip), if it can take another reading. */
    private function chat(Request $request): ?Discussion
    {
        $d = Discussion::find($request->input('chat'));

        return $d && $d->user_id === $request->user()->id && ($d->reading_slug === null || $d->canAttachMore()) ? $d : null;
    }

    /** As UTF-8: files saved as Windows-1252 or Latin-1 are converted. */
    private static function utf8(string $text): string
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
}
