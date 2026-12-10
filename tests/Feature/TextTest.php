<?php

use App\Models\Discussion;
use App\Models\Turn;
use App\Models\User;
use App\Models\UserText;
use App\Notifications\TranscriptionReported;
use App\Bas\Tutor;
use App\Readings\CitationChecker;
use App\Readings\Paginator;
use Tests\Support\FakeTutor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'admin@example.com', 'anthropic_api_key' => 'sk-ant-test-users-own-key']);
    $this->tutor = new FakeTutor(app(CitationChecker::class));
    $this->app->instance(Tutor::class, $this->tutor);
});

afterEach(function () {
    UserText::all()->each->delete();
});

test('the paginator keeps markers, splits at page breaks or printed numbers, or numbers paragraphs', function () {
    expect(Paginator::paginate("=== p. 3 ===\n\nAlpha.\n\n=== p. 4 ===\n\nBeta.")['mode'])->toBe('marked');

    $breaks = Paginator::paginate("Alpha.\fBeta.\fGamma.", 'auto', 223);
    expect($breaks)->toMatchArray(['mode' => 'breaks', 'pages' => 3])->and($breaks['text'])->toContain("=== p. 223 ===\n\nAlpha.")->toContain('=== p. 225 ===');

    $numbers = Paginator::paginate("Title\n12\nOne.\n13\nTwo.\n14\nThree.\n");
    expect($numbers)->toMatchArray(['mode' => 'numbers', 'pages' => 4])->and($numbers['text'])->toContain("=== p. 13 ===\n\nTwo.");

    $paras = Paginator::paginate("First paragraph.\n\nSecond one.\n");
    expect($paras)->toMatchArray(['mode' => 'paragraphs', 'pages' => 2])->and($paras['text'])->toContain('=== § 2 ===');
});

test('a reader adds their own text, private to them, chats about it and fixes it', function () {
    $this->actingAs($this->user);
    $this->get(route('texts.index'))->assertOk()->assertSee('Add a text');
    $file = UploadedFile::fake()->createWithContent('grafton.txt', "Footnotes matter.\fCritical arguments chan constructive ones.\fEnd.");
    $this->post(route('texts.store'), ['file' => $file, 'author' => 'Grafton', 'title' => 'The footnote', 'year' => '1997', 'pages' => 'breaks', 'first_page' => 223])->assertRedirect();
    $text = UserText::sole();
    expect($text->paginated_as)->toBe('breaks')->and($text->text())->toContain('=== p. 224 ===');
    $this->get(route('texts.show', $text))->assertOk()->assertSee('p. 223')->assertSee('Chat about this text');
    // Not on the admin's transcription page, even for the admin.
    $this->get(route('readings.text', 'own-'.$text->id))->assertNotFound();
    $this->get(route('home', ['attach' => 'own-'.$text->id]))->assertSee('own-'.$text->id);

    // Someone else can't see it, attach it or start a chat on it.
    $other = User::factory()->create(['approved_at' => now()]);
    $this->actingAs($other)->get(route('texts.show', $text))->assertNotFound();
    $this->post(route('discussions.start'), ['question' => 'Hi', 'attach' => ['own-'.$text->id]])->assertSessionHasErrors('attach.0');
    $this->post(route('discussions.store', 'own-'.$text->id), ['part' => 'discussion', 'question' => 'Hi'])->assertNotFound();

    // Its owner chats about it; Ibid flags a transcription error, which they fix themselves.
    $this->actingAs($this->user);
    $this->tutor->replies = [['answer' => 'Critical ones won (p. 224).', 'beyond' => '', 'citations' => [], 'transcription_issues' => [
        ['page' => 'p. 224', 'text' => 'arguments chan constructive', 'correction' => 'arguments than constructive'],
        ['page' => 'p. 224', 'text' => 'not in the text at all', 'correction' => 'x'],
    ]]];
    $this->post(route('discussions.start'), ['question' => 'Which won?', 'attach' => ['own-'.$text->id]]);
    $chat = Discussion::sole();
    expect($chat->reading_slug)->toBe('own-'.$text->id);
    $this->postJson(route('discussions.next', $chat))->assertOk();
    expect($chat->turns()->where('role', Turn::BAS)->sole()->issues)->toHaveCount(1);
    $this->get(route('discussions.show', $chat))->assertSee('Possible transcription error')->assertSee('Fix it in your text')->assertDontSee('Report this');

    $fixed = str_replace('chan', 'than', $text->text());
    $this->put(route('texts.update', $text), ['author' => 'Grafton', 'title' => 'The footnote', 'body' => $fixed])->assertRedirect(route('texts.show', $text));
    expect($text->fresh()->text())->toContain('arguments than constructive');
    $this->put(route('texts.update', $text), ['author' => 'Grafton', 'title' => 'The footnote', 'body' => 'no markers'])->assertSessionHasErrors('body');

    // Added from a chat's paperclip: attached there.
    $this->post(route('texts.store'), ['file' => UploadedFile::fake()->createWithContent('b.txt', "One.\n\nTwo."), 'author' => 'B', 'title' => 'B', 'pages' => 'auto', 'chat' => $chat->id])
        ->assertRedirect(route('discussions.show', $chat));
    expect($chat->fresh()->attached_slugs)->toBe(['own-'.UserText::latest('id')->first()->id]);

    $this->delete(route('texts.destroy', $text))->assertRedirect(route('texts.index'));
    expect(is_file($text->path()))->toBeFalse();
});

test('uploads are .txt only, 1 MB at most, 20 per reader', function () {
    $this->actingAs($this->user);
    $this->post(route('texts.store'), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'author' => 'A', 'title' => 'A', 'pages' => 'auto'])->assertSessionHasErrors('file');
    $this->post(route('texts.store'), ['file' => UploadedFile::fake()->createWithContent('big.txt', str_repeat("word word word\n\n", 80000)), 'author' => 'A', 'title' => 'A', 'pages' => 'auto'])->assertSessionHasErrors('file');
    for ($i = 0; $i < UserText::MAX_PER_USER; $i++) {
        $this->user->texts()->create(['author' => 'A', 'title' => 'T'.$i, 'paginated_as' => 'marked', 'bytes' => 1]);
    }
    $this->post(route('texts.store'), ['file' => UploadedFile::fake()->createWithContent('a.txt', 'x'), 'author' => 'A', 'title' => 'A', 'pages' => 'auto'])->assertSessionHasErrors('file');
});

test('a transcription error in a library text can be reported to the collection owner', function () {
    Notification::fake();
    config(['bas.admin_emails' => ['owner@example.org']]);
    $this->actingAs($this->user);
    $this->tutor->replies = [['answer' => 'See p. 686.', 'beyond' => '', 'citations' => [], 'transcription_issues' => [
        ['page' => 'p. 686', 'text' => 'Placeholder text for page 686', 'correction' => 'Placeholder text, page 686'],
    ]]];
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'Typos?']);
    $chat = Discussion::sole();
    $this->postJson(route('discussions.next', $chat))->assertOk();
    $turn = $chat->turns()->where('role', Turn::BAS)->sole();
    $this->get(route('discussions.show', $chat))->assertSee('Report this')->assertDontSee('Fix it in your text');

    $this->post(route('discussions.report', [$chat, $turn, 0]))->assertRedirect();
    $this->post(route('discussions.report', [$chat, $turn, 0]))->assertRedirect();
    expect(\App\Models\TranscriptionReport::count())->toBe(1)->and($turn->fresh()->issues[0]['reported'])->toBeTrue();
    Notification::assertSentOnDemand(TranscriptionReported::class);
    $this->get(route('discussions.show', $chat))->assertSee('Reported, thank you');
});
