<?php

use App\Http\Controllers\SignupController;
use App\Models\PreapprovedEmail;
use App\Models\User;
use App\Notifications\LoginLinkNotification;
use App\Notifications\SignupApproved;
use App\Notifications\SignupRequested;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('login screen can be rendered', function () {
    $this->get('/login')->assertStatus(200);
});

test('the tagline starts with the first role and takes turns with the others', function () {
    config(['bas.tagline_roles' => ['research assistant', 'philosophy tutor']]);

    $this->get('/login')
        ->assertSee('Your scrupulous <span class="bas-role"', false)
        ->assertSee('>research assistant</span>', false)
        ->assertSee('philosophy tutor');
});

test('the allowed address gets a login link and an account', function () {
    Notification::fake();

    $response = $this->post('/login', ['email' => 'Admin@Example.com']);

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', 'login-link-sent');

    $user = User::where('email', 'admin@example.com')->first();
    expect($user)->not->toBeNull();
    Notification::assertSentTo($user, LoginLinkNotification::class);
});

test('a new address asks to join: the admins get an email to approve it, and no login link is sent yet', function () {
    Notification::fake();

    $this->post('/login', ['email' => 'reader@example.com'])->assertSessionHas('status', 'request-pending');
    $this->get('/login')->assertSee('on the wait-list');

    $reader = User::where('email', 'reader@example.com')->sole();
    expect($reader->isPending())->toBeTrue();
    Notification::assertNothingSentTo($reader);
    Notification::assertSentOnDemand(SignupRequested::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === ['admin@example.com']
        && str_contains($n->toMail($notifiable)->actionUrl, '/signups/'.$reader->id));

    // Asking again doesn't send another email, and a pending reader can't log in.
    $this->travel(10)->minutes();
    $this->post('/login', ['email' => 'reader@example.com'])->assertSessionHas('status', 'request-pending');
    Notification::assertSentOnDemandTimes(SignupRequested::class, 1);
    $this->get(URL::temporarySignedRoute('login.verify', now()->addMinutes(15), ['user' => $reader->id]))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the emailed link approves a request in one more click, without logging in, and the reader gets a login link', function () {
    Notification::fake();
    $reader = User::factory()->pending()->create(['email' => 'reader@example.com']);

    $this->get("/signups/{$reader->id}")->assertForbidden();
    $this->get(SignupController::signed('signups.review', $reader))->assertOk()->assertSee('reader@example.com')->assertSee('Approve');

    $this->post(SignupController::signed('signups.approve', $reader))->assertRedirect();
    expect($reader->refresh()->isApproved())->toBeTrue();
    Notification::assertSentTo($reader, SignupApproved::class);

    $this->post('/login', ['email' => 'reader@example.com'])->assertSessionHas('status', 'login-link-sent');
});

test('a declined request is told so, and gets no more emails to the admins', function () {
    Notification::fake();
    $reader = User::factory()->pending()->create(['email' => 'reader@example.com']);

    $this->post(SignupController::signed('signups.decline', $reader))->assertRedirect();
    expect($reader->refresh()->declined_at)->not->toBeNull();

    $this->post('/login', ['email' => 'reader@example.com'])->assertSessionHasErrors('email');
    Notification::assertNothingSent();
});

test('admins see the pending requests and can approve them there; others cannot', function () {
    Notification::fake();
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $reader = User::factory()->pending()->create(['email' => 'reader@example.com']);

    $this->actingAs($admin)->get('/')->assertSee('Requests (1)');
    $this->get('/signups')->assertOk()->assertSee('reader@example.com');
    $this->post(SignupController::signed('signups.approve', $reader))->assertRedirect(route('signups.index'));
    $this->get('/signups')->assertSee('No requests waiting');

    $this->actingAs(User::factory()->create())->get('/signups')->assertForbidden();
});

test('approving is refused once Ibid is full', function () {
    Notification::fake();
    config(['bas.max_users' => 1]);
    User::factory()->create();
    $reader = User::factory()->pending()->create();

    $this->post(SignupController::signed('signups.approve', $reader))->assertSessionHas('error');
    expect($reader->refresh()->isApproved())->toBeFalse();
});

test('once 50 readers have confirmed, new addresses are turned away but existing readers and admins are not', function () {
    Notification::fake();
    config(['bas.max_users' => 2]);
    $existing = User::factory()->create(['email' => 'one@example.com']);
    User::factory()->create(['email' => 'two@example.com']);

    $this->post('/login', ['email' => 'three@example.com'])->assertSessionHasErrors('email');
    expect(User::where('email', 'three@example.com')->exists())->toBeFalse();

    $this->post('/login', ['email' => 'one@example.com'])->assertSessionHas('status', 'login-link-sent');
    Notification::assertSentTo($existing, LoginLinkNotification::class);

    $this->post('/login', ['email' => 'admin@example.com'])->assertSessionHas('status', 'login-link-sent');
});

test('a new address gets at most one link per five minutes', function () {
    Notification::fake();

    $reader = User::factory()->unverified()->create(['email' => 'new@example.com']);
    $this->post('/login', ['email' => 'new@example.com']);
    $this->post('/login', ['email' => 'new@example.com']);

    Notification::assertSentToTimes($reader, LoginLinkNotification::class, 1);
});

test('a valid signed login link logs the allowed user in', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $url = URL::temporarySignedRoute('login.verify', now()->addMinutes(15), ['user' => $user->id]);
    $response = $this->get($url);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('home'));
});

test('an unsigned login link is rejected', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $this->get("/login/{$user->id}")->assertForbidden();
    $this->assertGuest();
});

test('guests are sent to the login page', function () {
    $this->get('/')->assertRedirect(route('login'));
});

test('users can logout', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});

test('the login page tells new readers they join a wait-list approved by Victor Azmanov', function () {
    $this->get('/login')->assertSee('wait-list')->assertSee('Victor Azmanov');
});

test('if the welcome email fails, the reader is still approved and the admin is told, not shown an error page', function () {
    $reader = User::factory()->pending()->create(['email' => 'reader@example.com']);
    Notification::shouldReceive('send')->andThrow(new RuntimeException('551 Not authorised'));

    $this->post(SignupController::signed('signups.approve', $reader))
        ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'could not be sent'));
    expect($reader->refresh()->isApproved())->toBeTrue();
});

test('a pre-approved address gets its login link at once, with no request to the admins', function () {
    Notification::fake();
    $admin = User::factory()->create(['email' => config('bas.admin_emails')[0]]);
    $reader = User::factory()->create(['approved_at' => now()]);

    $this->actingAs($reader)->post(route('signups.preapprove'), ['email' => 'x@example.com'])->assertForbidden();
    $this->actingAs($admin)->post(route('signups.preapprove'), ['email' => 'Guest@Example.com'])->assertRedirect(route('signups.index'));
    $this->get(route('signups.index'))->assertOk()->assertSee('guest@example.com');
    Notification::assertNothingSent();
    auth()->logout();

    $this->post('/login', ['email' => 'GUEST@example.com'])->assertSessionHas('status', 'login-link-sent');
    $guest = User::where('email', 'guest@example.com')->sole();
    expect($guest->isApproved())->toBeTrue();
    Notification::assertSentTo($guest, LoginLinkNotification::class);
    Notification::assertSentTimes(SignupRequested::class, 0);

    // Someone already waiting is let in the next time they ask.
    $waiting = User::factory()->create(['email' => 'waiting@example.com', 'approved_at' => null, 'email_verified_at' => null]);
    PreapprovedEmail::create(['email' => 'waiting@example.com']);
    $this->post('/login', ['email' => 'waiting@example.com'])->assertSessionHas('status', 'login-link-sent');
    expect($waiting->fresh()->isApproved())->toBeTrue();

    $this->actingAs($admin)->delete(route('signups.unpreapprove', PreapprovedEmail::where('email', 'guest@example.com')->sole()));
    expect(PreapprovedEmail::has('guest@example.com'))->toBeFalse()->and($guest->fresh()->isApproved())->toBeTrue();
});
