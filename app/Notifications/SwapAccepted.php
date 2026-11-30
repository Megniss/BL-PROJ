<?php

namespace App\Notifications;

use App\Models\SwapRequest;
use App\Support\Md;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// kad maiņas pieprasījums pieņemts
// parasti saņem pieprasītājs, bet ja īpašnieks izvēlējās grāmatu un pieprasītājs apstiprināja - saņem īpašnieks
class SwapAccepted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SwapRequest $swap) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    // ko šis cilvēks saņēma un ko atdeva
    private function books(object $notifiable): array
    {
        $isOwner = $notifiable->id === $this->swap->owner_id;
        return $isOwner
            ? [$this->swap->offeredBook, $this->swap->wantedBook]
            : [$this->swap->wantedBook, $this->swap->offeredBook];
    }

    public function toDatabase(object $notifiable): array
    {
        [$got, $gave] = $this->books($notifiable);
        return [
            'message' => "Your swap was accepted! You received \"{$got->title}\".",
            // wanted_book = ko saņem (frontend tekstam "You get {book}")
            'wanted_book' => $got->title,
            'offered_book' => $gave->title,
            'swap_id' => $this->swap->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$got, $gave] = $this->books($notifiable);
        return (new MailMessage)
            ->subject('BookLoop - Swap Accepted!')
            ->greeting("Hi " . Md::escape($notifiable->name) . "!")
            ->line("Great news - your swap was accepted.")
            ->line("You received: **" . Md::escape($got->title) . "** by " . Md::escape($got->author))
            ->line("You gave away: **" . Md::escape($gave->title) . "** by " . Md::escape($gave->author))
            ->action('Go to BookLoop', url('/dashboard'))
            ->line('Thanks for using BookLoop!');
    }
}
