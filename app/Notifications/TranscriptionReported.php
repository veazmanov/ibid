<?php

namespace App\Notifications;

use App\Models\TranscriptionReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the collection owner (the admins, for now): a reader reported a transcription error Ibid noticed. */
class TranscriptionReported extends Notification
{
    use Queueable;

    public function __construct(public readonly TranscriptionReport $report, public readonly string $reading) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $r = $this->report;

        return (new MailMessage)
            ->subject("Ibid: transcription error in {$this->reading}, {$r->page}")
            ->line("A reader reported a possible transcription error that Ibid noticed in {$r->reading_slug}.txt, at {$r->page}:")
            ->line("Text: “{$r->text}”")
            ->line('Probably: “'.($r->correction ?: '?').'”')
            ->line('Report #'.$r->id.'.');
    }
}
