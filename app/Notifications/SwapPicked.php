<?php

namespace App\Notifications;

use App\Models\SwapRequest;
use App\Support\Md;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// īpašnieks izvēlējās grāmatu no pieprasītāja bibliotēkas, pieprasītājam jāapstiprina
// $insteadOf - ja tas ir pretpiedāvājums, kuru grāmatu pieprasītājs sākumā piedāvāja
class SwapPicked extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SwapRequest $swap, public ?string $insteadOf = null) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        $owner = $this->swap->owner->name;
        $message = $this->insteadOf
            ? "{$owner} asked for \"{$this->swap->offeredBook->title}\" instead of \"{$this->insteadOf}\". Confirm or decline the swap."
            : "{$owner} chose \"{$this->swap->offeredBook->title}\" in exchange for \"{$this->swap->wantedBook->title}\". Confirm or decline the swap.";
        return [
            'message' => $message,
            'owner_name' => $owner,
            'wanted_book' => $this->swap->wantedBook->title,
            'offered_book' => $this->swap->offeredBook->title,
            'instead_of' => $this->insteadOf,
            'swap_id' => $this->swap->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('BookLoop - Confirm your swap')
            ->greeting("Hi " . Md::escape($notifiable->name) . "!")
            ->line($this->insteadOf
                ? Md::escape($this->swap->owner->name) . " would like a different book instead of **" . Md::escape($this->insteadOf) . "**."
                : Md::escape($this->swap->owner->name) . " picked a book from your library.")
            ->line("You get: **" . Md::escape($this->swap->wantedBook->title) . "** by " . Md::escape($this->swap->wantedBook->author))
            ->line("You give: **" . Md::escape($this->swap->offeredBook->title) . "** by " . Md::escape($this->swap->offeredBook->author))
            ->action('Confirm or decline', url('/dashboard'))
            ->line('Thanks for using BookLoop!');
    }
}
