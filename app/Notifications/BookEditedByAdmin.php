<?php

namespace App\Notifications;

use App\Models\Book;
use App\Support\Md;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// admins izlaboja grāmatas datus - īpašniekam jāzina, kas un kāpēc mainīts
class BookEditedByAdmin extends Notification
{
    // lauku nosaukumi e-pastam
    private const LABELS = [
        'title' => 'title',
        'author' => 'author',
        'genre' => 'genre',
        'language' => 'language',
        'condition' => 'condition',
        'description' => 'description',
        'cover' => 'cover image (removed)',
    ];

    public function __construct(public Book $book, public string $reason, public array $changes) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'message' => "An admin edited your book \"{$this->book->title}\". Reason: {$this->reason}",
            'book_id' => $this->book->id,
            'book' => $this->book->title,
            'changes' => $this->changes,
            'reason' => $this->reason,
            'type' => 'admin_action',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $fields = implode(', ', array_map(fn($c) => self::LABELS[$c] ?? $c, $this->changes));

        return (new MailMessage)
            ->subject('BookLoop - Your book was edited')
            ->greeting("Hi " . Md::escape($notifiable->name) . "!")
            ->line("An administrator edited your book **\"" . Md::escape($this->book->title) . "\"** by " . Md::escape($this->book->author) . ".")
            ->line("**Changed:** " . $fields)
            ->line("**Reason:** " . Md::escape($this->reason))
            ->action('See your library', url('/dashboard'))
            ->line('If you think this is a mistake, please contact support.');
    }
}
