<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** To the admins: a reader logged in with their link. */
class ReaderLoggedIn extends Notification
{
    public function __construct(public readonly User $user, public readonly Carbon $at, public readonly bool $first) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $when = $this->at->copy()->timezone('Europe/Amsterdam')->format('l j F, H:i');

        return (new MailMessage)
            ->subject("Ibid: {$this->user->email} logged in".($this->first ? ' for the first time' : ''))
            ->line("{$this->user->email} logged in to Ibid".($this->first ? ' for the first time' : '')." on {$when} (Amsterdam time).")
            ->line('Recent logins are also listed at '.route('library').'.');
    }
}
