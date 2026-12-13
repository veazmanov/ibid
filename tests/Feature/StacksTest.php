<?php

use App\Bas\Tutor;
use App\Models\User;
use App\Models\UserText;
use App\Readings\CitationChecker;
use App\Readings\StacksSync;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeTutor;

beforeEach(function () {
    config(['bas.stacks' => ['url' => 'https://stacks.test', 'token' => 'stacks-token', 'owner' => 'Victor@Example.com']]);
    $this->owner = User::factory()->create(['email' => 'victor@example.com', 'approved_at' => now(), 'anthropic_api_key' => 'sk-ant-test-own']);
    $this->app->instance(Tutor::class, new FakeTutor(app(CitationChecker::class)));
    $this->list = [[
        'id' => 7, 'author' => 'Kepler', 'title' => 'Nova stereometria doliorum vinariorum', 'year' => '2018',
        'reference' => 'Kepler, Johannes. *Nova stereometria*. Paris: Les Belles Lettres, 2018.',
        'updated_at' => now()->subMinute()->toIso8601String(), 'text_url' => 'https://stacks.test/items/7/transcription.txt',
    ]];
    Http::fake([
        'https://stacks.test/api/transcripts' => fn () => Http::response($this->list),
        'https://stacks.test/items/7/transcription.txt' => Http::response("=== Preface ===\nWhy barrels.\n\n=== p. 17 ===\nWine barrels in Linz.\n"),
        '*' => Http::response('nope', 404),
    ]);
});

afterEach(function () {
    UserText::all()->each->delete();
});

test('Stacks transcriptions become private texts of the owner, sent with the Stacks token', function () {
    expect(app(StacksSync::class)->sync())->toBe(['added' => 1, 'updated' => 0, 'removed' => 0]);

    $text = UserText::sole();
    expect($text->user_id)->toBe($this->owner->id)
        ->and($text->stacks_id)->toBe(7)
        ->and($text->text())->toContain('=== p. 17 ===')
        ->and($text->toReading()->pages())->not->toBeEmpty();
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer stacks-token'));

    $this->actingAs($this->owner)->get(route('texts.show', $text))->assertOk()->assertSee('From your Stacks library');

    // Unchanged in Stacks: not fetched again.
    expect(app(StacksSync::class)->sync())->toBe(['added' => 0, 'updated' => 0, 'removed' => 0]);
});

test('no other reader, not even an admin, can see, attach or chat about them', function () {
    app(StacksSync::class)->sync();
    $text = UserText::sole();
    $slug = 'own-'.$text->id;

    foreach ([
        User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]),
        User::factory()->create(['email' => 'admin@example.com', 'approved_at' => now()]), // in BAS_ADMIN_EMAILS
    ] as $other) {
        $this->actingAs($other);
        $this->get(route('texts.show', $text))->assertNotFound();
        $this->get(route('texts.index'))->assertDontSee('Nova stereometria');
        $this->get(route('home'))->assertDontSee('Nova stereometria');
        $this->get(route('home', ['attach' => $slug]))->assertDontSee('Nova stereometria');
        $this->post(route('discussions.start'), ['question' => 'Hi', 'attach' => [$slug]])->assertSessionHasErrors('attach.0');
        $this->post(route('discussions.store', $slug), ['part' => 'discussion', 'question' => 'Hi'])->assertNotFound();
        $this->get(route('readings.text', $slug))->assertNotFound();
    }
});

test('only the owner’s visits start a sync, and texts removed from Stacks go', function () {
    $reader = User::factory()->create(['email' => 'reader@example.com', 'approved_at' => now()]);
    $this->actingAs($reader)->get(route('texts.index'));
    expect(UserText::count())->toBe(0);

    $this->actingAs($this->owner)->get(route('texts.index'));
    expect(UserText::where('user_id', $this->owner->id)->count())->toBe(1);

    $this->list = [];
    expect(app(StacksSync::class)->sync()['removed'])->toBe(1)->and(UserText::count())->toBe(0);
});

test('nothing happens when the link is not set up, and the token never leaves Stacks', function () {
    config(['bas.stacks.owner' => null]);
    expect(app(StacksSync::class)->sync())->toBeNull();

    config(['bas.stacks.owner' => 'victor@example.com']);
    $this->list = [['id' => 8, 'author' => 'X', 'title' => 'Y', 'text_url' => 'https://evil.test/steal']];
    app(StacksSync::class)->sync();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.test'));
    expect(UserText::count())->toBe(0);
});

test('Stacks can ask for a sync right away, with the token only', function () {
    $this->postJson(route('stacks.sync'))->assertUnauthorized();
    $this->postJson(route('stacks.sync'), [], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    expect(UserText::count())->toBe(0);

    $this->postJson(route('stacks.sync'), [], ['Authorization' => 'Bearer stacks-token'])
        ->assertOk()->assertExactJson(['added' => 1, 'updated' => 0, 'removed' => 0]);
    expect(UserText::sole()->user_id)->toBe($this->owner->id);
});

test('Stacks chapters become the text’s sections', function () {
    $this->list[0]['chapters'] = [['1', 'Preface', 'Preface'], ['2', 'Wine barrels', 'p. 17']];
    app(StacksSync::class)->sync();

    $this->actingAs($this->owner)->get(route('texts.show', UserText::sole()))->assertSee('Chapters')->assertSee('Wine barrels');
    $sections = UserText::sole()->toReading()->sections();
    expect(array_column($sections, 'title'))->toBe(['Preface', 'Wine barrels'])
        ->and($sections[1]['from'])->toBe(1);

    // Chapters change in Stacks without the text changing: still picked up.
    $this->list[0]['chapters'] = [];
    app(StacksSync::class)->sync();
    expect(UserText::sole()->stacks_chapters)->toBeNull();
});
