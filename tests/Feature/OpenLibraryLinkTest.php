<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// grāmatas sasaiste ar Open Library - dažādi nosaukumi vienā kartītē
class OpenLibraryLinkTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'ol:OL1168083W';

    private function addBook(User $user, array $data)
    {
        return $this->actingAs($user)->postJson('/api/books', $data + [
            'genre' => 'Klasika', 'language' => 'English', 'condition' => 'Good',
        ]);
    }

    public function test_autocomplete_shows_catalog_books(): void
    {
        $this->catalogDocs = [
            ['key' => '/works/OL1168083W', 'title' => '1984', 'author_name' => ['George Orwell'], 'first_publish_year' => 1949],
            ['key' => '/works/bad', 'title' => 'Bez ID', 'author_name' => ['Kāds']],
        ];

        $this->actingAs(User::factory()->create())->getJson('/api/books/autocomplete?q=1984')
             ->assertOk()
             ->assertJsonCount(1)
             ->assertJsonPath('0.work_key', self::KEY)
             ->assertJsonPath('0.source', 'catalog')
             ->assertJsonPath('0.year', 1949);
    }

    public function test_catalog_book_we_already_have_is_shown_once(): void
    {
        Book::factory()->create(['title' => '1984', 'author' => 'GeorgeOrwell', 'work_key' => self::KEY]);
        $this->catalogDocs = [
            ['key' => '/works/OL1168083W', 'title' => '1984', 'author_name' => ['George Orwell']],
        ];

        $this->actingAs(User::factory()->create())->getJson('/api/books/autocomplete?q=1984')
             ->assertJsonCount(1)
             ->assertJsonPath('0.source', 'local');
    }

    public function test_linked_titles_end_up_in_one_card(): void
    {
        $this->addBook(User::factory()->create(), ['title' => '1984', 'author' => 'George Orwell', 'work_key' => self::KEY])->assertCreated();
        $this->addBook(User::factory()->create(), ['title' => 'Nineteen Eighty-Four', 'author' => 'George Orwell', 'work_key' => self::KEY])->assertCreated();

        $this->actingAs(User::factory()->create())->getJson('/api/browse')
             ->assertJsonPath('total', 1)
             ->assertJsonPath('data.0.copies_count', 2);
    }

    public function test_linking_pulls_in_older_books_with_same_title(): void
    {
        $old = Book::factory()->create(['title' => 'NineteenEighty-Four', 'author' => 'GeorgeOrwell']);

        $this->addBook(User::factory()->create(), ['title' => 'Nineteen Eighty-Four', 'author' => 'George Orwell', 'work_key' => self::KEY])->assertCreated();

        $this->assertSame(self::KEY, $old->fresh()->work_key);
    }

    public function test_rename_keeps_link(): void
    {
        $user = User::factory()->create();
        $id = $this->addBook($user, ['title' => '1984', 'author' => 'George Orwell', 'work_key' => self::KEY])->json('id');

        $this->actingAs($user)->putJson("/api/books/{$id}", [
            'title' => 'Tūkstoš deviņsimt astoņdesmit četri', 'author' => 'George Orwell',
            'genre' => 'Klasika', 'language' => 'Latviešu', 'condition' => 'Good',
        ])->assertOk();

        $this->assertSame(self::KEY, Book::find($id)->work_key);
    }

    public function test_unlink_goes_back_to_title(): void
    {
        $user = User::factory()->create();
        $id = $this->addBook($user, ['title' => '1984', 'author' => 'George Orwell', 'work_key' => self::KEY])->json('id');

        $this->actingAs($user)->putJson("/api/books/{$id}", [
            'title' => 'Dune', 'author' => 'Frank Herbert', 'unlink' => true,
            'genre' => 'Klasika', 'language' => 'English', 'condition' => 'Good',
        ])->assertOk();

        $this->assertSame('dune|frankherbert', Book::find($id)->work_key);
    }

    public function test_unknown_key_is_rejected(): void
    {
        $this->addBook(User::factory()->create(), ['title' => 'Dune', 'author' => 'Frank Herbert', 'work_key' => 'kaut|kas'])
             ->assertUnprocessable()
             ->assertJsonValidationErrors('title');

        $this->addBook(User::factory()->create(), ['title' => 'Dune', 'author' => 'Frank Herbert', 'work_key' => 'ol:nav-id'])
             ->assertUnprocessable();
    }

    public function test_wish_with_catalog_key_matches_other_title(): void
    {
        $wisher = User::factory()->create();

        $this->actingAs($wisher)->postJson('/api/wishlist', ['title' => '1984', 'author' => 'George Orwell', 'work_key' => self::KEY])
             ->assertCreated();

        $this->addBook(User::factory()->create(), ['title' => 'Nineteen Eighty-Four', 'author' => 'George Orwell', 'work_key' => self::KEY])->assertCreated();

        $this->actingAs($wisher)->getJson('/api/wishlist')->assertJsonPath('0.available', 1);
        $this->assertSame(self::KEY, Wishlist::first()->work_key);
    }

    public function test_catalog_down_still_gives_local_results(): void
    {
        Book::factory()->create(['title' => 'Dune', 'author' => 'FrankHerbert']);
        $this->catalogDocs = [];

        $this->actingAs(User::factory()->create())->getJson('/api/books/autocomplete?q=Dune')
             ->assertJsonCount(1)
             ->assertJsonPath('0.source', 'local');
    }
}
