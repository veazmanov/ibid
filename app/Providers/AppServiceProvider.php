<?php

namespace App\Providers;

use App\Readings\ReadingLibrary;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Readings\CourseAccess::class);
        $this->app->singleton(ReadingLibrary::class, fn () => new ReadingLibrary(config('bas.readings_path'), config('bas.texts_path')));
    }

    public function boot(): void
    {
        // Keep a line for every email handed to the mail server, so "I never
        // got it" can be told apart from "it was never sent".
        Event::listen(MessageSent::class, function (MessageSent $event) {
            Log::channel('mail')->info('Mail sent', [
                'to' => collect($event->message->getTo())->map->getAddress()->all(),
                'subject' => $event->message->getSubject(),
                'message_id' => $event->sent->getMessageId(),
            ]);
        });
    }
}
