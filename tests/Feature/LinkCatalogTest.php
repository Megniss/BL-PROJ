<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Wishlist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// books:link-catalog - esošo grāmatu sasaiste ar Open Library
class LinkCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalogDocs = [
            ['key' => '/works/OL1168083W', 'title' => '1984', 'author_name' => ['George Orwell']],
            ['key' => '/works/OL893415W', 'title' => 'Dune', 'author_name' => ['Frank Herbert']],
            ['key' => '/works/OL82563W', 'title' => "Harry Potter and the Philosopher's Stone", 'author_name' => ['J. K. Rowling']],
        ];
    }

    public function test_links_exact_matches(): void
    {
        $dune = Book::factory()->create(['title' => 'Dune', 'author' => 'FrankHerbert']);
        $wish = Wishlist::create(['user_id' => User::factory()->create()->id, 'title' => 'Dune', 'author' => 'FrankHerbert']);
        $harry = Book::factory()->create(['title' => "HarryPotterAndThePhilosopher'sStone", 'author' => 'J.K.Rowling']);

        $this->artisan('books:link-catalog', ['--delay' => 0])->assertSuccessful();

        $this->assertSame('ol:OL893415W', $dune->fresh()->work_key);
        $this->assertSame('ol:OL893415W', $wish->fresh()->work_key);
        $this->assertSame('ol:OL82563W', $harry->fresh()->work_key);
    }

    public function test_unsure_match_is_left_alone(): void
    {
        // nosaukums cits (1984), autors cits (Herberts) - nesasaista
        $nineteen = Book::factory()->create(['title' => 'NineteenEighty-Four', 'author' => 'GeorgeOrwell']);
        $wrongAuthor = Book::factory()->create(['title' => 'Dune', 'author' => 'KādsCits']);

        $this->artisan('books:link-catalog', ['--delay' => 0])->assertSuccessful();

        $this->assertSame('nineteeneighty-four|georgeorwell', $nineteen->fresh()->work_key);
        $this->assertSame('dune|kādscits', $wrongAuthor->fresh()->work_key);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $dune = Book::factory()->create(['title' => 'Dune', 'author' => 'FrankHerbert']);

        $this->artisan('books:link-catalog', ['--delay' => 0, '--dry-run' => true])->assertSuccessful();

        $this->assertSame('dune|frankherbert', $dune->fresh()->work_key);
    }
}
