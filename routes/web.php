<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\DiscussionController;
use App\Http\Controllers\ReadingController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\CostController;
use Illuminate\Support\Facades\Route;

Route::view('/about', 'pages.about')->name('about');
Route::view('/privacy', 'pages.privacy')->name('privacy');

// Sign-up requests: from the admins' email (signed links, no login needed).
Route::middleware('signed')->group(function () {
    Route::get('/signups/{user}', [SignupController::class, 'review'])->name('signups.review');
    Route::post('/signups/{user}/approve', [SignupController::class, 'approve'])->name('signups.approve');
    Route::post('/signups/{user}/decline', [SignupController::class, 'decline'])->name('signups.decline');
});

Route::middleware('auth')->group(function () {
    Route::get('/signups', [SignupController::class, 'index'])->name('signups.index');
    Route::post('/preapproved', [SignupController::class, 'preapprove'])->name('signups.preapprove');
    Route::delete('/preapproved/{preapproved}', [SignupController::class, 'unpreapprove'])->name('signups.unpreapprove');
    Route::get('/access', [AccessController::class, 'edit'])->name('access.edit');
    Route::put('/access', [AccessController::class, 'update'])->name('access.update');
    // Chat first: the home page is a new chat; the collections are under Browse literature.
    Route::get('/', [DiscussionController::class, 'create'])->name('home');
    Route::post('/chats/new', [DiscussionController::class, 'start'])->name('discussions.start');
    Route::get('/chats/new/cost', [CostController::class, 'start'])->name('discussions.start-cost');
    Route::get('/library', [ReadingController::class, 'index'])->name('library');

    // Readers' own transcriptions, private to them.
    Route::get('/texts', [\App\Http\Controllers\TextController::class, 'index'])->name('texts.index');
    Route::post('/texts', [\App\Http\Controllers\TextController::class, 'store'])->name('texts.store');
    Route::get('/texts/{text}', [\App\Http\Controllers\TextController::class, 'show'])->name('texts.show');
    Route::get('/texts/{text}/edit', [\App\Http\Controllers\TextController::class, 'edit'])->name('texts.edit');
    Route::put('/texts/{text}', [\App\Http\Controllers\TextController::class, 'update'])->name('texts.update');
    Route::delete('/texts/{text}', [\App\Http\Controllers\TextController::class, 'destroy'])->name('texts.destroy');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('/settings/api-key', [SettingsController::class, 'update'])->name('settings.api-key.update');
    Route::delete('/settings/api-key', [SettingsController::class, 'destroy'])->name('settings.api-key.destroy');
    Route::get('/settings/export.{format}', [AccountController::class, 'export'])->whereIn('format', ['json', 'md'])->name('account.export');
    Route::delete('/settings/account', [AccountController::class, 'destroy'])->name('account.destroy');

    Route::redirect('/search', '/library');

    Route::redirect('/courses', '/library');
    Route::get('/courses/{course}', [ReadingController::class, 'course'])->name('courses.show');
    Route::get('/readings/{slug}', [ReadingController::class, 'show'])->name('readings.show');
    Route::put('/drafts/{key}', [\App\Http\Controllers\DraftController::class, 'update'])->where('key', '[A-Za-z0-9:_.-]{1,200}')->name('drafts.update');
    Route::get('/lists', [\App\Http\Controllers\ReadingListController::class, 'index'])->name('lists.index');
    Route::post('/lists', [\App\Http\Controllers\ReadingListController::class, 'store'])->name('lists.store');
    Route::get('/lists/{list}', [\App\Http\Controllers\ReadingListController::class, 'show'])->name('lists.show');
    Route::patch('/lists/{list}', [\App\Http\Controllers\ReadingListController::class, 'update'])->name('lists.update');
    Route::delete('/lists/{list}', [\App\Http\Controllers\ReadingListController::class, 'destroy'])->name('lists.destroy');
    Route::post('/lists/{list}/readings', [\App\Http\Controllers\ReadingListController::class, 'add'])->name('lists.add');
    Route::delete('/lists/{list}/readings/{slug}', [\App\Http\Controllers\ReadingListController::class, 'remove'])->name('lists.remove');
    // The whole transcription: admin only (the texts are copyrighted).
    Route::get('/readings/{slug}/text', [ReadingController::class, 'text'])->name('readings.text');
    Route::post('/readings/{slug}/chats', [DiscussionController::class, 'store'])
        ->name('discussions.store');

    // Chats live on their reading's page now; the old list redirects home.
    Route::redirect('/chats', '/')->name('discussions.index');
    Route::get('/chats/{discussion}', [DiscussionController::class, 'show'])->name('discussions.show');
    Route::get('/readings/{slug}/parts', [ReadingController::class, 'parts'])->name('readings.parts');
    // The admin's view of tokens and prices.
    Route::get('/usage', [\App\Http\Controllers\UsageController::class, 'index'])->name('usage');
    Route::get('/readings/{slug}/cost', [CostController::class, 'reading'])->name('readings.cost');
    Route::get('/chats/{discussion}/cost', [CostController::class, 'chat'])->name('discussions.cost');
    Route::patch('/chats/{discussion}/title', [DiscussionController::class, 'rename'])->name('discussions.rename');
    Route::post('/chats/{discussion}/turns/{turn}/issues/{issue}/report', [DiscussionController::class, 'report'])->whereNumber('issue')->name('discussions.report');
    Route::put('/chats/{discussion}/excerpt', [DiscussionController::class, 'pickExcerpt'])->name('discussions.excerpt');
    Route::put('/chats/{discussion}/file', [DiscussionController::class, 'putFile'])->name('discussions.file');
    Route::delete('/chats/{discussion}/file', [DiscussionController::class, 'removeFile']);
    Route::post('/chats/{discussion}/attach', [DiscussionController::class, 'attach'])->name('discussions.attach');
    Route::get('/chats/{discussion}/chat', [DiscussionController::class, 'chat'])->name('discussions.chat');
    Route::get('/chats/{discussion}/export.txt', [DiscussionController::class, 'export'])->name('discussions.export');
    Route::get('/chats/{discussion}/answers/{turn}.{format}', [DiscussionController::class, 'downloadAnswer'])->whereIn('format', ['txt', 'html', 'pdf'])->name('discussions.answer-file');
    Route::put('/chats/{discussion}/draft', [DiscussionController::class, 'saveDraft'])->name('discussions.draft');
    Route::post('/chats/{discussion}/answers', [DiscussionController::class, 'answer'])
        ->name('discussions.answer');
    Route::post('/chats/{discussion}/next', [DiscussionController::class, 'next'])
        ->name('discussions.next');
    Route::post('/chats/{discussion}/finish', [DiscussionController::class, 'finish'])
        ->name('discussions.finish');
    Route::delete('/chats/{discussion}', [DiscussionController::class, 'destroy'])
        ->name('discussions.destroy');

    // Old links from before discussions were called chats.
    Route::redirect('/discussions', '/chats', 301);
    Route::permanentRedirect('/discussions/{id}', '/chats/{id}');
});

require __DIR__.'/auth.php';

// Stacks' "Send to Ibid" button (bearer token, no session).
Route::post('/api/stacks/sync', [\App\Http\Controllers\StacksController::class, 'sync'])
    ->middleware('throttle:20,1')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])
    ->name('stacks.sync');
