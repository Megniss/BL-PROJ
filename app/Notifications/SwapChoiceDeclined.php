<?php

namespace App\Notifications;

use App\Models\SwapRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

// pieprasītājs noraidīja īpašnieka izvēlēto grāmatu, īpašnieka grāmata atkal brīva
class SwapChoiceDeclined extends Notification
{
    use Queueable;

    public function __construct(public SwapRequest $swap) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $name = $this->swap->requester->name;
        return [
            'message' => "{$name} declined your choice. \"{$this->swap->wantedBook->title}\" is available again.",
            'requester_name' => $name,
            'wanted_book' => $this->swap->wantedBook->title,
            'swap_id' => $this->swap->id,
        ];
    }
}
