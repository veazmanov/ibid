<?php

namespace App\Http\Controllers;

use App\Bas\MissingApiKey;
use App\Bas\Tutor;
use App\Models\ChatFile;
use App\Models\Discussion;
use App\Models\Turn;
use App\Readings\ReadingLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class DiscussionController extends Controller
{
    /**
     * A new chat from the home page. With readings attached, the first is
     * the chat's main reading and it starts as from that reading's page;
     * with none, Ibid answers from general knowledge until one is attached.
     */
    public function start(Request $request, ReadingLibrary $library): RedirectResponse
    {
        $input = $request->validate([
            'part' => ['nullable', Rule::in([...array_keys(Tutor::PARTS), 'find'])],
            'question' => ['nullable', 'string', 'max:'.Tutor::MAX_CHARS],
            'model' => ['nullable', Rule::in(array_keys(Tutor::models()))],
            'attach' => ['nullable', 'array', 'max:'.(Discussion::MAX_ATTACHED + 1)],
            'attach.*' => ['distinct', Rule::in(array_column($library->attachable($request->user()), 'slug'))],
        ]);
        // The question is on its way: the new-chat box starts empty next time.
        $request->user()->setDraft('new', null);
        $attach = array_values(array_filter($input['attach'] ?? []));
        if ($attach) {
            $request->merge(['attach' => array_slice($attach, 1)]);

            return $this->store($request, $attach[0], $library);
        }
        if (! in_array($input['part'] ?? 'discussion', ['discussion'], true)) {
            throw ValidationException::withMessages(['attach' => 'Attach a reading first: quizzes and Find work on a text.']);
        }
        if (blank(trim($input['question'] ?? ''))) {
            throw ValidationException::withMessages(['question' => 'Type a question first.']);
        }
        $file = ChatFile::fromRequest($request);
        if (! $request->user()->canDiscuss()) {
            return $this->needsKey($request);
        }
        $discussion = $request->user()->discussions()->create([
            'reading_slug' => null,
            'part' => 'discussion',
            'level' => 'easy',
            'mode' => 'free',
            'model' => $input['model'] ?? config('bas.anthropic.model'),
        ]);
        if ($file) {
            $discussion->file()->create($file);
        }
        $discussion->turns()->create(['role' => Turn::STUDENT, 'body' => trim($input['question'])]);

        return redirect()->route('discussions.show', $discussion);
    }

    /**
     * Start a part (terms or arguments) on a reading. No API call here: the
     * chat opens at once and the page asks for question 1 in the background.
     */
    public function store(Request $request, string $slug, ReadingLibrary $library): RedirectResponse
    {
        $request->user()->setDraft('reading:'.$slug, null);
        $reading = $library->find($slug);
        abort_if($reading === null || ! $reading->isAvailable(), 404);
        $library->courseOrAbort($request->user(), $reading);

        $input = $request->validate([
            // Without a part (Enter in the reading page's text box), it's a free discussion.
            // "find": a free discussion that opens with a Find request.
            'part' => ['nullable', Rule::in([...array_keys(Tutor::PARTS), 'find'])],
            // The first question of a free discussion, asked from the reading page.
            'question' => ['nullable', 'string', 'max:'.Tutor::MAX_CHARS],
            // 'medium' is no longer offered; the end-of-chat buttons of older chats still send it.
            'level' => ['nullable', Rule::in([...array_keys(Tutor::LEVELS), 'medium'])],
            'mode' => ['nullable', Rule::in(array_keys(Tutor::MODES))],
            'model' => ['nullable', Rule::in(array_keys(Tutor::models()))],
            // Other readings to read alongside this one (free discussions only), up to five.
            'attach' => ['nullable', 'array', 'max:'.Discussion::MAX_ATTACHED],
            'attach.*' => ['distinct', Rule::in(array_column($library->attachable($request->user(), $slug), 'slug'))],
        ]);
        $attach = array_values(array_filter($input['attach'] ?? []));
        if ($attach && ! ReadingLibrary::fitTogether($reading, ...array_map(fn ($s) => $library->find($s), $attach))) {
            throw ValidationException::withMessages(['attach' => 'Those readings together are too long for Ibid to read at once. Attach fewer.']);
        }

        $excerpt = $this->excerpt($request, $reading);
        $file = ChatFile::fromRequest($request);

        if (! $request->user()->canDiscuss()) {
            return $this->needsKey($request);
        }

        $input['part'] ??= 'discussion';
        $find = $input['part'] === 'find';
        if ($find) {
            $input['part'] = 'discussion';
        }
        $discussion = $request->user()->discussions()->create([
            'reading_slug' => $slug,
            'part' => $input['part'],
            'level' => array_key_exists($input['level'] ?? '', Tutor::LEVELS) ? $input['level'] : 'easy',
            'mode' => $input['part'] === 'discussion' ? 'free' : ($input['mode'] ?? 'free'),
            'model' => $input['model'] ?? config('bas.anthropic.model'),
            'attached_slugs' => $input['part'] === 'discussion' && $attach ? $attach : null,
            'excerpt' => $excerpt,
        ]);

        if ($file) {
            $discussion->file()->create($file);
        }

        // Asked straight from the reading page: the chat page sends it to Ibid on load.
        if ($input['part'] === 'discussion' && filled(trim($input['question'] ?? ''))) {
            $discussion->turns()->create(['role' => Turn::STUDENT, 'body' => trim($input['question']), 'find' => $find, 'excerpt' => $excerpt]);
        }

        return redirect()->route('discussions.show', $discussion);
    }

    /** The home page: a new chat. */
    public function create(Request $request, ReadingLibrary $library): View
    {
        $attachable = $library->attachable($request->user());

        return view('discussions.create', [
            'attachable' => $attachable,
            // "Chat about this" from a text's page: it comes already attached.
            'picked' => array_values(array_filter($attachable, fn ($a) => $a['slug'] === $request->query('attach'))),
        ]);
    }

    public function show(Request $request, Discussion $discussion): View
    {
        $this->authorizeOwner($request, $discussion);

        return view('discussions.show', [
            'discussion' => $discussion->load('turns'),
            'reading' => $discussion->reading(),
        ]);
    }

    /** The chat as HTML, for the page to swap in (used while another request is writing). */
    /** Report a transcription error Ibid noticed in a library text to the collection owner. */
    public function report(Request $request, Discussion $discussion, Turn $turn, int $issue): RedirectResponse|JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        abort_unless($turn->discussion_id === $discussion->id, 404);
        $issues = $turn->issues ?? [];
        $found = $issues[$issue] ?? abort(404);
        abort_if(\App\Models\UserText::idFromSlug($found['reading']) !== null, 422, 'Fix your own texts yourself.');
        if (empty($found['reported'])) {
            $report = \App\Models\TranscriptionReport::create([
                'user_id' => $request->user()->id, 'turn_id' => $turn->id, 'reading_slug' => $found['reading'],
                'page' => $found['page'], 'text' => $found['text'], 'correction' => $found['correction'],
            ]);
            if (config('bas.admin_emails')) {
                $reading = app(ReadingLibrary::class)->find($found['reading']);
                \Illuminate\Support\Facades\Notification::route('mail', config('bas.admin_emails'))
                    ->notify(new \App\Notifications\TranscriptionReported($report, $reading ? "{$reading->author} ({$reading->year})" : $found['reading']));
            }
            $issues[$issue]['reported'] = true;
            $turn->forceFill(['issues' => $issues])->save();
        }

        return $request->expectsJson() ? $this->chatResponse($discussion) : back()->with('status', 'Reported. Thank you.');
    }

    /** Attach another reading to a free discussion (from the paperclip). */
    /** Rename a chat; an empty name goes back to the automatic one. */

    /** Change the part of the reading the next questions are about; empty for all of it. */
    public function pickExcerpt(Request $request, Discussion $discussion): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');
        // A quiz keeps the part it started on.
        abort_unless($discussion->canAsk() && $discussion->reading()?->isAvailable(), 409);
        $discussion->update(['excerpt' => $this->excerpt($request, $discussion->reading())]);

        return response()->json(['ok' => true]);
    }

    /** The part of the reading picked on the page, checked. */
    private function excerpt(Request $request, \App\Readings\Reading $reading): ?array
    {
        $excerpt = \App\Readings\Excerpt::parse($reading, $request->validate(['excerpt' => ['nullable', 'string', 'max:1000']])['excerpt'] ?? null);
        if ($excerpt === false) {
            throw ValidationException::withMessages(['excerpt' => 'That part of the text could not be found. Pick it again.']);
        }

        return $excerpt;
    }

    /** Add the reader's own file of instructions or context to a chat, or replace it. */
    public function putFile(Request $request, Discussion $discussion): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');
        abort_unless($discussion->canAsk(), 409);
        $discussion->file()->updateOrCreate([], ChatFile::fromRequest($request, required: true));

        return response()->json(['ok' => true]);
    }

    public function removeFile(Request $request, Discussion $discussion): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');
        abort_unless($discussion->canAsk(), 409);
        $discussion->file()->delete();

        return response()->json(['ok' => true]);
    }

    public function attach(Request $request, Discussion $discussion, ReadingLibrary $library): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $input = $request->validate(['attach' => ['required', 'string']]);
        $this->attachSlug($discussion, $input['attach'], $library);

        return response()->json(['ok' => true]);
    }

    /**
     * Attach a reading the owner may use. Readings are only ever added,
     * never swapped, so what Ibid has already read stays cached. A chat
     * without a reading takes the first one as its own.
     */
    public function attachSlug(Discussion $discussion, string $slug, ReadingLibrary $library): void
    {
        abort_unless($discussion->reading_slug === null || $discussion->canAttachMore(), 422, 'This chat already has '.Discussion::MAX_ATTACHED.' other readings attached.');
        $already = $discussion->attached_slugs ?? [];
        $allowed = array_column($library->attachable($discussion->user, array_filter([$discussion->reading_slug, ...$already])), 'slug');
        if (! in_array($slug, $allowed, true)) {
            throw ValidationException::withMessages(['attach' => 'That reading can\'t be attached here.']);
        }
        if ($discussion->reading_slug === null) {
            $discussion->update(['reading_slug' => $slug]);

            return;
        }
        abort_unless(ReadingLibrary::fitTogether($discussion->reading(), ...$discussion->attached(), ...[$library->find($slug)]), 422,
            'With that one the readings are too long for Ibid to read at once.');
        $discussion->update(['attached_slugs' => [...$already, $slug]]);
    }

    public function chat(Request $request, Discussion $discussion): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);

        return $this->chatResponse($discussion);
    }

    /** Record a click on one of the set answers. No API call: the feedback was written with the question. */
    /** The chat as a plain-text file. */
    public function export(Request $request, Discussion $discussion): \Illuminate\Http\Response
    {
        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');
        $name = 'ibid-'.($discussion->reading_slug ?? 'chat').'-'.$discussion->part.'-'.$discussion->created_at->format('Y-m-d').'.txt';
        $text = preg_replace("/\n{3,}/", "\n\n", view('discussions.export', ['discussion' => $discussion])->render());

        return response(trim($text)."\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }

    public function rename(Request $request, Discussion $discussion): RedirectResponse|JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $data = $request->validate(['title' => ['nullable', 'string', 'max:120']]);
        // A name the reader gives is kept: Ibid stops renaming the chat. Clearing it hands naming back.
        $named = filled($data['title'] ?? null);
        $discussion->forceFill(['title' => $named ? trim(preg_replace('/\s+/', ' ', $data['title'])) : null, 'title_by_reader' => $named])->save();

        return $request->expectsJson()
            ? response()->json(['title' => $discussion->load('turns')->title()])
            : back();
    }

    /** One of Ibid's answers on its own, as .txt, .html or .pdf, with the question it answers. */
    public function downloadAnswer(Request $request, Discussion $discussion, Turn $turn, string $format): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeOwner($request, $discussion);
        abort_unless($turn->discussion_id === $discussion->id && $turn->role === Turn::BAS, 404);
        $data = ['discussion' => $discussion, 'turn' => $turn, 'question' => $turn->askedBy()];
        $name = 'ibid-answer-'.$discussion->id.'-'.$turn->id.'.'.$format;
        $disposition = ($request->boolean('inline') ? 'inline' : 'attachment')."; filename=\"{$name}\"";

        if ($format === 'txt') {
            $text = preg_replace("/\n{3,}/", "\n\n", view('discussions.answer-file-text', $data)->render());

            return response(trim($text)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Content-Disposition' => $disposition]);
        }
        $html = view('discussions.answer-file', $data)->render();
        if ($format === 'html') {
            return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Disposition' => $disposition]);
        }
        $pdf = new \Dompdf\Dompdf(['defaultFont' => 'DejaVu Serif', 'isRemoteEnabled' => false]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition]);
    }

    /** Saves what the reader is typing, so a refresh or another device doesn't lose it. */
    public function saveDraft(Request $request, Discussion $discussion): JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $draft = (string) $request->validate(['draft' => ['nullable', 'string', 'max:'.Tutor::MAX_CHARS]])['draft'];
        $discussion->forceFill(['draft' => trim($draft) === '' ? null : $draft])->save();

        return response()->json(['saved' => true, 'saved_at' => now()->toIso8601String()]);
    }

    public function answer(Request $request, Discussion $discussion): RedirectResponse|JsonResponse
    {
        // Whatever was being typed in the answer box is being sent now.
        if (! $request->boolean('aside')) {
            $discussion->forceFill(['draft' => null])->save();
        }

        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');
        abort_if($discussion->isFinished(), 409);

        if ($discussion->isOpenEnded()) {
            // The student's question; Ibid answers it on the next call.
            abort_unless($discussion->canAsk(), 409);
            $text = trim($request->validate(['answer' => ['required', 'string', 'max:'.Tutor::MAX_CHARS]])['answer']);
            // "Find" asks the small model for the passages only.
            $discussion->turns()->create(['role' => Turn::STUDENT, 'body' => $text, 'find' => $request->boolean('find'), 'excerpt' => $discussion->excerpt]);

            return $request->expectsJson()
                ? $this->chatResponse($discussion)
                : redirect()->route('discussions.show', $discussion);
        }

        if ($request->boolean('aside')) {
            // A question on the side, mid-quiz; Ibid answers it on the next call and the open question stays open.
            abort_unless($discussion->canAskAside(), 409);
            $text = trim($request->validate(['answer' => ['required', 'string', 'max:'.Tutor::MAX_CHARS]])['answer']);
            $discussion->turns()->create(['role' => Turn::STUDENT, 'body' => $text, 'aside' => true]);

            return $request->expectsJson()
                ? $this->chatResponse($discussion)
                : redirect()->route('discussions.show', $discussion);
        }

        abort_if($discussion->awaitingQuestion(), 409);
        $question = $discussion->openQuestion() ?? abort(409);

        if ($discussion->isFree()) {
            // Ibid assesses it on the next call (which also asks the next question).
            // "I don't know" (the button, or typed) isn't graded: Ibid walks through it instead.
            $text = $request->boolean('dont_know')
                ? "I don't know"
                : trim($request->validate(['answer' => ['required', 'string', 'max:'.Tutor::MAX_CHARS]])['answer']);
            $discussion->turns()->create([
                'role' => Turn::STUDENT,
                'body' => $text,
                'verdict' => Turn::saysDontKnow($text) ? Turn::UNSURE : null,
            ]);

            return $request->expectsJson()
                ? $this->chatResponse($discussion)
                : redirect()->route('discussions.show', $discussion);
        }

        if ($request->boolean('dont_know')) {
            // Not graded: the page shows the right answer and why, without a red mark.
            $discussion->turns()->create(['role' => Turn::STUDENT, 'body' => "I don't know", 'verdict' => Turn::UNSURE]);
        } else {
            $this->recordChoice($request, $discussion, $question);
        }

        if ($discussion->lastQuestionAsked()) {
            $discussion->forceFill(['finished_at' => now()])->save();
        }

        if ($request->expectsJson()) {
            return $this->chatResponse($discussion);
        }

        return redirect()->to(route('discussions.show', $discussion).'#q'.$discussion->questionCount());
    }

    private function recordChoice(Request $request, Discussion $discussion, Turn $question): void
    {
        $choice = (int) $request->validate([
            'choice' => ['required', 'integer', 'min:0', 'max:'.(count($question->options) - 1)],
        ])['choice'];
        $option = $question->options[$choice];

        $discussion->turns()->create([
            'role' => Turn::STUDENT,
            'body' => $option['text'],
            'choice' => $choice,
            'correct' => $option['correct'],
        ]);
    }

    /**
     * Ibid writes the next question. The page calls this as soon as no
     * question is open (on arrival, and right after an answer, so the next
     * question is written while the student reads the explanation).
     */
    public function next(Request $request, Discussion $discussion, Tutor $tutor): RedirectResponse|JsonResponse
    {
        $this->authorizeOwner($request, $discussion);
        $discussion->load('turns');

        // A reload or second tab while Ibid is writing: let the first request finish.
        $lock = Cache::lock("discussion:{$discussion->id}:next", 300);
        if (! $discussion->awaitingQuestion() || ! $lock->get()) {
            return $request->expectsJson()
                ? $this->chatResponse($discussion, status: 409)
                : abort(409);
        }

        set_time_limit(300);

        try {
            $tutor->nextQuestion($discussion);
        } catch (MissingApiKey $e) {
            return $this->failed($request, $e->getMessage(), settings: true);
        } catch (Throwable $e) {
            report($e);

            return $this->failed($request, $this->message($e));
        } finally {
            $lock->release();
        }
        // Name the chat once the reader has their answer.
        \Illuminate\Support\defer(fn () => ($d = $discussion->fresh()) && $tutor->nameChat($d));

        if ($request->expectsJson()) {
            return $this->chatResponse($discussion);
        }

        return redirect()->to(route('discussions.show', $discussion).'#q'.$discussion->fresh()->questionCount());
    }

    private function failed(Request $request, string $message, bool $settings = false): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => $message, 'settings' => $settings], 422);
        }

        return back()->with('error', $message);
    }

    private function chatResponse(Discussion $discussion, int $status = 200): JsonResponse
    {
        $discussion->load('turns');

        return response()->json([
            'html' => view('discussions.chat', ['discussion' => $discussion])->render(),
            'pending' => $discussion->awaitingQuestion(),
        ], $status);
    }

    /**
     * Delete a discussion and its turns. Free credit is tracked on the user
     * (server_spend_usd), so deleting doesn't give any back.
     */
    public function destroy(Request $request, Discussion $discussion): RedirectResponse
    {
        $this->authorizeOwner($request, $discussion);

        $discussion->turns()->delete();
        $discussion->delete();

        return ($discussion->reading_slug ? redirect()->route('readings.show', $discussion->reading_slug) : redirect()->route('home'))->with('status', 'Chat deleted.');
    }

    public function finish(Request $request, Discussion $discussion): RedirectResponse
    {
        $this->authorizeOwner($request, $discussion);

        if (! $discussion->isFinished()) {
            $discussion->forceFill(['finished_at' => now()])->save();
        }

        return redirect()->route('discussions.show', $discussion);
    }

    private function needsKey(Request $request, ?string $message = null): RedirectResponse
    {
        $request->session()->put('url.intended', route('home'));

        return redirect()->route('settings')->with('error', $message ?? ($request->user()->server_spend_usd > 0
            ? 'Your free credit is used up. Add your own Anthropic API key to keep going. Rather not deal with API keys? Write to '.config('bas.contact_email').' and we will work something out.'
            : 'Add your Anthropic API key to start a chat.'));
    }

    private function authorizeOwner(Request $request, Discussion $discussion): void
    {
        abort_unless($discussion->user_id === $request->user()->id, 404);
    }

    private function message(Throwable $e): string
    {
        $message = $e instanceof \RuntimeException
            ? $e->getMessage()
            : 'Ibid could not be reached just now. Please try again.';

        // Ask readers to report what went wrong; these errors are rare and worth knowing about.
        return $message.' If it keeps happening, please write to '.config('bas.contact_email').' and say what you were doing.';
    }
}
