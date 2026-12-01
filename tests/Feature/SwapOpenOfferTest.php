<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\SwapRequest;
use App\Models\User;
use App\Notifications\SwapAccepted;
use App\Notifications\SwapChoiceDeclined;
use App\Notifications\SwapDeclined;
use App\Notifications\SwapPicked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

// pieprasītājs nezina ko piedāvāt - īpašnieks izvēlas no viņa grāmatām, pieprasītājs apstiprina
class SwapOpenOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;
    private User $owner;
    private Book $wanted;
    private Book $mine;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->requester = User::factory()->create();
        $this->owner = User::factory()->create();
        $this->wanted = Book::factory()->create(['user_id' => $this->owner->id, 'status' => 'Available']);
        $this->mine = Book::factory()->create(['user_id' => $this->requester->id, 'status' => 'Available']);
    }

    private function openRequest(): SwapRequest
    {
        $id = $this->actingAs($this->requester)->postJson('/api/swap-requests', [
            'offered_book_id' => null,
            'wanted_book_id' => $this->wanted->id,
        ])->assertCreated()->assertJsonPath('stage', 'pick')->json('id');

        return SwapRequest::find($id);
    }

    public function test_request_without_offered_book_waits_for_owner_pick(): void
    {
        $swap = $this->openRequest();

        $this->assertTrue($swap->open_offer);
        $this->assertNull($swap->offered_book_id);
        $this->assertSame('Pending', $this->wanted->fresh()->status);
        // mana grāmata vēl brīva, kamēr īpašnieks nav izvēlējies
        $this->assertSame('Available', $this->mine->fresh()->status);
    }

    public function test_cannot_let_owner_choose_without_available_books(): void
    {
        $this->mine->update(['status' => 'UnderReview']);

        $this->actingAs($this->requester)->postJson('/api/swap-requests', ['wanted_book_id' => $this->wanted->id])
            ->assertStatus(422);
    }

    public function test_owner_cannot_accept_before_picking(): void
    {
        $swap = $this->openRequest();

        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/accept")->assertStatus(422);
    }

    public function test_owner_sees_choices_and_picks_book(): void
    {
        $swap = $this->openRequest();
        $taken = Book::factory()->create(['user_id' => $this->requester->id, 'status' => 'Pending']);

        $this->actingAs($this->owner)->getJson("/api/swap-requests/{$swap->id}/choices")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->mine->id);

        // aizņemtu grāmatu izvēlēties nevar
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $taken->id])
            ->assertStatus(422);

        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id])
            ->assertOk()->assertJsonPath('stage', 'confirm');

        $this->assertSame('Pending', $this->mine->fresh()->status);
        Notification::assertSentTo($this->requester, SwapPicked::class);

        // otrreiz izvēlēties nevar
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id])
            ->assertStatus(422);
    }

    public function test_others_cannot_pick_or_see_choices(): void
    {
        $swap = $this->openRequest();
        $stranger = User::factory()->create();
        $foreign = Book::factory()->create(['user_id' => $stranger->id, 'status' => 'Available']);

        $this->actingAs($stranger)->getJson("/api/swap-requests/{$swap->id}/choices")->assertForbidden();
        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id])
            ->assertForbidden();
        // svešu grāmatu (ne pieprasītāja) izvēlēties nevar
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $foreign->id])
            ->assertStatus(422);
    }

    public function test_requester_confirms_and_books_are_swapped(): void
    {
        $swap = $this->openRequest();
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id]);

        // īpašnieks pats savu izvēli apstiprināt nevar
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/accept")->assertForbidden();

        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/accept")
            ->assertOk()->assertJsonPath('status', 'accepted');

        $this->assertSame($this->requester->id, $this->wanted->fresh()->user_id);
        $this->assertSame($this->owner->id, $this->mine->fresh()->user_id);
        $this->assertSame('requester', $swap->fresh()->closed_by);
        Notification::assertSentTo($this->owner, SwapAccepted::class, function ($n) {
            // īpašnieks saņēma pieprasītāja grāmatu
            return $n->toDatabase($this->owner)['wanted_book'] === $this->mine->title;
        });
    }

    public function test_requester_declines_choice_and_both_books_are_free(): void
    {
        $swap = $this->openRequest();
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id]);

        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/decline")
            ->assertOk()->assertJsonPath('status', 'declined');

        $this->assertSame('Available', $this->wanted->fresh()->status);
        $this->assertSame('Available', $this->mine->fresh()->status);
        Notification::assertSentTo($this->owner, SwapChoiceDeclined::class);
    }

    public function test_requester_cannot_decline_before_owner_picks(): void
    {
        $swap = $this->openRequest();

        // pirms izvēles pieprasītājs var tikai atcelt (delete)
        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/decline")->assertForbidden();
        $this->actingAs($this->requester)->deleteJson("/api/swap-requests/{$swap->id}")->assertOk();
        $this->assertSame('Available', $this->wanted->fresh()->status);
    }

    public function test_owner_declines_open_request(): void
    {
        $swap = $this->openRequest();

        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/decline")->assertOk();

        $this->assertSame('Available', $this->wanted->fresh()->status);
        Notification::assertSentTo($this->requester, SwapDeclined::class, function ($n) {
            return $n->toDatabase($this->requester)['offered_book'] === null;
        });
    }

    public function test_bell_shows_confirm_to_requester(): void
    {
        $swap = $this->openRequest();

        $this->actingAs($this->owner)->getJson('/api/notifications')
            ->assertJsonPath('pending_swaps.0.stage', 'pick');
        $this->actingAs($this->requester)->getJson('/api/notifications')->assertJsonCount(0, 'pending_swaps');

        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id]);

        $this->actingAs($this->requester)->getJson('/api/notifications')
            ->assertJsonPath('pending_swaps.0.stage', 'confirm');
        // īpašniekam vairs nav ko darīt
        $this->actingAs($this->owner)->getJson('/api/notifications')->assertJsonCount(0, 'pending_swaps');
    }

    // pretpiedāvājums: pieprasītājs piedāvā konkrētu grāmatu, īpašnieks palūdz citu
    private function normalRequest(): SwapRequest
    {
        $id = $this->actingAs($this->requester)->postJson('/api/swap-requests', [
            'offered_book_id' => $this->mine->id,
            'wanted_book_id' => $this->wanted->id,
        ])->assertCreated()->assertJsonPath('stage', 'answer')->json('id');

        return SwapRequest::find($id);
    }

    public function test_owner_can_ask_for_another_book(): void
    {
        $other = Book::factory()->create(['user_id' => $this->requester->id, 'status' => 'Available']);
        $swap = $this->normalRequest();

        // piedāvātā grāmata aizņemta, tāpēc izvēlē tikai otra
        $this->actingAs($this->owner)->getJson("/api/swap-requests/{$swap->id}/choices")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $other->id);

        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $other->id])
            ->assertOk()->assertJsonPath('stage', 'confirm');

        // sākotnējā grāmata atkal brīva, jaunā aizturēta
        $this->assertSame('Available', $this->mine->fresh()->status);
        $this->assertSame('Pending', $other->fresh()->status);
        Notification::assertSentTo($this->requester, SwapPicked::class, function ($n) {
            return $n->toDatabase($this->requester)['instead_of'] === $this->mine->title;
        });

        // īpašnieks vairs pats pieņemt nevar, apstiprina pieprasītājs
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/accept")->assertForbidden();
        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/accept")->assertOk();

        $this->assertSame($this->owner->id, $other->fresh()->user_id);
        $this->assertSame($this->requester->id, $this->mine->fresh()->user_id);
        $this->assertSame($this->requester->id, $this->wanted->fresh()->user_id);
    }

    public function test_requester_declines_counter_offer(): void
    {
        $other = Book::factory()->create(['user_id' => $this->requester->id, 'status' => 'Available']);
        $swap = $this->normalRequest();
        $this->actingAs($this->owner)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $other->id]);

        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/decline")->assertOk();

        foreach ([$this->mine, $other, $this->wanted] as $book) {
            $this->assertSame('Available', $book->fresh()->status);
        }
        Notification::assertSentTo($this->owner, SwapChoiceDeclined::class);
    }

    public function test_requester_cannot_decline_own_normal_request(): void
    {
        $swap = $this->normalRequest();

        // parastu pieprasījumu pieprasītājs var tikai atcelt
        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/decline")->assertForbidden();
        $this->actingAs($this->requester)->patchJson("/api/swap-requests/{$swap->id}/pick", ['book_id' => $this->mine->id])
            ->assertForbidden();
    }

    public function test_admin_cannot_accept_before_pick(): void
    {
        $swap = $this->openRequest();
        $admin = User::factory()->create(['is_admin' => true]);
        $token = $admin->createToken('auth_token');
        $token->accessToken->forceFill(['admin_until' => now()->addHour()])->save();
        $this->app['auth']->forgetGuards();

        $this->withToken($token->plainTextToken)->patchJson("/api/admin/swaps/{$swap->id}/accept")->assertStatus(422);
    }
}
