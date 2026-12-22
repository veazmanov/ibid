<?php

use App\Bas\Tutor;
use App\Models\Discussion;
use App\Models\Turn;
use App\Models\User;
use App\Readings\CitationChecker;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeTutor;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'reader@example.com', 'anthropic_api_key' => 'sk-ant-own']);
    $this->tutor = new FakeTutor(app(CitationChecker::class));
    $this->app->instance(Tutor::class, $this->tutor);
    $this->tutor->replies = [FakeTutor::reply()];

    $this->actingAs($this->user)->post('/readings/hempel-1962/chats', ['part' => 'terms', 'mode' => 'choice']);
    $this->post(route('discussions.next', Discussion::sole()));
    $this->post(route('discussions.answer', Discussion::sole()), ['choice' => 2]);
});

test('readers can download all their chats as JSON, without the raw model output', function () {
    $response = $this->get(route('account.export', 'json'))->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="ibid-chats-'.now()->format('Y-m-d').'.json"');

    $data = $response->json();
    expect($data['account']['email'])->toBe('reader@example.com')
        ->and($data['account']['has_own_api_key'])->toBeTrue()
        ->and($data['chats'])->toHaveCount(1)
        ->and($data['chats'][0]['part'])->toBe('terms')
        ->and($data['chats'][0]['turns'][0]['question'])->toBe(FakeTutor::reply()['question'])
        ->and($data['chats'][0]['turns'][1])->toMatchArray(['from' => 'you', 'choice' => 2]);
    expect($response->getContent())->not->toContain('sk-ant-own')->not->toContain('content_blocks')->not->toContain('signature');
});

test('readers can download all their chats as Markdown', function () {
    $this->get(route('account.export', 'md'))->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
        ->assertSee('# Ibid: chats of reader@example.com', false)
        ->assertSee('**Ibid asks:** '.FakeTutor::reply()['question'], false)
        ->assertSee('**You:** Answer 2', false);
});

test('deleting an account needs the email typed, and removes the account, chats, key and sessions', function () {
    $this->user->forceFill(['server_spend_usd' => 0.4])->save();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);

    $this->from(route('settings'))->delete(route('account.destroy'), ['confirm' => 'someone@else.com'])->assertSessionHasErrors('confirm');
    expect(User::count())->toBe(1);

    $this->delete(route('account.destroy'), ['confirm' => 'Reader@Example.com'])->assertRedirect(route('login'));
    $this->assertGuest();
    expect(User::count())->toBe(0)
        ->and(Discussion::count())->toBe(0)
        ->and(Turn::count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0);

    // Only the spent credit stays, under a hash: signing up again doesn't reset it.
    $row = DB::table('spent_credits')->sole();
    expect($row->email_hash)->not->toContain('reader')->and((float) $row->server_spend_usd)->toBe(0.4);
    expect(User::create(['email' => 'reader@example.com'])->server_spend_usd)->toBe(0.4);
    expect(User::create(['email' => 'new@example.com'])->fresh()->server_spend_usd)->toEqual(0.0);
});

test('the privacy page is public and linked from every page', function () {
    auth()->logout();
    $this->get(route('privacy'))->assertOk()->assertSee('Anthropic')->assertSee('Nuremberg')->assertSee('vic@vjbe.net');
    $this->get('/login')->assertSee(route('privacy'));
});
