<?php

use App\Bas\MissingApiKey;
use App\Bas\Tutor;
use App\Models\Discussion;
use App\Models\Turn;
use App\Models\User;
use App\Readings\CitationChecker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeTutor;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'admin@example.com', 'anthropic_api_key' => 'sk-ant-test-users-own-key']);
    $this->tutor = new FakeTutor(app(CitationChecker::class));
    $this->app->instance(Tutor::class, $this->tutor);
});

/** Start a part and have Ibid write question 1, as the page does. */
function start(string $slug = 'hempel-1962', string $part = 'terms')
{
    $response = test()->post("/readings/{$slug}/chats", ['part' => $part, 'mode' => 'choice']);
    $discussion = Discussion::latest('id')->first();

    return $discussion ? test()->post(route('discussions.next', $discussion)) : $response;
}

test('the reading page offers four ways in, a model choice, and starts a chat', function () {
    $this->actingAs($this->user)->get(route('readings.show', 'hempel-1962'))
        ->assertOk()
        ->assertSee('Find a passage')->assertSee('Ask a question')->assertSee('Quiz (factual)')->assertSee('Quiz (conceptual)')
        ->assertSee('Ask Ibid anything about this text')
        ->assertDontSee('Hard')->assertDontSee('Multiple choice')
        ->assertSee(route('discussions.store', 'hempel-1962'));

    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'arguments', 'level' => 'hard', 'mode' => 'free'])
        ->assertRedirect();
    expect($this->user->discussions()->first())
        ->part->toBe('arguments')->level->toBe('hard')->mode->toBe('free');
});

test('a reading without a transcription, or a hidden one, has no setup page', function () {
    $this->actingAs($this->user)->get(route('readings.show', 'goldstein-1999'))->assertNotFound();
    $this->get(route('readings.show', 'ismael-2014'))->assertNotFound();
});

test('old discussion links redirect to chats', function () {
    $this->actingAs($this->user)->get('/discussions')->assertRedirect('/chats');
    $this->get('/discussions/7')->assertRedirect('/chats/7');
});

test('the home page lists the courses; a course page lists its readings by week, each card opening its reading', function () {
    $this->actingAs($this->user)->get('/library')
        ->assertOk()
        ->assertSee('Browse literature')->assertSee('POS II')
        ->assertSee(route('courses.show', 'pos-2'));

    $this->get(route('courses.show', 'pos-2'))
        ->assertOk()
        ->assertSee('Library')->assertSee('Philosophy of Science II')
        ->assertSee('Week 1: Explanation')
        ->assertSee('Two Basic Types of Scientific Explanation')
        ->assertDontSee('Start chat')->assertSee('bas-card-link', false)->assertSee(route('readings.show', 'hempel-1962'))
        ->assertSee('Real Patterns')
        ->assertSee('No transcription yet');

    $this->get(route('courses.show', 'nope'))->assertNotFound();

    // Only quotes marked for the home page are shown, signed with the author's name; the reference sits behind it.
    $this->get('/')->assertDontSee('Placeholder text for page 686')
        ->assertSee('Placeholder text for page 80')->assertSee('— Andrea Woody')->assertSee('“Re-orienting Discussions of Scientific Explanation', false);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee(route('courses.show', 'pos-2'));
});

test('starting a part opens the chat at once; the page then has Ibid write question 1 with the whole text', function () {
    $this->tutor->replies = [FakeTutor::reply('What does Hempel mean by "explanans"?')];

    $response = $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'arguments', 'mode' => 'choice']);

    $discussion = Discussion::sole();
    $response->assertRedirect(route('discussions.show', $discussion));
    expect($this->tutor->requests)->toBe([]);
    $this->get(route('discussions.show', $discussion))->assertSee('data-pending="1"', false)->assertSee('bas-typing');

    $this->postJson(route('discussions.next', $discussion))
        ->assertOk()
        ->assertJson(['pending' => false])
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'What does Hempel mean by &quot;explanans&quot;?'));
    expect($discussion->part)->toBe('arguments');
    expect($discussion->turns()->sole()->options)->toHaveCount(4);

    $request = $this->tutor->requests[0];
    expect($request['system'][1]['text'])->toContain('<page label="p. 685">')->toContain('<page label="p. 694">');
    expect($request['system'][1]['cacheControl'])->toBe(['type' => 'ephemeral', 'ttl' => '1h']);
    expect($request['messages'][0]['content'])->toContain('<part>arguments</part>');

    $this->get(route('discussions.show', $discussion))
        ->assertSee('What does Hempel mean by &quot;explanans&quot;?', false)
        ->assertSee('Question 1')->assertDontSee('Question 1 of')
        ->assertSee('Answer 3');
});

test('an unknown part is refused', function () {
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'vibes', 'mode' => 'choice'])->assertSessionHasErrors('part');
    expect(Discussion::count())->toBe(0);
});

test('clicking an answer shows its page-cited explanation without calling Ibid', function () {
    $this->tutor->replies = [FakeTutor::reply(correct: 2, citations: [
        ['page' => 'p. 685', 'quote' => 'This placeholder page stands in for the real transcription', 'highlight' => 'stands in for'],
        ['page' => 'p. 690', 'quote' => 'Hempel never wrote this sentence anywhere'],
    ])];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    $this->post(route('discussions.answer', $discussion), ['choice' => 0])
        ->assertRedirect(route('discussions.show', $discussion).'#q1');

    expect(count($this->tutor->requests))->toBe(1);
    $answer = $discussion->turns()->where('role', Turn::STUDENT)->sole();
    expect($answer->choice)->toBe(0);
    expect($answer->correct)->toBeFalse();

    $bas = $discussion->turns()->where('role', Turn::BAS)->sole();
    expect($bas->options[2]['citations'][0])->toMatchArray(['page' => 'p. 685', 'verified' => true]);
    expect($bas->options[2]['citations'][1]['verified'])->toBeFalse();

    $this->get(route('discussions.show', $discussion))
        ->assertSee('Not quite')
        ->assertSee('<mark>stands in for</mark>', false)
        ->assertDontSee('emphasis mine')
        ->assertSee('Answer 0 is not what the text says')
        ->assertSee('The right answer')
        ->assertSee('not found in text')
        ->assertSee('Next question');

    // A second click on the same question is refused.
    $this->post(route('discussions.answer', $discussion), ['choice' => 2])->assertStatus(409);
});

test('the next question is asked with the student\'s earlier choices in the conversation', function () {
    $this->tutor->replies = [FakeTutor::reply(correct: 1), FakeTutor::reply('Q2')];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    $this->post(route('discussions.answer', $discussion), ['choice' => 1]);
    $this->post(route('discussions.next', $discussion))->assertRedirect(route('discussions.show', $discussion).'#q2');

    $messages = $this->tutor->requests[1]['messages'];
    expect($messages[1]['role'])->toBe('assistant');
    expect($messages[1]['content'][0])->toBe(['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-1']);
    expect($messages[2]['content'])->toContain('I chose B: "Answer 1" (the right answer)')->toContain('Please ask question 2.');

    // Can't skip ahead while a question is open.
    $this->post(route('discussions.next', $discussion))->assertStatus(409);
});

test('the part runs until Ibid marks the last question, then ends with a score and pages to reread', function () {
    $this->tutor->replies = array_map(fn ($i) => FakeTutor::reply("Q{$i}", correct: 0, last: $i === 5), range(1, 5));
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    foreach (range(1, 5) as $i) {
        $this->post(route('discussions.answer', $discussion), ['choice' => $i <= 3 ? 0 : 1]);
        if ($i < 5) {
            $this->post(route('discussions.next', $discussion));
        }
    }

    $discussion->refresh()->load('turns');
    expect($discussion->isFinished())->toBeTrue();
    expect($discussion->score())->toBe(3);
    expect($discussion->pagesToReread())->toBe(['p. 685']);
    expect(count($this->tutor->requests))->toBe(5);

    $this->get(route('discussions.show', $discussion))
        ->assertSee('Question 5 (the last)')
        ->assertSee('3 of 5')
        ->assertSee('Worth rereading: 685')
        ->assertSee('Go on to arguments');
    $this->post(route('discussions.next', $discussion))->assertStatus(409);
});

test('a malformed question from Ibid is not saved', function () {
    $bad = FakeTutor::reply();
    $bad['options'][0]['correct'] = true; // two right answers
    $this->tutor->replies = [$bad];

    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice']);

    $this->postJson(route('discussions.next', Discussion::sole()))->assertStatus(422)->assertJsonStructure(['error']);
    expect(Turn::count())->toBe(0);
});

test('if Ibid fails on the next question, the discussion stays as it was', function () {
    $this->tutor->replies = [FakeTutor::reply(), new RuntimeException('Ibid ran out of room mid-reply. Please try again.')];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->post(route('discussions.answer', $discussion), ['choice' => 1]);

    $this->from(route('discussions.show', $discussion))
        ->post(route('discussions.next', $discussion))
        ->assertRedirect(route('discussions.show', $discussion))
        ->assertSessionHas('error', fn ($e) => str_starts_with($e, 'Ibid ran out of room mid-reply. Please try again.'));

    expect($discussion->turns()->count())->toBe(2);
});

test('a part can be ended early', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    $this->post(route('discussions.finish', $discussion))->assertRedirect(route('discussions.show', $discussion));
    expect($discussion->fresh()->isFinished())->toBeTrue();
    $this->post(route('discussions.answer', $discussion), ['choice' => 1])->assertStatus(409);
});

test('readings without a transcription cannot be discussed', function () {
    $this->actingAs($this->user);
    start('dennett-1991')->assertNotFound();
    start('no-such-reading')->assertNotFound();
});

test('discussions are private to their owner', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    $other = User::factory()->create();
    $this->actingAs($other)->get(route('discussions.show', $discussion))->assertNotFound();
    $this->actingAs($other)->post(route('discussions.answer', $discussion), ['choice' => 1])->assertNotFound();
    $this->actingAs($other)->post(route('discussions.next', $discussion))->assertNotFound();
});

test('a reading lists its chats; the old chat list redirects home', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start('woody-2015', 'arguments');
    $this->post(route('discussions.store', 'woody-2015'), ['part' => 'discussion', 'question' => 'What does Woody mean by functional explanation?']);

    $this->get(route('readings.show', 'woody-2015'))->assertOk()
        ->assertSee('Your chats on this reading')->assertSee('Quiz (conceptual)')->assertSee('What does Woody mean by functional explanation?');
    $this->get(route('readings.show', 'hempel-1962'))->assertDontSee('Your chats on this reading');
    $this->get('/chats')->assertRedirect('/');
});

test('discussions run on the user\'s own API key', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start();

    expect($this->tutor->requests[0]['api_key'])->toBe('sk-ant-test-users-own-key');
});

test('without an API key, starting a discussion sends you to Settings', function () {
    $this->user->forceFill(['anthropic_api_key' => null])->save();
    config(['bas.anthropic.server_key' => null]);

    $this->actingAs($this->user)->get('/')->assertSee('Add your key');
    start()->assertRedirect(route('settings'))->assertSessionHas('error');

    expect(Discussion::count())->toBe(0);
    expect($this->tutor->requests)->toBe([]);
});

test('a key Anthropic rejects mid-discussion points to Settings', function () {
    $this->tutor->replies = [FakeTutor::reply(), new MissingApiKey('Anthropic did not accept your API key. Check it in Settings.')];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->post(route('discussions.answer', $discussion), ['choice' => 1]);

    $this->from(route('discussions.show', $discussion))
        ->post(route('discussions.next', $discussion))
        ->assertRedirect(route('discussions.show', $discussion))
        ->assertSessionHas('error', 'Anthropic did not accept your API key. Check it in Settings.');
});

test('a discussion from the free-text version still opens', function () {
    $discussion = $this->user->discussions()->create(['reading_slug' => 'hempel-1962', 'part' => 'terms']);
    $discussion->turns()->create(['role' => Turn::BAS, 'body' => '', 'question' => 'What is Hempel\'s main claim?']);

    $this->actingAs($this->user)->get(route('discussions.show', $discussion))
        ->assertOk()
        ->assertSee('What is Hempel&#039;s main claim?', false)
        ->assertSee('earlier version of Ibid');
});

test('the footer links to About and Privacy; About has the source code and the contact address', function () {
    $this->get('/login')->assertSee(route('about'))->assertSee(route('privacy'))->assertDontSee('https://github.com/veazmanov/ibid');
    $this->get(route('about'))->assertSee('https://github.com/veazmanov/ibid')->assertSee('mailto:victor@azmanov.net', false);
});

test('a discussion can be deleted by its owner, without giving back free credit', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->user->forceFill(['server_spend_usd' => 0.25])->save();

    $other = User::factory()->create();
    $this->actingAs($other)->delete(route('discussions.destroy', $discussion))->assertNotFound();

    $this->actingAs($this->user)->delete(route('discussions.destroy', $discussion))
        ->assertRedirect(route('readings.show', $discussion->reading_slug));
    expect(Discussion::count())->toBe(0);
    expect(Turn::count())->toBe(0);
    expect($this->user->fresh()->server_spend_usd)->toEqual(0.25);
});

test('answering from the page returns the updated chat, waiting on the next question', function () {
    $this->tutor->replies = [FakeTutor::reply(correct: 1)];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();

    $this->postJson(route('discussions.answer', $discussion), ['choice' => 1])
        ->assertOk()
        ->assertJson(['pending' => true])
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Right') && str_contains($html, 'bas-typing'));
});

test('while Ibid is already writing, a second request waits instead of asking twice', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice']);
    $discussion = Discussion::sole();

    $lock = Cache::lock("discussion:{$discussion->id}:next", 300);
    $lock->get();
    $this->postJson(route('discussions.next', $discussion))->assertStatus(409)->assertJson(['pending' => true]);
    expect($this->tutor->requests)->toBe([]);
    $lock->release();

    $this->getJson(route('discussions.chat', $discussion))->assertOk()->assertJson(['pending' => true]);
});

test('a part can be started at a level, which Ibid is told and the page shows', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'level' => 'hard']);
    $discussion = Discussion::sole();
    expect($discussion->level)->toBe('hard');

    $this->post(route('discussions.next', $discussion));
    expect($this->tutor->requests[0]['messages'][0]['content'])->toContain('<level>hard</level>');
    $this->get(route('discussions.show', $discussion))->assertSee('Terms · Hard');

    $this->post('/readings/hempel-1962/chats', ['part' => 'terms', 'level' => 'impossible'])->assertSessionHasErrors('level');
    $this->post('/readings/hempel-1962/chats', ['part' => 'terms']);
    expect(Discussion::latest('id')->first())->level->toBe('easy')->mode->toBe('free');
    // Older chats' "new questions" buttons still send medium: they start at Easy.
    $this->post('/readings/hempel-1962/chats', ['part' => 'terms', 'level' => 'medium'])->assertSessionDoesntHaveErrors();
    expect(Discussion::latest('id')->first()->level)->toBe('easy');
});

test('free answers: the student writes, Ibid assesses against the text and asks the next question in one reply', function () {
    $this->tutor->replies = [
        FakeTutor::freeReply(question: 'Q1'),
        ...array_map(fn ($i) => FakeTutor::freeReply($i % 2 ? 'right' : 'partly', "Assessment {$i} (p. 686).", $i < 5 ? 'Q'.($i + 1) : '', last: $i === 4), range(1, 5)),
    ];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'arguments', 'level' => 'easy', 'mode' => 'free']);
    $discussion = Discussion::sole();
    expect($discussion->mode)->toBe('free');

    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Q1') && str_contains($html, 'Your answer, in your own words'));
    expect($this->tutor->requests[0]['schema'])->toBe(Tutor::freeSchema());
    expect($this->tutor->requests[0]['messages'][0]['content'])->toContain('<mode>free</mode>');

    // Answering costs nothing by itself; the page then asks Ibid to assess it.
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'It is the sentence describing what is explained.'])
        ->assertOk()->assertJson(['pending' => true]);
    expect(count($this->tutor->requests))->toBe(1);

    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Assessment 1') && str_contains($html, '<mark>page 686</mark>') && str_contains($html, 'Q2'));
    expect($this->tutor->requests[1]['messages'][2]['content'])
        ->toContain('<answer>')->toContain('It is the sentence describing what is explained.')->toContain('please ask question 2.');
    expect($discussion->turns()->where('role', Turn::STUDENT)->sole()->verdict)->toBe('right');

    foreach (range(2, 5) as $i) {
        $this->postJson(route('discussions.answer', $discussion), ['answer' => "Answer {$i}"]);
        $this->postJson(route('discussions.next', $discussion))->assertOk();
    }

    $discussion->refresh()->load('turns');
    expect($discussion->isFinished())->toBeTrue();
    expect($this->tutor->requests[5]['messages'][10]['content'])->toContain('That was the last question');
    expect($discussion->score())->toBe(3);
    expect($discussion->partlyCount())->toBe(2);
    expect($discussion->pagesToReread())->toBe(['p. 686']);
    $this->get(route('discussions.show', $discussion))->assertSee('3 of 5')->assertSee('and 2 partly')->assertDontSee('@if')->assertDontSee('@endif')->assertSee('Free answer');
    $this->postJson(route('discussions.next', $discussion))->assertStatus(409);
});

test('an empty free answer is refused', function () {
    $this->tutor->replies = [FakeTutor::freeReply()];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'free']);
    $discussion = Discussion::sole();
    $this->post(route('discussions.next', $discussion));

    $this->postJson(route('discussions.answer', $discussion), ['answer' => ''])->assertStatus(422);
    expect($discussion->turns()->count())->toBe(1);
});

test('in a free discussion the student asks and Ibid answers from the text, as long as they like, with no score', function () {
    $n = 7;
    $this->tutor->replies = array_map(fn ($i) => ['answer' => "Answer {$i} (p. 686).", 'citations' => [['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686']]], range(1, $n));
    // Answers are free text and the level doesn't apply, whatever the form says.
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'discussion', 'mode' => 'choice']);
    $discussion = Discussion::sole();
    expect($discussion->mode)->toBe('free')->and($discussion->isOpenEnded())->toBeTrue();

    // Nothing to ask Ibid for until the student asks.
    $discussion->load('turns');
    expect($discussion->awaitingQuestion())->toBeFalse()->and($discussion->canAsk())->toBeTrue();
    $this->get(route('discussions.show', $discussion))->assertSee('Ask me anything about this text')->assertSee('data-pending="0"', false);
    $this->postJson(route('discussions.next', $discussion))->assertStatus(409);
    expect($this->tutor->requests)->toBe([]);

    foreach (range(1, $n) as $i) {
        $this->postJson(route('discussions.answer', $discussion), ['answer' => "Why {$i}?"])->assertOk()->assertJson(['pending' => true]);
        $this->postJson(route('discussions.next', $discussion))->assertOk()
            ->assertJsonPath('html', fn ($html) => str_contains($html, "Answer {$i}") && str_contains($html, '<mark>page 686</mark>'))
            ->assertJsonPath('pending', false);
    }

    expect($this->tutor->requests[0]['schema'])->toBe(Tutor::answerSchema());
    expect($this->tutor->requests[0]['messages'])->toHaveCount(1);
    expect($this->tutor->requests[0]['messages'][0]['content'])->toContain('<part>discussion</part>')->toContain('<question>')->toContain('Why 1?');
    expect(end($this->tutor->requests)['messages'])->toHaveCount(2 * $n - 1);
    expect(end($this->tutor->requests)['messages'][2 * $n - 2]['content'])->toBe("<question>\nWhy {$n}?\n</question>");

    $discussion->refresh()->load('turns');
    expect($discussion->isFinished())->toBeFalse()->and($discussion->score())->toBe(0);

    $this->post(route('discussions.finish', $discussion));
    $this->get(route('discussions.show', $discussion))
        ->assertSee('the end of this discussion')->assertDontSee('You got')->assertSee('Free discussion')->assertDontSee('Free discussion · Easy');
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'One more?'])->assertStatus(409);
});

test('a question typed on the reading page starts a free discussion with it', function () {
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'citations' => []]];
    $this->actingAs($this->user)->get(route('readings.show', 'hempel-1962'))->assertSee("'discussion'", false);

    $this->post(route('discussions.store', 'hempel-1962'), ['question' => 'What is an explanandum?', 'level' => 'easy', 'mode' => 'free'])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->part)->toBe('discussion')->and($discussion->turns()->sole()->body)->toBe('What is an explanandum?')
        ->and($discussion->awaitingQuestion())->toBeTrue();
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'It is what is explained'));

    // A quiz button starts that quiz, at Easy with free answers.
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'terms', 'question' => '', 'level' => 'easy', 'mode' => 'free']);
    expect(Discussion::latest('id')->first())->part->toBe('terms')->level->toBe('easy')->mode->toBe('free');
});

test('the about page explains how Ibid works, to readers and to visitors who are not logged in', function () {
    $this->get(route('about'))->assertOk()->assertSee('How Ibid works')->assertSee('transcription')->assertSee('Claude')->assertSee('Log in');
    $this->actingAs($this->user)->get(route('about'))->assertOk()->assertSee('Find a passage')->assertSee('Mentioned in')->assertSee('Log out');
    $this->get(route('settings'))->assertSee('Each chat keeps the model it started with');
});

test('the sidebar is the same on every page, with one New chat, and an ended chat with no answers shows no score', function () {
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'arguments', 'mode' => 'choice']);
    $discussion = Discussion::sole();
    $this->post(route('discussions.finish', $discussion));

    // No second, nested list inside a reading or a chat on one.
    foreach (['/', route('about'), route('settings'), route('readings.show', 'hempel-1962'), route('discussions.show', $discussion)] as $url) {
        $html = $this->get($url)->assertSee('bas-sidebar', false)->assertSee('New chat')->assertSee('Library')->assertSee('POS II')
            ->assertSee('Quiz (conceptual)')->assertDontSee('on Hempel (1962/1998)')->getContent();
        expect(substr_count($html, 'bas-new-chat'))->toBe(1);
    }
    $this->get(route('discussions.show', $discussion))->assertSee('is-current', false);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('finished')->assertDontSee('0 of 0 right');
});

test('free answers: "I don\'t know" (the button, or typed) gets a walk-through with no verdict and no red mark', function () {
    $this->tutor->replies = [
        FakeTutor::freeReply(question: 'Q1'),
        FakeTutor::freeReply('none', 'Here the text says (p. 686).', 'Q2'),
        FakeTutor::freeReply('wrong', 'Walk-through two (p. 686).', 'Q3'),
    ];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'free']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, "I don't know") && str_contains($html, 'bas-dont-know'));

    $this->postJson(route('discussions.answer', $discussion), ['dont_know' => 1])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, "Let&#039;s look at it together") && ! str_contains($html, 'Not quite') && ! str_contains($html, 'is-wrong'));
    expect($this->tutor->requests[1]['messages'][2]['content'])->toContain("I don't know this one")->toContain('verdict "none"')->not->toContain('<answer>');

    // Typed, and the model grades it anyway: still not graded.
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'no idea, sorry'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk();

    $answers = $discussion->turns()->where('role', Turn::STUDENT)->get();
    expect($answers->pluck('verdict')->all())->toBe([Turn::UNSURE, Turn::UNSURE]);
    expect($answers->pluck('correct')->all())->toBe([null, null]);
    $this->get(route('discussions.show', $discussion))->assertDontSee('Not quite');
});

test('multiple choice: "I don\'t know" shows the right answer without a red mark and is not counted wrong', function () {
    $this->tutor->replies = [FakeTutor::reply(correct: 2), FakeTutor::reply(correct: 1)];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->get(route('discussions.show', $discussion))->assertSee("I don't know", false);

    $this->post(route('discussions.answer', $discussion), ['dont_know' => 1])->assertRedirect();
    $answer = $discussion->turns()->where('role', Turn::STUDENT)->sole();
    expect($answer->verdict)->toBe(Turn::UNSURE)->and($answer->correct)->toBeNull()->and($answer->choice)->toBeNull();

    $this->get(route('discussions.show', $discussion))
        ->assertSee("Let&#039;s look at it together", false)
        ->assertSee('The answer is C')
        ->assertDontSee('Not quite');

    $this->post(route('discussions.next', $discussion));
    expect(last($this->tutor->requests)['messages'][2]['content'])->toContain("I didn't know this one");
});

test('only short "I don\'t know"-style answers count as not knowing', function (string $text, bool $unsure) {
    expect(Turn::saysDontKnow($text))->toBe($unsure);
})->with([
    ["I don't know", true], ['I don’t know.', true], ['idk', true], ['No idea', true], ['?', true], ['not sure', true],
    ['I think P is false', false], ["I don't know whether P is in X, but most of X must be false", false],
]);

test('the chat shows which model Ibid runs on', function () {
    config(['bas.anthropic.model' => 'claude-opus-5-5']);
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start();

    $this->get(route('discussions.show', Discussion::sole()))->assertSee('Claude Opus 5.5');
});

test('what the reader types is saved on the server, shown again on reload, and cleared when sent', function () {
    $this->tutor->replies = [FakeTutor::freeReply(question: 'Q1')];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'free']);
    $discussion = Discussion::sole();
    $this->post(route('discussions.next', $discussion));

    $this->putJson(route('discussions.draft', $discussion), ['draft' => 'A long half-written answer'])->assertOk()->assertJson(['saved' => true]);
    expect($discussion->refresh()->draft)->toBe('A long half-written answer');
    $this->get(route('discussions.show', $discussion))->assertSee('A long half-written answer');

    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'A long half-written answer, finished'])->assertOk();
    expect($discussion->refresh()->draft)->toBeNull();

    // Only the owner can save to it.
    $this->actingAs(User::factory()->create())->putJson(route('discussions.draft', $discussion), ['draft' => 'x'])->assertNotFound();
});

test('a chat can be exported as plain text, by its owner only', function () {
    $this->tutor->replies = [FakeTutor::reply(correct: 2)];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->post(route('discussions.answer', $discussion), ['choice' => 0]);

    $response = $this->get(route('discussions.export', $discussion))->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertDownload();
    expect($response->getContent())->toContain('QUESTION 1:')->toContain('YOU (not right):')->toContain('[right answer]')->not->toContain('<');
    $this->get(route('discussions.show', $discussion))->assertSee('Export as text');

    $this->actingAs(User::factory()->create())->get(route('discussions.export', $discussion))->assertNotFound();
});

test('mid-quiz, the reader can step out, ask Ibid about the text, and carry on with the same question', function () {
    $passage = [['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686']];
    $this->tutor->replies = [
        FakeTutor::reply(correct: 2),
        ['answer' => 'Every passage on the college (p. 686).', 'citations' => $passage],
        FakeTutor::reply('Q2', correct: 1),
    ];
    $this->actingAs($this->user);
    start();
    $discussion = Discussion::sole();
    $this->get(route('discussions.show', $discussion))->assertSee('Ask a question');

    $this->postJson(route('discussions.answer', $discussion), ['aside' => 1, 'answer' => 'Show me every passage about the college'])
        ->assertOk()->assertJson(['pending' => true]);
    // The open question can't be answered while Ibid is answering the aside.
    $this->postJson(route('discussions.answer', $discussion), ['choice' => 2])->assertStatus(409);

    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Every passage on the college') && str_contains($html, '<mark>page 686</mark>') && str_contains($html, 'Answer 2'));
    expect($this->tutor->requests[1]['schema'])->toBe(Tutor::answerSchema());
    expect($this->tutor->requests[1]['messages'][2]['content'])->toContain('<aside>')->toContain('come back to question 1');
    expect($discussion->refresh()->load('turns')->openQuestion()?->question)->toBe('What does Hempel mean by the explanandum?');

    // Back to the quiz: the answer goes to question 1; the aside isn't counted.
    $this->postJson(route('discussions.answer', $discussion), ['choice' => 2])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $discussion->refresh()->load('turns');
    expect($discussion->answers()->count())->toBe(1)->and($discussion->score())->toBe(1)->and($discussion->questionCount())->toBe(2);
    expect(last($this->tutor->requests)['messages'][4]['content'])->toContain('I chose C');
});

test('free answers: an aside keeps the half-written answer and the open question', function () {
    $this->tutor->replies = [
        FakeTutor::freeReply(question: 'Q1'),
        ['answer' => 'Here is what the text says (p. 686).', 'citations' => []],
        FakeTutor::freeReply('right', 'Right (p. 686).', 'Q2'),
    ];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'free']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion));
    $this->putJson(route('discussions.draft', $discussion), ['draft' => 'half an answer']);

    $this->postJson(route('discussions.answer', $discussion), ['aside' => 1, 'answer' => 'What is an explanandum?'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'Here is what the text says') && str_contains($html, 'half an answer') && str_contains($html, 'Q1'));
    // The open question comes after the aside, right above the answer box; the export follows the same order.
    $html = $this->get(route('discussions.show', $discussion))->getContent();
    expect(strpos($html, 'Here is what the text says'))->toBeLessThan(strpos($html, '>Q1<'));
    $text = $this->get(route('discussions.export', $discussion))->getContent();
    expect(strpos($text, 'YOU ASKED'))->toBeLessThan(strpos($text, 'QUESTION 1'))
        ->and(strpos($text, 'Here is what the text says'))->toBeLessThan(strpos($text, 'QUESTION 1'));

    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'My answer'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Right (686).'));
    expect($discussion->refresh()->load('turns')->answers()->sole()->verdict)->toBe('right');
});

test('a restricted course is greyed out for other readers and opens only for admins and listed readers', function () {
    app(\App\Readings\CourseAccess::class)->save([], ['hok-2' => ['invited@example.com']]);
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);

    $this->actingAs($reader)->get('/library')->assertSee('Unavailable');
    $this->get(route('courses.show', 'hok-2'))->assertOk()
        ->assertSee('Unavailable')
        ->assertDontSee(route('readings.show', 'raj-2007'));
    $this->get(route('readings.show', 'raj-2007'))->assertForbidden();
    $this->post(route('discussions.store', 'raj-2007'), ['part' => 'terms', 'level' => 'easy'])->assertForbidden();
    $this->get(route('readings.show', 'hempel-1962'))->assertOk();

    $this->actingAs($this->user)->get(route('readings.show', 'raj-2007'))->assertOk();

    $invited = User::factory()->create(['email' => 'Invited@example.com', 'approved_at' => now()]);
    $this->actingAs($invited)->get(route('courses.show', 'hok-2'))
        ->assertDontSee('Unavailable')
        ->assertSee(route('readings.show', 'raj-2007'));
    $this->get(route('readings.show', 'raj-2007'))->assertOk();
});

test('admins see recent logins on the home page; other readers do not', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);
    $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('login.verify', now()->addHour(), ['user' => $reader]));
    expect($reader->logins()->count())->toBe(1);

    $this->get('/library')->assertDontSee('Recent logins');
    $this->actingAs($this->user)->get('/library')->assertSee('Recent logins')->assertSee('reader@example.com')->assertSee('left');
});

test('admins get an email when a reader logs in, but not about their own logins', function () {
    \Illuminate\Support\Facades\Notification::fake();
    config(['bas.admin_emails' => [$this->user->email]]);
    $link = fn (User $u) => \Illuminate\Support\Facades\URL::temporarySignedRoute('login.verify', now()->addHour(), ['user' => $u]);
    $sent = fn () => \Illuminate\Support\Facades\Notification::sent(new \Illuminate\Notifications\AnonymousNotifiable, \App\Notifications\ReaderLoggedIn::class);

    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);
    $this->get($link($reader))->assertRedirect();
    auth()->logout();
    $this->get($link($reader))->assertRedirect();
    auth()->logout();
    expect($sent()->map(fn ($n) => $n->toMail(null)->subject)->all())
        ->toBe(['Ibid: reader@example.com logged in for the first time', 'Ibid: reader@example.com logged in']);

    $this->get($link($this->user))->assertRedirect();
    expect($sent())->toHaveCount(2);
});

test('the reader picks the model when starting a chat; Sonnet is the default and the chat keeps its model', function () {
    $this->actingAs($this->user)->get(route('readings.show', 'hempel-1962'))
        ->assertSee('Claude Sonnet 5.5')->assertSee('Claude Opus 5.5')->assertDontSee('per million tokens');
    $this->get(route('settings'))->assertSee('usually about €0.06 a question')->assertDontSee('per million');

    $this->tutor->replies = [FakeTutor::reply(), FakeTutor::reply()];
    start();
    expect(Discussion::latest('id')->first()->model)->toBe('claude-sonnet-5-5');
    expect($this->tutor->requests[0]['model'])->toBe('claude-sonnet-5-5');

    $this->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice', 'model' => 'claude-opus-5-5']);
    $opus = Discussion::latest('id')->first();
    $this->post(route('discussions.next', $opus));
    expect($opus->model)->toBe('claude-opus-5-5');
    expect($this->tutor->requests[1]['model'])->toBe('claude-opus-5-5');
    $this->get(route('discussions.show', $opus))->assertSee('Claude Opus 5.5');
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('value="claude-opus-5-5" selected', false);

    $this->post('/readings/hempel-1962/chats', ['part' => 'terms', 'model' => 'gpt-9'])->assertSessionHasErrors('model');
});

test('the logged-out landing page shows a home quote signed with the author\'s name', function () {
    $this->get('/login')->assertSee('Placeholder text for page 80')->assertSee('— Andrea Woody');
});

test('a course page searches the references, not the texts', function () {
    $this->actingAs($this->user);
    $this->get(route('courses.show', ['course' => 'pos-2', 'q' => 'hempel']))->assertOk()
        ->assertSee('Two Basic Types')->assertDontSee('The Pragmatics of Explanation')->assertSee('data-ref=', false);
    $this->get(route('courses.show', ['course' => 'pos-2', 'q' => '"pragmatics of explanation" 1977']))
        ->assertSee('The Pragmatics of Explanation')->assertDontSee('Two Basic Types');
    // Words from the text alone don't match.
    $this->get(route('courses.show', ['course' => 'pos-2', 'q' => 'placeholder']))->assertSee('No reference in this course matches');
    $this->get('/search')->assertRedirect('/library');
});

test('the landing page shows one of the demo conversations, picked at random', function () {
    $demos = app(\App\Readings\ReadingLibrary::class)->demos();
    expect($demos->count())->toBeGreaterThanOrEqual(1);

    $seen = collect(range(1, 30))->map(function () use ($demos) {
        $html = $this->get('/login')->assertOk()->getContent();

        return $demos->keys()->first(fn ($name) => str_contains($html, e($demos[$name]['messages'][0]['text'])));
    });
    expect($seen->filter()->count())->toBe(30)->and($seen->unique()->count() > 1)->toBe($demos->count() > 1);
});

test('free answers: a question typed into the answer box is answered as an aside, and the open question stays open', function () {
    $this->tutor->replies = [
        FakeTutor::freeReply(question: 'Q1'),
        FakeTutor::freeReply('none', 'FitzRoy commanded the survey (p. 686).', ''),
        FakeTutor::freeReply('right', 'Right (p. 686).', 'Q2'),
    ];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'free']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion));

    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'What did FitzRoy do?'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, 'FitzRoy commanded the survey') && str_contains($html, 'Your answer, in your own words'));

    $discussion->refresh();
    expect($discussion->openQuestion()?->question)->toBe('Q1')
        ->and($discussion->turns()->where('aside', true)->count())->toBe(2)
        ->and($discussion->answers()->count())->toBe(0);

    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'My answer'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($discussion->refresh()->score())->toBe(1)->and($discussion->openQuestion()?->question)->toBe('Q2');
});

test('errors ask the reader to report them', function () {
    $this->tutor->replies = [['question' => '', 'options' => []]];
    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms']);
    $this->postJson(route('discussions.next', Discussion::sole()))
        ->assertJson(fn ($json) => $json->where('error', fn ($e) => str_contains($e, config('bas.contact_email')))->etc());
});

test('Find asks a small model for the passages only, checks them, and keeps them out of the conversation', function () {
    $this->tutor->replies = [
        ['passages' => [
            ['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686'],
            ['page' => 'p. 686', 'quote' => 'Words that are nowhere in the text at all', 'highlight' => 'nowhere'],
        ]],
        ['answer' => 'It is what is explained (p. 686).', 'citations' => []],
    ];
    $this->actingAs($this->user)->get(route('readings.show', 'hempel-1962'))->assertSee("'find'", false)->assertSee('with no commentary');

    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'find', 'question' => 'explanandum'])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->part)->toBe('discussion');
    $this->postJson(route('discussions.next', $discussion))->assertOk()
        ->assertJsonPath('html', fn ($html) => str_contains($html, '1 passage · found by Claude Haiku 5.5') && str_contains($html, '<mark>page 686</mark>') && ! str_contains($html, 'nowhere in the text'));

    $find = $this->tutor->requests[0];
    expect($find['model'])->toBe('claude-haiku-5-5')
        ->and($find['messages'])->toHaveCount(1)
        ->and($find['messages'][0]['content'])->toContain('<find>')
        ->and($find['system'][0]['text'])->toContain('no commentary');

    // A question asked after it goes to the chat's own model, without the Find turns.
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'What is an explanandum?'])->assertOk();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $ask = $this->tutor->requests[1];
    expect($ask['model'])->toBe($discussion->modelId())
        ->and($ask['messages'])->toHaveCount(1)
        ->and($ask['messages'][0]['content'])->toContain('<part>discussion</part>')->toContain('What is an explanandum?');
});

test('the admin can open a reading\'s whole transcription from a chat; nobody else can', function () {
    expect($this->user->isAdmin())->toBeTrue();
    $this->tutor->replies = [['answer' => 'Here (p. 686).', 'citations' => [['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686']]]];
    $this->actingAs($this->user)->post(route('discussions.store', 'hempel-1962'), ['question' => 'Where?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion));

    $this->get(route('readings.text', 'hempel-1962'))->assertOk()
        ->assertSee('Placeholder text for page 686')->assertSee('id="p-686"', false);
    $this->get(route('discussions.show', $discussion))
        ->assertSee(route('readings.text', 'hempel-1962').'#p-686', false);

    // A reader sees neither the link in their own chat nor the page.
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now(), 'anthropic_api_key' => 'sk-ant-test-readers-key']);
    $this->actingAs($reader)->get(route('readings.text', 'hempel-1962'))->assertNotFound();
    $discussion->forceFill(['user_id' => $reader->id])->save();
    $this->get(route('discussions.show', $discussion))->assertOk()->assertSee('Here (p. 686)')
        ->assertDontSee(route('readings.text', 'hempel-1962'));
});


test('everyone can open the transcription of a public-domain work, and of no other', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now(), 'anthropic_api_key' => 'sk-ant-test']);
    $this->get(route('readings.text', 'hume-1777-enquiry'))->assertRedirect(route('login'));

    $this->actingAs($reader)->get(route('readings.show', 'hume-1777-enquiry'))->assertOk()
        ->assertSee(route('readings.text', 'hume-1777-enquiry'));
    $this->get(route('readings.text', 'hume-1777-enquiry'))->assertOk()
        ->assertSee('in the public domain')->assertDontSee('Only you can see')->assertDontSee('dev-transcriptions');

    // Copyrighted ones stay with the admin: every reading not marked is refused.
    $this->get(route('readings.show', 'hempel-1962'))->assertOk()->assertDontSee('Read the transcription');
    $open = app(\App\Readings\ReadingLibrary::class)->all()->filter(fn ($r) => $r->isAvailable() && $r->transcriptionOpenTo($reader));
    foreach (app(\App\Readings\ReadingLibrary::class)->all()->diffKeys($open) as $slug => $r) {
        $this->get(route('readings.text', $slug))->assertNotFound();
    }
    expect($open->map(fn ($r) => (int) $r->year)->max())->toBeLessThan(1900);
});

test('Ibid is told to be a partner in the reader’s own argument, and how to rewrite it', function () {
    expect(App\Bas\Tutor::instructions())
        ->toContain('whether the text supports it, not whether the text says it')
        ->toContain('give exactly that many')
        ->toContain('It stays their argument')
        ->toContain('answer only from this text, never from memory');
});

test('listed sections nest as deep as their numbers', function () {
    $listed = [['3', 'Rebutting', 'p. 1'], ['3.2', 'Confusions', 'p. 2'], ['3.2.1', 'First', 'p. 2'], ['3.2.2', 'Second', 'p. 3'], ['4', 'Conclusion', 'p. 4']];
    $sections = App\Readings\Sections::of(['p. 1' => 'a', 'p. 2' => 'b', 'p. 3' => 'c', 'p. 4' => 'd'], $listed);

    expect(array_column($sections, 'level'))->toBe([1, 2, 3, 3, 1])
        // 3.2 runs on over its own subsections, up to the conclusion.
        ->and($sections[1]['to'])->toBe(3)
        ->and($sections[2]['to'])->toBe(2);
});

test('sections are read from the headings, or listed by hand, and never guessed over a gap', function () {
    $of = fn (array $pages, array $listed = []) => array_map(fn ($s) => [$s['name'], $s['title'], $s['from'], $s['to']], \App\Readings\Sections::of($pages, $listed));

    // Paragraphs that open with their heading: exact.
    expect($of(['§ 1' => "Section I. Of Ideas\n\nPart I.\n\n1. One.", '§ 2' => "Part II.\n\n2. Two.", '§ 3' => "Section II. Of Cause\n\n3. Three."]))
        ->toBe([['Section I', 'Of Ideas', 0, 1], ['Section I, Part I', '', 0, 0], ['Section I, Part II', '', 1, 1], ['Section II', 'Of Cause', 2, 2]])
        // A section that starts mid-page shares that page with the one before.
        ->and($of(['p. 1' => "4.1 First Things\ntext", 'p. 2' => "text\n4.2 Second Things\ntext", 'p. 3' => 'text']))
        ->toBe([['4.1', 'First Things', 0, 1], ['4.2', 'Second Things', 1, 2]])
        // 4.3 was missed: no sections rather than a wrong 4.2.
        ->and($of(['p. 1' => "4.1 First Things\ntext", 'p. 2' => "4.2 Second Things\ntext", 'p. 3' => "4.4 Fourth Things\ntext"]))->toBe([])
        ->and($of(['p. 1' => "31.1\nIntroduction", 'p. 2' => 'x'], [['31.1', 'Introduction', 'p. 1'], ['31.2', 'More', 'p. 2']]))
        ->toBe([['31.1', 'Introduction', 0, 1], ['31.2', 'More', 1, 1]]);
});

test('a chat can be about part of a reading: Ibid gets only that part, and the part can change between questions', function () {
    $answer = fn (string $a) => ['answer' => $a, 'beyond' => '', 'citations' => [], 'transcription_issues' => []];
    $this->tutor->replies = [$answer('One.'), $answer('Two.'), ['passages' => []]];
    $this->actingAs($this->user);
    $reading = app(\App\Readings\ReadingLibrary::class)->find('hume-1777-enquiry');
    $pages = $reading->pages();
    [$first, $second] = array_keys($pages);
    $this->get(route('readings.show', 'hume-1777-enquiry'))->assertSee('Contents')->assertSee('Sceptical Doubts concerning')->assertSee('bas-toc-pick', false);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('Only a part…')->assertDontSee('bas-toc-pick', false);
    $this->get(route('readings.parts', 'hume-1777-enquiry'))->assertOk()->assertJsonPath('labels.0', $first);

    $this->post(route('discussions.store', 'hume-1777-enquiry'), ['question' => 'What is this about?', 'excerpt' => '1-1'])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->excerpt)->toBe([[$second, $second]]);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $system = fn (int $i) => collect($this->tutor->requests[$i]['system'])->pluck('text')->implode("\n");
    $tag = fn (string $label) => "<page label=\"{$label}\">";
    // References reach Ibid in Chicago style, as readers see them.
    expect($system(0))->toContain('<short_note>Hume, An Enquiry Concerning Human Understanding')->not->toContain('APA');
    expect($system(0))->toContain($tag($second))->not->toContain($tag($first))->toContain('part of this reading only: '.$second)
        ->and($this->tutor->requests[0]['messages'][0]['content'])->toContain("<asking_about>{$second}</asking_about>");
    $this->get(route('discussions.show', $discussion))->assertSee('about '.$second);
    $this->get(route('discussions.export', $discussion))->assertSee('(about '.$second.')', false);

    // Back to the whole text for the next question; the first keeps its label.
    $this->putJson(route('discussions.excerpt', $discussion), ['excerpt' => ''])->assertOk();
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'And overall?']);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($system(1))->toContain($tag($first))->toContain($tag($second))->not->toContain('<part_given>')
        ->and($this->tutor->requests[1]['messages'][2]['content'])->toContain('<asking_about>the whole reading</asking_about>')
        ->and($discussion->turns()->first()->excerpt)->toBe([[$second, $second]]);

    // Find looks only there too.
    $this->putJson(route('discussions.excerpt', $discussion), ['excerpt' => '0-0'])->assertOk();
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'cause', 'find' => 1]);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($system(2))->toContain($tag($first))->not->toContain($tag($second));

    foreach (['9999-9999', '1-0', 'x', '1'] as $bad) {
        $this->putJson(route('discussions.excerpt', $discussion), ['excerpt' => $bad])->assertUnprocessable();
    }
    $this->actingAs(User::factory()->create(['approved_at' => now()]))->putJson(route('discussions.excerpt', $discussion), ['excerpt' => '0-0'])->assertNotFound();
});

test('a chat can have a one-off file of instructions: Ibid follows it, but it is no source, and it goes with the chat', function () {
    $answer = fn (string $a) => ['answer' => $a, 'beyond' => '', 'citations' => [], 'transcription_issues' => []];
    $this->tutor->replies = [$answer('One.'), ['passages' => []], $answer('Two.'), $answer('Three.'), FakeTutor::reply()];
    $this->actingAs($this->user);
    $ask = function (Discussion $d, array $more = []) {
        $this->postJson(route('discussions.answer', $d), ['answer' => 'And?'] + $more)->assertOk();
        $this->postJson(route('discussions.next', $d))->assertOk();
    };
    $last = fn () => collect(end($this->tutor->requests)['system'])->pluck('text')->last();
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('Attach a reading or file')->assertSee('Instructions or context');

    $this->post(route('discussions.store', 'hempel-1962'), ['question' => 'What is an explanandum?', 'file_name' => 'essay.txt', 'file_text' => "Answer in Dutch.\r\nMy essay is on Hempel."])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->file->only('name', 'text'))->toBe(['name' => 'essay.txt', 'text' => "Answer in Dutch.\nMy essay is on Hempel."]);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($last())->toContain('<student_file>')->toContain("Answer in Dutch.\nMy essay")->toContain('It is not a reading and not evidence');
    // It comes after the reading, which stays cached when the file changes.
    expect($this->tutor->requests[0]['system'])->toHaveCount(3);
    $this->get(route('discussions.show', $discussion))->assertSee('essay.txt')->assertSee('your file · 8 words')->assertSee('Replace your file');
    $this->get(route('discussions.export', $discussion))->assertSee('With your own file: essay.txt', false);
    expect($this->get(route('account.export', 'json'))->json('chats.0.file.name'))->toBe('essay.txt');

    // Find is a plain search: it doesn't see the file.
    $ask($discussion, ['find' => 1]);
    expect($last())->not->toContain('<student_file>');

    // One file per chat: a new one replaces it, and it can be taken off.
    $this->putJson(route('discussions.file', $discussion), ['file_name' => 'b.txt', 'file_text' => 'Be brief.'])->assertOk();
    $ask($discussion);
    expect($last())->toContain('Be brief.')->not->toContain('Answer in Dutch');
    $this->deleteJson(route('discussions.file', $discussion))->assertOk();
    $ask($discussion);
    expect($last())->not->toContain('<student_file>')->and(\App\Models\ChatFile::count())->toBe(0);

    $this->putJson(route('discussions.file', $discussion), ['file_name' => 'a.txt', 'file_text' => '  '])->assertUnprocessable();
    $this->putJson(route('discussions.file', $discussion), ['file_name' => 'a.txt', 'file_text' => str_repeat('a', 50001)])->assertUnprocessable();
    $this->putJson(route('discussions.file', $discussion), ['file_name' => 'a.txt', 'file_text' => str_repeat("a\r\n", 25000)])->assertOk();
    $this->actingAs(User::factory()->create(['approved_at' => now()]))->putJson(route('discussions.file', $discussion), ['file_text' => 'x'])->assertNotFound();

    // Deleted with the chat.
    $this->actingAs($this->user)->delete(route('discussions.destroy', $discussion));
    expect(\App\Models\ChatFile::count())->toBe(0);

    // A quiz, and a chat without a reading, take one too.
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'terms', 'mode' => 'choice', 'file_name' => 'q.txt', 'file_text' => 'Focus on laws.']);
    $quiz = Discussion::sole();
    $this->postJson(route('discussions.next', $quiz))->assertOk();
    expect($last())->toContain('Focus on laws.');
    $this->get(route('discussions.show', $quiz))->assertSee('With your file q.txt');
    $this->post(route('discussions.start'), ['question' => 'Who was Hempel?', 'file_name' => 'c.txt', 'file_text' => 'Keep it short.'])->assertRedirect();
    expect(Discussion::latest('id')->first()->file->text)->toBe('Keep it short.');
});

test('a quiz on part of a reading keeps to that part', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user)->post(route('discussions.store', 'hempel-1962'), ['part' => 'arguments', 'mode' => 'choice', 'excerpt' => '1-2']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $labels = array_keys($discussion->reading()->pages());
    $system = $this->tutor->requests[0]['system'][1]['text'];
    expect($system)->toContain("<page label=\"{$labels[1]}\">")->not->toContain("<page label=\"{$labels[0]}\">");
    $this->get(route('discussions.show', $discussion))->assertSee('On '.$discussion->excerptLabel());
    $this->putJson(route('discussions.excerpt', $discussion), ['excerpt' => ''])->assertStatus(409);
});

test('a hidden collection is invisible to readers without access', function () {
    app(\App\Readings\CourseAccess::class)->save(['hok-2' => 'hidden'], ['hok-2' => ['invited@example.com']]);
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);

    $this->actingAs($reader)->get('/library')->assertOk()->assertDontSee('HOK II')->assertSee('POS II');
    $this->get(route('courses.show', 'hok-2'))->assertNotFound();
    $this->get(route('readings.show', 'raj-2007'))->assertNotFound();
    $this->post(route('discussions.store', 'raj-2007'), ['part' => 'terms'])->assertNotFound();

    $invited = User::factory()->create(['email' => 'invited@example.com', 'approved_at' => now()]);
    $this->actingAs($invited)->get('/library')->assertSee('HOK II');
    $this->get(route('readings.show', 'raj-2007'))->assertOk();
    $this->actingAs($this->user)->get('/library')->assertSee('HOK II');
});

test('the admin sets who can use each collection on the access page', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);
    $this->actingAs($reader)->get(route('access.edit'))->assertNotFound();
    $this->put(route('access.update'), ['modes' => ['pos-2' => 'hidden']])->assertNotFound();

    $this->actingAs($this->user)->get(route('access.edit'))->assertOk()
        ->assertSee('reader@example.com')->assertSee('POS II')->assertSee('HOK II');

    $this->put(route('access.update'), [
        'modes' => ['pos-2' => 'listed', 'hok-2' => 'hidden'],
        'readers' => ['pos-2' => ['reader@example.com']],
        'new_email' => 'Later@Example.com',
        'new_courses' => ['hok-2', 'pos-2'],
    ])->assertRedirect(route('access.edit'));

    $access = app(\App\Readings\CourseAccess::class);
    expect($access->readers())->toEqualCanonicalizing(['hok-2' => ['later@example.com'], 'pos-2' => ['later@example.com', 'reader@example.com']]);
    $this->get(route('access.edit'))->assertSee('later@example.com')->assertSee('not signed up yet')
        ->assertSee('value="hidden" selected', false);

    $this->actingAs($reader)->get('/library')->assertSee('POS II')->assertDontSee('HOK II');
    $this->get(route('readings.show', 'hempel-1962'))->assertOk();

    // Unticking removes access.
    $this->actingAs($this->user)->put(route('access.update'), ['modes' => ['pos-2' => 'listed', 'hok-2' => 'hidden'], 'readers' => []]);
    $this->actingAs($reader)->get(route('readings.show', 'hempel-1962'))->assertForbidden();
});

test('every send shows how many words it reads and what it costs, with all its context', function () {
    $this->actingAs($this->user);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('hempel-1962\\/cost', false);

    $counts = $this->getJson(route('readings.cost', ['slug' => 'hempel-1962', 'model' => 'claude-opus-5-5']))->assertOk()->json();
    expect(array_keys($counts))->toBe(['ask', 'find', 'terms', 'arguments']);
    // The whole reading is in every count.
    $tokens = intdiv(strlen(app(\App\Readings\ReadingLibrary::class)->find('hempel-1962')->forPrompt()), 4);
    expect($counts['ask']['eur'])->toBeGreaterThan(\App\Bas\Amount::inEuros(\App\Bas\Pricing::cost(['cache_creation_input_tokens' => $tokens], 'claude-opus-5-5')))
        ->and($counts['ask']['words'])->toMatch('/^[\d,]+ words$/')
        ->and($counts['find']['eur'])->toBeLessThan($counts['ask']['eur']);
    expect($this->tutor->counted[0]['model'])->toBe('claude-opus-5-5')
        ->and($this->tutor->counted[1]['model'])->toBe(config('bas.anthropic.find_model'));
    $this->getJson(route('readings.cost', ['slug' => 'hempel-1962', 'model' => 'gpt-9']))->assertUnprocessable();

    // In a chat, the count grows with the history.
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'citations' => []]];
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What is an explanandum?']);
    $discussion = Discussion::sole();
    $this->post(route('discussions.next', $discussion));
    $chat = $this->getJson(route('discussions.cost', $discussion))->assertOk()->json();
    expect(array_keys($chat))->toBe(['ask', 'find']);
    // What Anthropic still has in its cache costs less; after an hour, or on another part, it is read afresh.
    $turn = $discussion->turns()->where('role', Turn::BAS)->sole();
    $turn->update(['usage' => ['cache_creation_input_tokens' => 1_000_000] + $turn->usage]);
    $warm = $this->getJson(route('discussions.cost', $discussion))->json('ask.eur');
    expect($warm)->toBeLessThan($chat['ask']['eur']);
    $this->travel(61)->minutes();
    expect($this->getJson(route('discussions.cost', $discussion))->json('ask.eur'))->toBe($chat['ask']['eur']);
    $this->travelBack();
    $this->get(route('discussions.show', $discussion))->assertSee('chats\\/'.$discussion->id.'\\/cost', false);

    $other = User::factory()->create(['approved_at' => now()]);
    $this->actingAs($other)->getJson(route('discussions.cost', $discussion))->assertNotFound();
});

test('a second reading can be attached to a free discussion, once, and is read and cited alongside', function () {
    $this->actingAs($this->user);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('Attach a reading')->assertSee('woody-2015');

    $this->tutor->replies = [['answer' => 'Both discuss explanation (Woody, p. 80).', 'citations' => [
        ['page' => 'p. 685', 'quote' => 'This placeholder page stands in for the real transcription', 'highlight' => 'stands in for', 'reading' => 'hempel-1962'],
        ['page' => 'p. 79', 'quote' => 'Placeholder text for page 79', 'highlight' => 'page 79', 'reading' => 'woody-2015'],
    ]]];
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'Compare them.', 'attach' => ['woody-2015']])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->attached_slugs)->toBe(['woody-2015']);
    $this->postJson(route('discussions.next', $discussion))->assertOk();

    $request = $this->tutor->requests[0];
    expect($request['system'])->toHaveCount(3)
        ->and($request['system'][2]['text'])->toContain('<attached_reading>')->toContain('Placeholder text for page 79')
        ->and($request['schema']['properties']['citations']['items']['properties']['reading']['enum'])->toBe(['hempel-1962', 'woody-2015']);
    $citations = $discussion->turns()->where('role', Turn::BAS)->sole()->citations;
    expect($citations[0])->toMatchArray(['verified' => true, 'reading' => 'hempel-1962'])
        ->and($citations[1])->toMatchArray(['verified' => true, 'reading' => 'woody-2015', 'author' => 'Woody']);
    $this->get(route('discussions.show', $discussion))->assertSee('bas-chip-inline', false)->assertSee('Re-orienting')->assertSee('Woody, <a', false)->assertSee('woody-2015/text#p-79', false);
    $this->get(route('readings.show', 'woody-2015'))->assertSee('Mentioned in')->assertSee('Compare them.');

    // More can be added (not the same one twice), up to five; none is swapped or removed.
    $this->postJson(route('discussions.attach', $discussion), ['attach' => 'woody-2015'])->assertStatus(422);
    $others = collect(app(\App\Readings\ReadingLibrary::class)->attachable($this->user, ['hempel-1962', 'woody-2015']))->pluck('slug');
    foreach ($others->take(4) as $slug) {
        $this->postJson(route('discussions.attach', $discussion), ['attach' => $slug])->assertOk();
    }
    expect($discussion->fresh()->attached_slugs)->toBe(['woody-2015', ...$others->take(4)->all()]);
    $this->postJson(route('discussions.attach', $discussion), ['attach' => $others[4]])->assertStatus(422);
    $this->getJson(route('discussions.cost', $discussion))->assertOk();
    $system = $this->tutor->counted[array_key_last($this->tutor->counted)]['system'];
    // Instructions, the main reading, five attached; a cache breakpoint on the main reading and the last attached only.
    expect($system)->toHaveCount(7)
        ->and(array_keys(array_filter(array_map(fn ($b) => isset($b['cacheControl']), $system))))->toBe([1, 6]);

    // Quizzes don't take other readings; one that isn't accessible is refused, as are more than five.
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'terms', 'attach' => ['woody-2015']]);
    expect(Discussion::latest('id')->first()->attached_slugs)->toBeNull();
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'attach' => ['no-such-reading']])->assertSessionHasErrors('attach.0');
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'attach' => ['woody-2015', ...$others->take(5)->all()]])->assertSessionHasErrors('attach');
    $this->getJson(route('readings.cost', 'hempel-1962').'?attach='.$others->take(2)->implode(','))->assertOk();
    // Ask counts the main reading and both attached; the quizzes don't take them.
    expect(collect($this->tutor->counted)->slice(-4)->map(fn ($r) => count($r['system']))->values()->all())->toBe([4, 4, 2, 2]);

    // Attaching partway through a chat.
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'citations' => []]];
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What is an explanandum?']);
    $later = Discussion::latest('id')->first();
    $this->post(route('discussions.next', $later));
    $this->get(route('discussions.show', $later))->assertSee('Attach a reading');
    $this->postJson(route('discussions.attach', $later), ['attach' => 'woody-2015'])->assertOk();
    expect($later->fresh()->attached_slugs)->toBe(['woody-2015']);
    $counts = $this->getJson(route('discussions.cost', $later))->json();
    expect($this->tutor->counted[array_key_last($this->tutor->counted)]['system'])->toHaveCount(3);
});

test('each reply shows its cost, what was read and a rough energy estimate; tokens are for the admin only', function () {
    $this->tutor->usage = ['input_tokens' => 100, 'output_tokens' => 2000, 'output_tokens_details' => ['thinking_tokens' => 1500],
        'cache_read_input_tokens' => 40000, 'cache_creation_input_tokens' => 0,
        'ibid' => ['model' => 'claude-sonnet-5-5', 'effort' => 'high', 'max_tokens' => 16000, 'stop_reason' => 'end_turn', 'ms' => 12300, 'text_chars' => 1000, 'visible_chars' => 800]];
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'citations' => []]];
    $this->actingAs($this->user);
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What is an explanandum?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();

    // 2,000 out + (100 × 2 + 40,000 × 0.10) / 10 = 2,420 output-token equivalents × 0.0005 Wh.
    expect(App\Bas\Footprint::of($this->tutor->usage, 'claude-sonnet-5-5')['wh'])->toEqualWithDelta(1.21, 0.001);
    $this->get(route('discussions.show', $discussion))
        ->assertSee('about €0.02 · ≈ 1.2 Wh')->assertSee('75% of what Ibid wrote was thinking')
        ->assertSee('on your API key')->assertSee('effort high, 12.3 s')->assertDontSee('tokens');
    expect($discussion->turns()->where('role', Turn::BAS)->sole()->usage['ibid']['words'])->toBeGreaterThan(10);

    // The admin's page has the tokens and the prices per million; no one else can open it.
    config(['bas.admin_emails' => [$this->user->email]]);
    $this->get(route('usage'))->assertOk()->assertSee('2,000')->assertSee('40,000')->assertSee('$10.00');
    $this->actingAs(User::factory()->create(['approved_at' => now()]))->get(route('usage'))->assertNotFound();
    $this->get(route('about'))->assertSee('id="footprint"', false)->assertSee('0.7 Wh per 1,000 words')->assertDontSee('input token')->assertDontSee('output token');
});

test('a chat can be renamed by its owner, and an empty name restores the automatic one', function () {
    $this->tutor->replies = [FakeTutor::reply()];
    $this->actingAs($this->user);
    start('hempel-1962', 'arguments');
    $discussion = Discussion::sole();

    $this->patchJson(route('discussions.rename', $discussion), ['title' => '  Laws   and explanation '])->assertOk()->assertJson(['title' => 'Laws and explanation']);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('Laws and explanation');
    $this->get(route('discussions.show', $discussion))->assertSee('Laws and explanation')->assertSee('Rename this chat');
    $this->patchJson(route('discussions.rename', $discussion), ['title' => ''])->assertJson(['title' => 'Quiz (conceptual)']);

    $other = User::factory()->create();
    $this->actingAs($other)->patchJson(route('discussions.rename', $discussion), ['title' => 'Mine'])->assertNotFound();
});

test('a small model names each chat after its first answer and renames it as the chat moves on; a name the reader gives is kept', function () {
    $this->actingAs($this->user);
    $this->tutor->replies = [['answer' => 'One.', 'beyond' => '', 'citations' => [], 'transcription_issues' => []], ['answer' => 'Two.', 'beyond' => '', 'citations' => [], 'transcription_issues' => []], ['answer' => 'Three.', 'beyond' => '', 'citations' => [], 'transcription_issues' => []]];
    $this->tutor->titles = ['Deduction versus induction', 'Statistical explanation'];
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What are the two types?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($discussion->fresh()->title)->toBe('Deduction versus induction')
        ->and($this->tutor->titleRequests[0]['model'])->toBe(config('bas.anthropic.find_model'))
        ->and($this->tutor->titleRequests[0]['messages'][0]['content'])->toContain('What are the two types?');

    // The second question keeps the name; the third renames it, knowing the current one.
    foreach (['And the second?', 'What about probability?'] as $q) {
        $this->postJson(route('discussions.answer', $discussion), ['answer' => $q]);
        $this->postJson(route('discussions.next', $discussion))->assertOk();
    }
    expect($this->tutor->titleRequests)->toHaveCount(2)
        ->and($this->tutor->titleRequests[1]['messages'][0]['content'])->toContain('<current_title>Deduction versus induction</current_title>')
        ->and($discussion->fresh()->title)->toBe('Statistical explanation');

    // Once the reader names it, Ibid leaves the name alone.
    $this->patchJson(route('discussions.rename', $discussion), ['title' => 'My own name'])->assertOk();
    foreach (range(4, 6) as $i) {
        $this->tutor->replies[] = ['answer' => "Reply {$i}.", 'beyond' => '', 'citations' => [], 'transcription_issues' => []];
        $this->postJson(route('discussions.answer', $discussion), ['answer' => "Question {$i}?"]);
        $this->postJson(route('discussions.next', $discussion))->assertOk();
    }
    expect($this->tutor->titleRequests)->toHaveCount(2)->and($discussion->fresh()->title)->toBe('My own name');
});

test('a reading can be listed in several collections, keeping one set of chats, and any of them grants access', function () {
    $library = app(\App\Readings\ReadingLibrary::class);
    $woody = $library->find('woody-2015');
    expect($woody->courses())->toBe(['pos-2', 'pos-2-essay'])
        ->and($library->byWeek('pos-2-essay')->keys()->all())->toBe([1])
        ->and($library->byWeek('pos-2-essay')[1]->keys()->first())->toBe('hume-1748');

    // The admin sees it in both.
    $this->actingAs($this->user)->get(route('courses.show', 'pos-2-essay'))->assertRedirect(route('texts.index'));
    $this->get(route('texts.index'))->assertOk()->assertSee('Private')->assertSee('Woody');

    // A reader of POS II reads it as before; the hidden essay collection stays out of sight.
    $reader = User::factory()->create(['email' => 'reader@example.com', 'anthropic_api_key' => 'sk-ant-test-key']);
    $this->actingAs($reader)->get(route('readings.show', 'woody-2015'))->assertOk()->assertSee('POS II')->assertDontSee('POSII essay');
    $this->get(route('courses.show', 'pos-2-essay'))->assertNotFound();
    expect($library->courseFor($reader, $woody))->toBe('pos-2');

    // Once POS II is closed to them, being listed in a hidden collection gives them nothing.
    app(\App\Readings\CourseAccess::class)->save(['pos-2' => 'hidden'], []);
    $this->get(route('readings.show', 'woody-2015'))->assertNotFound();
});

test('references are Chicago 17 (notes and bibliography), with a short note; inline cites drop the p.', function () {
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686), as against the explanans (Hempel, pp. 686–687).', 'citations' => [
        ['page' => 'p. 686', 'quote' => 'Placeholder text for page 686', 'highlight' => 'page 686'],
    ]]];
    $this->actingAs($this->user);
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('Hempel, Carl G. “Two Basic Types', false)->assertDontSee('APA 7')
        ->assertSee('Short note: Hempel, “Two Basic Types.”', false);
    $this->get(route('courses.show', 'pos-2'))->assertSee('“The Pragmatics of Explanation.”', false);

    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What is an explanandum?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $this->get(route('discussions.show', $discussion))
        ->assertSee('(686), as against the explanans (Hempel, 686–687)', false)
        ->assertDontSee('Hempel, p. 686', false);
    expect(\Illuminate\Support\Facades\Route::has('settings.citation-style'))->toBeFalse();
});

test('the short note: surnames, the main title cut to four words, the page', function () {
    $ref = fn (array $authors, string $type, string $title) => new \App\Readings\Reference(['authors' => array_map(fn ($f) => ['family' => $f, 'given' => 'A.'], $authors), 'type' => $type, 'title' => $title, 'year' => '2000', 'container' => 'X', 'volume' => '1', 'pages' => '1–2']);
    expect($ref(['Taschetto'], 'article', 'Rewriting the quantum "revolution"')->short('p. 75'))->toBe('Taschetto, “Rewriting the Quantum ‘Revolution,’” 75.')
        ->and($ref(['Hume'], 'book', 'An enquiry concerning human understanding')->short())->toBe('Hume, *An Enquiry concerning Human Understanding*.')
        ->and($ref(['Castellani', 'Gerrits'], 'book', 'Making sense of complexity: a primer')->short())->toBe('Castellani and Gerrits, *Making Sense of Complexity*.')
        ->and($ref(['A', 'B', 'C', 'D'], 'chapter', 'Two basic types of scientific explanation')->short('p. 9'))->toBe('A et al., “Two Basic Types,” 9.');
});

test('when the text does not settle a question, Ibid adds what Wikipedia says, set apart from the text, and nothing from memory', function () {
    $this->tutor->replies = [['answer' => 'Hempel does not say (p. 686).', 'beyond' => 'Generally, the covering-law model is credited to Hempel and Oppenheim (1948).', 'citations' => []]];
    $this->tutor->sources = [[['title' => 'Deductive-nomological model', 'url' => 'https://en.wikipedia.org/wiki/Deductive-nomological_model']]];
    $this->actingAs($this->user);
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'Who else held this view?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();

    expect($discussion->turns()->where('role', Turn::BAS)->sole()->beyond)->toContain('Oppenheim')
        ->and($this->tutor->requests[0]['schema']['required'])->toContain('beyond')
        ->and($this->tutor->requests[0]['system'][0]['text'])->toContain('Nothing from memory goes in `beyond`');
    $this->get(route('discussions.show', $discussion))->assertSee('Beyond the text')->assertSee('Oppenheim (1948)', false);
    $this->get(route('discussions.export', $discussion))->assertSee('BEYOND THE TEXT', false);

    // A box with no article behind it is dropped: Ibid doesn't answer from memory.
    $this->tutor->replies = [['answer' => 'Hempel does not say (p. 686).', 'beyond' => 'From memory, Popper held it too.', 'citations' => []]];
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'Did Popper agree?']);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($discussion->turns()->get()->last()->beyond)->toBeNull();

    // Nothing beyond the text: nothing shown.
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'beyond' => '  ', 'citations' => []]];
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'What is an explanandum?']);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($discussion->turns()->where('role', Turn::BAS)->get()->last()->beyond)->toBeNull();
});

test('chat first: a chat can start with no reading, then take one, and the home page offers both ways in', function () {
    $this->actingAs($this->user);
    $this->get('/')->assertOk()->assertSee('Start a chat')->assertSee('Browse literature')->assertSee('Attach a reading');

    // No reading: general knowledge, labelled as such; no Find, no quiz.
    $this->tutor->replies = [['answer' => 'Source criticism weighs the reliability of sources.']];
    $this->post(route('discussions.start'), ['question' => 'What is source criticism?'])->assertRedirect();
    $discussion = Discussion::sole();
    expect($discussion->reading_slug)->toBeNull();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $request = $this->tutor->requests[0];
    expect($request['system'])->toHaveCount(1)->and($request['schema']['required'])->toBe(['answer']);
    $this->get(route('discussions.show', $discussion))->assertOk()
        ->assertSee('No reading attached')->assertSee('General knowledge · no reading attached, unchecked')->assertSee('reliability of sources')
        ->assertDontSee('name="find"', false)->assertDontSee('Quiz yourself on');
    $this->getJson(route('discussions.cost', $discussion))->assertOk();
    $this->getJson(route('discussions.start-cost'))->assertOk();
    // The export keeps a reply that is all general knowledge.
    $this->get(route('discussions.export', $discussion))->assertSee('IBID:')->assertSee('reliability of sources');

    // The first reading attached becomes the chat's reading; then quizzes and Find appear.
    $this->postJson(route('discussions.attach', $discussion), ['attach' => 'hempel-1962'])->assertOk();
    expect($discussion->fresh()->reading_slug)->toBe('hempel-1962')->and($discussion->fresh()->attached_slugs)->toBeNull();
    $this->get(route('discussions.show', $discussion))->assertSee('Quiz yourself on Hempel')->assertSee('name="find"', false);
    $this->tutor->replies = [['answer' => 'It is what is explained (p. 686).', 'beyond' => '', 'citations' => []]];
    $this->postJson(route('discussions.answer', $discussion), ['answer' => 'What is an explanandum?']);
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($this->tutor->requests[1]['system'])->toHaveCount(2);

    // Starting with readings picked: the first is the chat's reading, the rest are attached.
    $this->post(route('discussions.start'), ['question' => 'Compare them.', 'attach' => ['woody-2015', 'hempel-1962']]);
    $both = Discussion::latest('id')->first();
    expect($both->reading_slug)->toBe('woody-2015')->and($both->attached_slugs)->toBe(['hempel-1962']);
    $this->post(route('discussions.start'), ['part' => 'terms', 'attach' => ['woody-2015']]);
    expect(Discussion::latest('id')->first())->part->toBe('terms')->reading_slug->toBe('woody-2015');
    // A quiz needs a reading.
    $this->post(route('discussions.start'), ['part' => 'terms'])->assertSessionHasErrors('attach');
});

test('public-domain texts come from Plain Old Text, one reading per work, open to everyone signed in, cited by paragraph', function () {
    $reader = User::factory()->create(['approved_at' => now(), 'anthropic_api_key' => 'sk-ant-test']);
    $this->actingAs($reader)->get('/library')->assertSee('Public domain')->assertSee('3 readings');
    $this->get(route('courses.show', 'public-domain'))->assertOk()->assertSee('An Enquiry Concerning Human Understanding')
        ->assertSee('Dialogues Concerning Natural Religion')->assertDontSee('Week 1');

    $reading = app(\App\Readings\ReadingLibrary::class)->find('hume-1777-enquiry');
    expect(array_keys($reading->pages()))->toBe(['§ 20', '§ 21'])
        ->and($reading->pages()['§ 20'])->toStartWith("Section IV. Sceptical Doubts concerning the Operations of the Understanding\n\nPart I.\n\n20. All the objects")
        ->and($reading->pages()['§ 21'])->toContain('truth[1]')->toContain('[1] A note on truth.')->toContain('A second paragraph')
        ->and($reading->note)->toContain('Selby-Bigge')->toContain('sources.vjbe.net/stable/cn2ry')
        ->and($reading->apa)->toBe('Hume, D. (1777). *An Enquiry Concerning Human Understanding*. https://sources.vjbe.net/stable/cn2ry')
        ->and($reading->reference->chicago())->toStartWith('Hume, David. *An Enquiry Concerning Human Understanding*.');
    // Parts that number their paragraphs afresh carry the part in the label.
    expect(array_keys(app(\App\Readings\ReadingLibrary::class)->find('hume-1779-dialogues')->pages()))
        ->toBe(['Part I, § 1', 'Part I, § 2', 'Part II, § 1', 'Part II, § 2']);
    $this->get(route('readings.show', 'hume-1777-enquiry'))->assertOk()->assertSee('§ 20–21');
    expect(collect(app(\App\Readings\ReadingLibrary::class)->attachable($reader))->pluck('slug'))->toContain('hume-1777-enquiry');
});

test('on the access page everyone is ticked for a collection open to everyone, such as Public domain', function () {
    User::factory()->create(['email' => 'later@example.com', 'approved_at' => now()]);
    $this->actingAs($this->user)->get(route('access.edit'))->assertOk()
        ->assertSee('aria-label="later@example.com: Public domain" title="Open to everyone"', false);
    $reader = User::factory()->create(['approved_at' => now()]);
    expect($reader->canReadCourse(app(\App\Readings\ReadingLibrary::class)->courses()->get('public-domain'), 'public-domain'))->toBeTrue();
});

test('general knowledge is checked against Wikipedia: the tool is offered only where Ibid may add some, and the articles are linked', function () {
    $this->actingAs($this->user);

    // A chat with no reading: the tool is offered; the article read is linked under the answer and in the export.
    $this->tutor->replies = [['answer' => 'The Warburg Institute is a research institute in London.']];
    $this->tutor->sources = [[['title' => 'Warburg Institute', 'url' => 'https://en.wikipedia.org/wiki/Warburg_Institute']]];
    $this->post(route('discussions.start'), ['question' => 'What was the Warburg Institute?']);
    $discussion = Discussion::sole();
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    expect($this->tutor->requests[0]['tools'][0]['name'])->toBe('wikipedia');
    $this->get(route('discussions.show', $discussion))
        ->assertSee('Checked against Wikipedia')->assertSee('https://en.wikipedia.org/wiki/Warburg_Institute', false)
        ->assertDontSee('attached, unchecked');
    $this->get(route('discussions.export', $discussion))->assertSee('Wikipedia: Warburg Institute, https://en.wikipedia.org/wiki/Warburg_Institute');

    // A quiz question never gets the tool.
    $quiz = $this->user->discussions()->create(['reading_slug' => 'hempel-1962', 'part' => 'terms', 'level' => 'medium', 'mode' => 'choice']);
    $this->tutor->replies = [FakeTutor::reply()];
    $this->postJson(route('discussions.next', $quiz))->assertOk();
    expect($this->tutor->requests[1]['tools'])->toBeNull();
});

test('a Wikipedia lookup reads the best-matching article, identifies itself, and is cached', function () {
    Http::fake(['en.wikipedia.org/*' => Http::sequence()->push(['query' => ['pages' => [[
        'title' => 'Warburg Institute', 'fullurl' => 'https://en.wikipedia.org/wiki/Warburg_Institute', 'extract' => str_repeat('The Warburg Institute is in London. ', 1000),
    ]]]])->push(['batchcomplete' => true])]);
    $found = app(\App\Bas\Wikipedia::class)->lookup('warburg institute');
    expect($found['title'])->toBe('Warburg Institute')->and(mb_strlen($found['text']))->toBe(\App\Bas\Wikipedia::MAX_CHARS);
    app(\App\Bas\Wikipedia::class)->lookup('Warburg Institute');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->header('User-Agent')[0], 'ibid.vjbe.net') && $r['gsrsearch'] === 'warburg institute');

    expect(app(\App\Bas\Wikipedia::class)->lookup('no such thing at all'))->toBeNull();
});

test('a reply that took several calls is priced call by call', function () {
    $call = ['input_tokens' => 0, 'output_tokens' => 1_000_000, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0];
    $one = \App\Bas\Pricing::cost($call, 'claude-sonnet-5-5');
    $sum = Tutor::addUsage(Tutor::addUsage([], $call), $call);
    expect(\App\Bas\Pricing::cost($sum + ['ibid' => ['calls' => [$call, $call]]], 'claude-sonnet-5-5'))->toBe(2 * $one)
        ->and($sum['output_tokens'])->toBe(2_000_000);
});

test('quotations sit right after the paragraph that marks them; unmarked ones follow, and old answers look as before', function () {
    $this->actingAs($this->user);
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What are the parts?']);
    $discussion = Discussion::sole();
    $quote = ['page' => 'p. 685', 'quote' => 'This placeholder page stands in for the real transcription', 'highlight' => 'stands in for'];
    $this->tutor->replies = [['answer' => "First point (p. 685). [Q2]\n\nSecond point. [Q1]", 'beyond' => '', 'citations' => [['highlight' => 'placeholder page'] + $quote, $quote], 'transcription_issues' => []]];
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $turn = $discussion->turns()->get()->last();

    [$parts, $rest] = $turn->inlineQuotes();
    expect($parts[0][0])->toBe('First point (p. 685).')->and($parts[0][1][0]['highlight'])->toBe('stands in for')
        ->and($parts[1][0])->toBe('Second point.')->and($parts[1][1][0]['highlight'])->toBe('placeholder page')
        ->and($rest)->toBe([]);
    $this->get(route('discussions.show', $discussion))->assertOk()->assertDontSee('[Q1]')
        ->assertSeeInOrder(['First point', '<mark>stands in for</mark>', 'Second point', '<mark>placeholder page</mark>'], false);
    $this->get(route('discussions.export', $discussion))->assertDontSee('[Q2]')->assertSeeInOrder(['First point', 'placeholder page stands', 'Second point']);

    // No marks: the answer, then all its quotations.
    $turn->update(['body' => 'Just prose.']);
    expect($turn->fresh()->inlineQuotes())->toBe([[['Just prose.', []]], $turn->citations]);
});

test('readers keep their own reading lists from readings they can use; nothing about lists shows on readings', function () {
    $this->actingAs($this->user);
    $this->post(route('lists.store'), ['name' => 'Zebra essay'])->assertRedirect();
    $list = $this->user->readingLists()->sole();
    $this->post(route('lists.add', $list), ['reading' => 'hempel-1962'])->assertRedirect();
    $this->post(route('lists.add', $list), ['reading' => 'woody-2015']);
    $this->post(route('lists.add', $list), ['reading' => 'hempel-1962']);
    expect($list->fresh()->slugs())->toBe(['hempel-1962', 'woody-2015']);
    $this->post(route('lists.add', $list), ['reading' => 'no-such-reading'])->assertSessionHasErrors('reading');

    $this->get(route('lists.show', $list))->assertOk()->assertSeeInOrder(['Hempel', 'Woody']);
    $this->get(route('lists.index'))->assertSee('Zebra essay')->assertSee('2 readings');
    $this->get(route('readings.show', 'hempel-1962'))->assertDontSee('Zebra essay')->assertSee('Transcriptions may contain errors.');
    $this->get('/library')->assertSee('Your reading lists (1)');

    $this->delete(route('lists.remove', [$list, 'hempel-1962']));
    expect($list->fresh()->slugs())->toBe(['woody-2015']);
    $this->patch(route('lists.update', $list), ['name' => 'Causation']);
    expect($list->fresh()->name)->toBe('Causation');

    // Someone else's list is theirs alone.
    $other = User::factory()->create(['approved_at' => now()]);
    $this->actingAs($other)->get(route('lists.show', $list))->assertNotFound();
    $this->post(route('lists.add', $list), ['reading' => 'hempel-1962'])->assertNotFound();

    $this->actingAs($this->user)->delete(route('lists.destroy', $list))->assertRedirect(route('lists.index'));
    expect($this->user->readingLists()->count())->toBe(0);
});

test('everyone has one Private collection: their uploads and any private readings they were given', function () {
    $this->actingAs($this->user)->get('/library')->assertSee('Private')->assertDontSee('POSII essay');
    $this->get(route('texts.index'))->assertOk()->assertSee('<h1 class="bas-h1">Private</h1>', false)->assertSee('Mach, Ernst');
    $reader = User::factory()->create(['approved_at' => now()]);
    $this->actingAs($reader)->get(route('texts.index'))->assertOk()->assertDontSee('Mach, Ernst');
});

test('a half-written question waits in the new-chat and reading boxes until it is sent', function () {
    $this->actingAs($this->user);
    $this->putJson(route('drafts.update', 'new'), ['draft' => 'Why did Hume'])->assertOk();
    $this->putJson(route('drafts.update', 'reading:hempel-1962'), ['draft' => 'What is a law?'])->assertOk();
    $this->get(route('home'))->assertSee('Why did Hume');
    $this->get(route('readings.show', 'hempel-1962'))->assertSee('What is a law?');
    expect($this->user->fresh()->draft('new'))->toBe('Why did Hume');

    // Sending it clears that box only; clearing the text clears the draft.
    $this->post(route('discussions.start'), ['question' => 'Why did Hume doubt induction?', 'part' => 'discussion']);
    expect($this->user->fresh()->draft('new'))->toBe('')->and($this->user->fresh()->draft('reading:hempel-1962'))->toBe('What is a law?');
    $this->putJson(route('drafts.update', 'reading:hempel-1962'), ['draft' => ''])->assertOk();
    expect($this->user->fresh()->drafts)->toBeNull();
});

test('each answer can be copied or downloaded on its own as .txt, .html or .pdf, quotes in place', function () {
    $this->actingAs($this->user);
    $this->post(route('discussions.store', 'hempel-1962'), ['part' => 'discussion', 'question' => 'What are the parts?']);
    $discussion = Discussion::sole();
    $quote = ['page' => 'p. 685', 'quote' => 'This placeholder page stands in for the real transcription', 'highlight' => 'stands in for'];
    $this->tutor->replies = [['answer' => "First point. [Q1]\n\nSecond point.", 'beyond' => '', 'citations' => [$quote], 'transcription_issues' => []]];
    $this->postJson(route('discussions.next', $discussion))->assertOk();
    $turn = $discussion->turns()->get()->last();

    $this->get(route('discussions.show', $discussion))->assertSee('Copy')->assertSee(route('discussions.answer-file', [$discussion, $turn, 'pdf']), false);
    $this->get(route('discussions.answer-file', [$discussion, $turn, 'txt']))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertSeeInOrder(['YOU ASKED:', 'What are the parts?', 'IBID', 'First point.', '“This placeholder page stands in for the real transcription” (p.', 'Second point.']);
    $this->get(route('discussions.show', $discussion))->assertSee('real transcription” (p. 685)', false);
    $this->get(route('discussions.answer-file', [$discussion, $turn, 'html']))->assertOk()->assertSeeInOrder(['You asked', 'First point.', '<blockquote>', 'Second point.'], false);
    $pdf = $this->get(route('discussions.answer-file', [$discussion, $turn, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($pdf->getContent(), '%PDF'))->toBeTrue();

    // Only Ibid's answers, and only in your own chats.
    $mine = $discussion->turns()->where('role', 'student')->first();
    $this->get(route('discussions.answer-file', [$discussion, $mine, 'txt']))->assertNotFound();
    $other = User::factory()->create(['approved_at' => now()]);
    $this->actingAs($other)->get(route('discussions.answer-file', [$discussion, $turn, 'txt']))->assertNotFound();
});
