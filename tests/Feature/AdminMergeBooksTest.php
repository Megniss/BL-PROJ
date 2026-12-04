<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// admins apvieno vienu un to pašu grāmatu ar dažādiem nosaukumiem
class AdminMergeBooksTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('auth_token');
        $token->accessToken->forceFill(['admin_until' => now()->addHour()])->save();

        return $this->withToken($token->plainTextToken);
    }

    private function book(string $title, array $attrs = []): Book
    {
        return Book::factory()->create($attrs + ['title' => $title, 'author' => 'GeorgeOrwell', 'status' => 'Available']);
    }

    public function test_merge_puts_all_copies_in_one_card(): void
    {
        $a = $this->book('1984');
        $this->book('1984');
        $b = $this->book('NineteenEighty-Four');
        $wish = Wishlist::create(['user_id' => User::factory()->create()->id, 'title' => 'NineteenEighty-Four', 'author' => 'GeorgeOrwell']);

        $this->admin()->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id])->assertOk();

        $this->assertSame($a->work_key, $b->fresh()->work_key);
        $this->assertSame($a->work_key, $wish->fresh()->work_key);
        $this->assertDatabaseHas('admin_logs', ['action' => 'merge_books', 'target_id' => $a->id]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/browse')->assertJsonPath('total', 1)->assertJsonPath('data.0.copies_count', 3);
    }

    public function test_merge_keeps_catalog_key(): void
    {
        $plain = $this->book('NineteenEighty-Four');
        $linked = $this->book('1984', ['work_key' => 'ol:OL1168083W']);

        // apvieno "kataloga" grāmatu ar parasto - atslēga paliek kataloga
        $this->admin()->postJson('/api/admin/books/merge', ['book_id' => $linked->id, 'into_id' => $plain->id])
             ->assertOk()->assertJsonPath('work_key', 'ol:OL1168083W');

        $this->assertSame('ol:OL1168083W', $plain->fresh()->work_key);
    }

    public function test_new_book_with_merged_title_joins_group(): void
    {
        $a = $this->book('1984');
        $b = $this->book('NineteenEighty-Four');
        $this->admin()->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->create())->postJson('/api/books', [
            'title' => 'Nineteen Eighty-Four', 'author' => 'George Orwell',
            'genre' => 'Klasika', 'language' => 'English', 'condition' => 'Good',
        ])->assertCreated()->assertJsonPath('work_key', $a->work_key);
    }

    public function test_split_moves_title_back_to_own_card(): void
    {
        $a = $this->book('1984');
        $b = $this->book('NineteenEighty-Four');
        $b2 = $this->book('NineteenEighty-Four');
        $admin = $this->admin();
        $admin->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id])->assertOk();

        $admin->patchJson("/api/admin/books/{$b->id}/split")->assertOk();

        $this->assertSame('nineteeneighty-four|georgeorwell', $b->fresh()->work_key);
        $this->assertSame('nineteeneighty-four|georgeorwell', $b2->fresh()->work_key);
        $this->assertSame('1984|georgeorwell', $a->fresh()->work_key);
    }

    public function test_admin_list_shows_other_titles(): void
    {
        $a = $this->book('1984');
        $b = $this->book('NineteenEighty-Four');
        $admin = $this->admin();
        $admin->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id]);

        $row = collect($admin->getJson('/api/admin/books')->json())->firstWhere('id', $a->id);
        $this->assertSame(['NineteenEighty-Four - GeorgeOrwell'], $row['other_titles']);
    }

    public function test_cannot_merge_same_group_or_split_unmerged(): void
    {
        $a = $this->book('1984');
        $b = $this->book('1984');
        $admin = $this->admin();

        $admin->postJson('/api/admin/books/merge', ['book_id' => $a->id, 'into_id' => $b->id])->assertUnprocessable();
        $admin->patchJson("/api/admin/books/{$a->id}/split")->assertUnprocessable();
    }

    public function test_regular_user_cannot_merge(): void
    {
        $a = $this->book('1984');
        $b = $this->book('NineteenEighty-Four');

        $this->actingAs(User::factory()->create())
             ->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id])
             ->assertForbidden();
    }
}
