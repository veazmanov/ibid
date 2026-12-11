<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a new reader whose request was approved: their first login link, valid for a few days. */
class SignupApproved extends Notification
{
    use Queueable;

    public function __construct(protected string $url) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You're in: welcome to Ibid")
            ->line('Your request to join Ibid, your scrupulous research assistant, has been approved.')
            ->line('Click below to log in. This link works for 3 days; after that, request a new one on the login page.')
            ->action('Log in to Ibid', $this->url);
    }
}
