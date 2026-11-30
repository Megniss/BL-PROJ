<?php

namespace App\Notifications;

use App\Models\SwapRequest;
use App\Support\Md;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// pieprasījums noraidīts, grāmata atkal brīva
// offeredBook var būt null, ja īpašnieks noraidīja vēl neizvēlējies grāmatu
class SwapDeclined extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SwapRequest $swap) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        $offered = $this->swap->offeredBook?->title;
        return [
            'message' => $offered
                ? "Your swap request was declined. \"{$offered}\" is available again."
                : "Your swap request for \"{$this->swap->wantedBook->title}\" was declined.",
            'wanted_book' => $this->swap->wantedBook->title,
            'offered_book' => $offered,
            'swap_id' => $this->swap->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('BookLoop - Swap Request Declined')
            ->greeting("Hi " . Md::escape($notifiable->name) . "!")
            ->line("Unfortunately your swap request was declined.")
            ->line("You wanted: **" . Md::escape($this->swap->wantedBook->title) . "** by " . Md::escape($this->swap->wantedBook->author));

        if ($this->swap->offeredBook) {
            $mail->line("Your book **" . Md::escape($this->swap->offeredBook->title) . "** is available again.");
        }

        return $mail->action('Browse Other Books', url('/browse'))
            ->line('Thanks for using BookLoop!');
    }
}
