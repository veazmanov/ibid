<?php

use App\Bas\MissingApiKey;
use App\Bas\Pricing;
use App\Bas\Tutor;
use App\Models\Discussion;
use App\Models\User;
use App\Readings\CitationChecker;
use Tests\Support\FakeTutor;

beforeEach(function () {
    $this->tutor = new FakeTutor(app(CitationChecker::class));
    $this->app->instance(Tutor::class, $this->tutor);
    $this->reader = User::factory()->create(['email' => 'reader@example.com']);
});

test('usage is priced at the chat model\'s rates, including cache writes and reads', function () {
    $usage = [
        'input_tokens' => 1_000_000,
        'output_tokens' => 1_000_000,
        'cache_read_input_tokens' => 1_000_000,
        'cache_creation_input_tokens' => 2_000_000,
        'cache_creation' => ['ephemeral_1h_input_tokens' => 1_000_000, 'ephemeral_5m_input_tokens' => 1_000_000],
    ];
    expect(Pricing::cost($usage, 'claude-sonnet-5-5'))->toEqualWithDelta(2 + 10 + 0.10 + 4 + 2.50, 0.0001);

    $cost = Pricing::cost([
        'input_tokens' => 1_000_000,
        'output_tokens' => 1_000_000,
        'cache_read_input_tokens' => 1_000_000,
        'cache_creation_input_tokens' => 2_000_000,
        'cache_creation' => ['ephemeral_1h_input_tokens' => 1_000_000, 'ephemeral_5m_input_tokens' => 1_000_000],
    ], 'claude-opus-5-5');

    expect($cost)->toEqualWithDelta(4 + 20 + 0.20 + 8 + 5, 0.0001);
});

test('a new reader runs on the server key and their spend is recorded', function () {
    $this->tutor->replies = [FakeTutor::reply(), FakeTutor::reply()];

    $this->actingAs($this->reader)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice', 'model' => 'claude-opus-5-5']);
    $this->post(route('discussions.next', Discussion::sole()));
    $this->post(route('discussions.answer', Discussion::sole()), ['choice' => 0]);
    $this->post(route('discussions.next', Discussion::sole()));

    expect($this->tutor->requests[0]['api_key'])->toBe('sk-ant-server-test-key');
    expect($this->reader->fresh()->server_spend_usd)->toEqualWithDelta(0.50, 0.0001);
    expect($this->reader->fresh()->freeCreditLeft())->toEqualWithDelta(0.50, 0.0001);
    expect(Discussion::sole()->turns()->where('role', 'bas')->pluck('key_source')->all())->toBe(['server', 'server']);

    $this->actingAs($this->reader->fresh())->get('/')->assertSee('$0.50')->assertSee('of free use left')
        // The ring in the header: half full.
        ->assertSee('bas-usage', false)->assertSee('$0.50 of $1.00 free use left')->assertSee('stroke-dasharray="21.99 43.98"', false);
});

test('when the free dollar is spent, the reader is asked for their own key', function () {
    $this->tutor->replies = array_fill(0, 5, FakeTutor::reply());

    $this->actingAs($this->reader)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice', 'model' => 'claude-opus-5-5']);
    $this->post(route('discussions.next', Discussion::sole()));
    $discussion = Discussion::sole();
    foreach (range(1, 3) as $i) {
        $this->post(route('discussions.answer', $discussion), ['choice' => 0]);
        $this->post(route('discussions.next', $discussion));
    }
    expect($this->reader->fresh()->freeCreditLeft())->toEqual(0.0);

    // Answering is free; asking the next question is not.
    $this->post(route('discussions.answer', $discussion), ['choice' => 0])->assertRedirect();
    $this->from(route('discussions.show', $discussion))
        ->post(route('discussions.next', $discussion))
        ->assertSessionHas('error', fn ($e) => str_contains($e, 'free credit is used up'));
    expect(count($this->tutor->requests))->toBe(4);

    $this->actingAs($this->reader->fresh())->post('/readings/woody-2015/chats', ['part' => 'terms', 'mode' => 'choice'])->assertRedirect(route('settings'));
    $this->actingAs($this->reader->fresh())->get('/')->assertSee('Your free use is used up')
        ->assertSee('Rather not deal with API keys?')->assertSee('mailto:victor@azmanov.net', false)
        ->assertSee('$0.00 free');
});

test('with their own key, a reader is not metered and can carry on past the free dollar', function () {
    $this->reader->forceFill(['server_spend_usd' => 5, 'anthropic_api_key' => 'sk-ant-reader-own'])->save();
    $this->tutor->replies = [FakeTutor::reply()];

    $this->actingAs($this->reader)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice'])
        ->assertRedirect(route('discussions.show', Discussion::sole()));
    $this->post(route('discussions.next', Discussion::sole()));

    expect($this->tutor->requests[0]['api_key'])->toBe('sk-ant-reader-own');
    expect($this->reader->fresh()->server_spend_usd)->toEqual(5.0);
    expect(Discussion::sole()->turns()->sole()->key_source)->toBe('user');
    $this->get('/')->assertDontSee('free use left');
});

test('admins use the server key without a limit', function () {
    $admin = User::factory()->create(['email' => 'admin@example.com', 'server_spend_usd' => 40]);
    $this->tutor->replies = [FakeTutor::reply()];

    $this->actingAs($admin)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice', 'model' => 'claude-opus-5-5']);
    $this->post(route('discussions.next', Discussion::sole()));

    expect($this->tutor->requests[0]['api_key'])->toBe('sk-ant-server-test-key');
    expect($admin->fresh()->freeCreditLeft())->toBeNull();
});

test('if the server key itself is rejected, the reader is not told to fix it', function () {
    $this->tutor->replies = [new MissingApiKey('Anthropic did not accept your API key. Check it in Settings.')];

    $this->actingAs($this->reader)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice', 'model' => 'claude-opus-5-5']);

    $this->postJson(route('discussions.next', Discussion::sole()))
        ->assertStatus(422)
        ->assertJsonPath('settings', false)
        ->assertJsonPath('error', fn ($e) => str_starts_with($e, 'Ibid could not be reached just now. Please try again later.'));
});

test('with no server key configured, every reader needs their own key', function () {
    config(['bas.anthropic.server_key' => null]);

    $this->actingAs($this->reader)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice'])->assertRedirect(route('settings'));
    expect($this->tutor->requests)->toBe([]);
});
