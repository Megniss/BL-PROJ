<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use App\Notifications\BookEditedByAdmin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// admins labo grāmatas datus, īpašnieks saņem paziņojumu
class AdminEditBookTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('auth_token');
        $token->accessToken->forceFill(['admin_until' => now()->addHour()])->save();

        return $this->withToken($token->plainTextToken);
    }

    private function book(array $attrs = []): Book
    {
        return Book::factory()->create($attrs + [
            'title' => 'HarryPoter', 'author' => 'JkRowling', 'genre' => 'Romāns',
            'language' => 'English', 'condition' => 'Good', 'description' => 'apraksts',
        ]);
    }

    private function form(Book $book, array $changes = []): array
    {
        return $changes + [
            'title' => $book->title, 'author' => $book->author, 'genre' => $book->genre,
            'language' => $book->language, 'condition' => $book->condition,
            'description' => $book->description, 'reason' => 'Drukas kļūda nosaukumā',
        ];
    }

    public function test_admin_edits_book_and_owner_is_notified(): void
    {
        Notification::fake();
        $book = $this->book();

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'harry potter', 'genre' => 'Fantāzija']))
             ->assertOk()
             ->assertJsonPath('changes', ['title', 'genre']);

        $book->refresh();
        $this->assertSame('HarryPotter', $book->title);
        $this->assertSame('Fantāzija', $book->genre);
        $this->assertSame('harrypotter|jkrowling', $book->work_key);

        Notification::assertSentTo($book->user, BookEditedByAdmin::class,
            fn($n) => $n->changes === ['title', 'genre'] && $n->reason === 'Drukas kļūda nosaukumā');
        $this->assertDatabaseHas('admin_logs', ['action' => 'edit_book', 'target_id' => $book->id, 'target_name' => 'HarryPoter → HarryPotter']);
    }

    public function test_reason_is_required(): void
    {
        $book = $this->book();

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'Cits', 'reason' => '']))
             ->assertUnprocessable()
             ->assertJsonValidationErrors('reason');
    }

    public function test_same_rules_as_for_user(): void
    {
        $book = $this->book();

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['author' => 'R2D2', 'condition' => 'Burned']))
             ->assertUnprocessable()
             ->assertJsonValidationErrors(['author', 'condition']);
    }

    public function test_nothing_changed_is_rejected(): void
    {
        $book = $this->book();

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book))->assertUnprocessable();
    }

    public function test_admin_can_remove_cover(): void
    {
        Notification::fake();
        Storage::fake('public');
        $path = 'covers/vaks.jpg';
        Storage::disk('public')->put($path, 'bilde');
        $book = $this->book(['cover_image' => $path]);

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['remove_cover' => true]))
             ->assertOk()
             ->assertJsonPath('changes', ['cover']);

        $this->assertNull($book->fresh()->cover_image);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_cannot_give_owner_a_duplicate(): void
    {
        $book = $this->book();
        $this->book(['user_id' => $book->user_id, 'title' => 'Dune', 'author' => 'FrankHerbert']);

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'Dune', 'author' => 'Frank Herbert']))
             ->assertUnprocessable();
    }

    public function test_catalog_link_stays_after_rename(): void
    {
        $book = $this->book(['work_key' => 'ol:OL82563W']);

        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'Harijs Poters']))->assertOk();

        $this->assertSame('ol:OL82563W', $book->fresh()->work_key);
    }

    public function test_regular_user_cannot_edit_others_book(): void
    {
        $book = $this->book();

        $this->actingAs(User::factory()->create())
             ->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'Cits']))
             ->assertForbidden();
    }

    public function test_owner_sees_notification_in_bell(): void
    {
        $book = $this->book();
        $this->admin()->putJson("/api/admin/books/{$book->id}", $this->form($book, ['title' => 'Harry Potter']))->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($book->user)->getJson('/api/notifications')
             ->assertJsonPath('data.0.kind', 'book_edited')
             ->assertJsonPath('data.0.link', '/dashboard');
    }
}
