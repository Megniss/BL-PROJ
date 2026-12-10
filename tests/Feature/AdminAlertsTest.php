<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\Book;
use App\Models\SwapRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// admin paneļa ziņojumi - kad rodas, kā atrisinās
class AdminAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('auth_token');
        $token->accessToken->forceFill(['admin_until' => now()->addHour()])->save();
        $this->app['auth']->forgetGuards();

        return $this->withToken($token->plainTextToken);
    }

    private function addBook(User $user, string $title, string $author)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->postJson('/api/books', [
            'title' => $title, 'author' => $author,
            'genre' => 'Klasika', 'language' => 'English', 'condition' => 'Good',
        ]);
    }

    // --- dublikāti ---

    public function test_same_title_other_author_raises_duplicate(): void
    {
        $this->addBook(User::factory()->create(), 'Harry Potter', 'JK Rowling')->assertCreated();
        $this->assertSame(0, AdminAlert::count());

        $this->addBook(User::factory()->create(), 'Harry Potter', 'J.K. Rowling')->assertCreated();

        $alert = AdminAlert::firstWhere('type', 'duplicate_book');
        $this->assertNotNull($alert);
        $this->assertCount(2, $alert->data['groups']);
    }

    public function test_same_book_twice_is_not_a_duplicate(): void
    {
        $this->addBook(User::factory()->create(), 'Dune', 'Frank Herbert')->assertCreated();
        $this->addBook(User::factory()->create(), 'Dune', 'Frank Herbert')->assertCreated();

        $this->assertSame(0, AdminAlert::count());
    }

    public function test_merging_resolves_duplicate_by_itself(): void
    {
        $a = Book::factory()->create(['title' => 'HarryPotter', 'author' => 'JkRowling']);
        $b = Book::factory()->create(['title' => 'HarryPotter', 'author' => 'J.K.Rowling']);
        \App\Support\AdminAlerts::checkTitle('HarryPotter');
        $this->assertSame('open', AdminAlert::first()->status);

        $this->admin()->postJson('/api/admin/books/merge', ['book_id' => $b->id, 'into_id' => $a->id])->assertOk();

        $alert = AdminAlert::first();
        $this->assertSame('resolved', $alert->status);
        $this->assertNull($alert->resolved_by);
    }

    // --- apmaiņas ---

    public function test_stale_swap_shows_and_settles(): void
    {
        $swap = SwapRequest::create([
            'requester_id' => User::factory()->create()->id,
            'owner_id' => User::factory()->create()->id,
            'offered_book_id' => Book::factory()->create()->id,
            'wanted_book_id' => Book::factory()->create()->id,
            'status' => 'pending',
        ]);
        $swap->forceFill(['created_at' => now()->subDays(8)])->save();

        $admin = $this->admin();
        $admin->getJson('/api/admin/alerts')
              ->assertJsonPath('0.type', 'stale_swap')
              ->assertJsonPath('0.data.swap_id', $swap->id)
              ->assertJsonPath('0.data.days', 8);

        $swap->update(['status' => 'declined']);
        $admin->getJson('/api/admin/alerts')->assertJsonCount(0);
        $this->assertSame('resolved', AdminAlert::first()->status);
    }

    // --- drošība ---

    public function test_locked_login_raises_alert(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'janis@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'janis@example.com', 'password' => 'nepareiza']);
        }

        $alert = AdminAlert::firstWhere('type', 'login_locked');
        $this->assertSame($user->id, $alert->data['user_id']);
    }

    public function test_wrong_admin_password_counts_up(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_password' => 'pareiza-parole-123']);
        $token = $admin->createToken('auth_token')->plainTextToken;

        $this->withToken($token)->postJson('/api/admin/unlock', ['admin_password' => 'nepareiza1'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/admin/unlock', ['admin_password' => 'nepareiza2'])->assertStatus(422);

        $this->assertSame(2, AdminAlert::firstWhere('type', 'admin_password_failed')->count);
    }

    // --- aizdomīgi lietotāji ---

    public function test_user_blocked_by_three_raises_alert(): void
    {
        $bad = User::factory()->create();

        foreach (range(1, 3) as $i) {
            $this->app['auth']->forgetGuards();
            $this->actingAs(User::factory()->create())->postJson("/api/blocks/{$bad->id}")->assertOk();
            $this->assertSame($i === 3, AdminAlert::where('type', 'blocked_by_many')->exists());
        }

        $this->assertSame(3, AdminAlert::first()->data['n']);
    }

    public function test_two_one_star_ratings_raise_alert(): void
    {
        $giver = User::factory()->create();

        foreach (range(1, 2) as $i) {
            $taker = User::factory()->create();
            $swap = SwapRequest::create([
                'requester_id' => $taker->id,
                'owner_id' => $giver->id,
                'offered_book_id' => Book::factory()->create(['user_id' => $giver->id])->id,
                'wanted_book_id' => Book::factory()->create(['user_id' => $taker->id])->id,
                'status' => 'accepted',
            ]);
            $this->app['auth']->forgetGuards();
            $this->actingAs($taker)->postJson('/api/ratings', ['swap_request_id' => $swap->id, 'stars' => 1])->assertCreated();
        }

        $alert = AdminAlert::firstWhere('type', 'low_ratings');
        $this->assertSame($giver->id, $alert->data['user_id']);
        $this->assertSame(2, $alert->data['n']);
    }

    public function test_many_books_in_an_hour_raise_alert(): void
    {
        $user = User::factory()->create();
        Book::factory()->count(9)->create(['user_id' => $user->id]);

        $this->addBook($user, 'Desmitā', 'Kāds Autors')->assertCreated();

        $this->assertSame(10, AdminAlert::firstWhere('type', 'book_spam')->data['n']);
    }

    // --- admina darbības ---

    public function test_resolve_dismiss_and_reopen(): void
    {
        $user = User::factory()->create();
        \App\Support\AdminAlerts::loginLocked($user);
        $alert = AdminAlert::first();
        $admin = $this->admin();

        $admin->getJson('/api/admin/alerts/count')->assertJsonPath('count', 1);

        $admin->patchJson("/api/admin/alerts/{$alert->id}/resolve")->assertOk();
        $admin->getJson('/api/admin/alerts/count')->assertJsonPath('count', 0);
        $admin->getJson('/api/admin/alerts?status=closed')->assertJsonPath('0.status', 'resolved');

        // atkārtojas pēc atrisināšanas - atkal atvērts
        \App\Support\AdminAlerts::loginLocked($user);
        $this->assertSame('open', $alert->fresh()->status);

        // ignorēts - vairs neatveras
        $admin->patchJson("/api/admin/alerts/{$alert->id}/dismiss")->assertOk();
        \App\Support\AdminAlerts::loginLocked($user);
        $this->assertSame('dismissed', $alert->fresh()->status);

        $admin->patchJson("/api/admin/alerts/{$alert->id}/reopen")->assertOk();
        $this->assertSame('open', $alert->fresh()->status);
    }

    public function test_regular_user_cannot_see_alerts(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/admin/alerts')->assertForbidden();
    }
}
