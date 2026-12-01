<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\SwapRequest;
use App\Notifications\SwapAccepted;
use App\Notifications\SwapChoiceDeclined;
use App\Notifications\SwapDeclined;
use App\Notifications\SwapPicked;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SwapRequestController extends Controller
{
    // offered_book_id var nebūt - tad īpašnieks pats izvēlas no pieprasītāja grāmatām
    public function store(Request $request)
    {
        $data = $request->validate([
            'offered_book_id' => ['nullable', 'integer', 'exists:books,id'],
            'wanted_book_id' => ['required', 'integer', 'exists:books,id'],
        ]);

        $user = $request->user();
        $offeredBook = isset($data['offered_book_id']) ? Book::findOrFail($data['offered_book_id']) : null;
        $wantedBook = Book::findOrFail($data['wanted_book_id']);

        if ($offeredBook && $offeredBook->user_id !== $user->id) {
            return response()->json(['message' => 'You do not own the offered book.'], 403);
        }

        if ($wantedBook->user_id === $user->id) {
            return response()->json(['message' => 'You cannot request your own book.'], 422);
        }

        if (($offeredBook && $offeredBook->status !== 'Available') || $wantedBook->status !== 'Available') {
            return response()->json(['message' => 'One or both books are no longer available.'], 422);
        }

        // ja ļauj izvēlēties otram, vajag vismaz vienu brīvu grāmatu, no kā izvēlēties
        if (!$offeredBook && !$user->books()->where('status', 'Available')->exists()) {
            return response()->json(['message' => 'You have no available books to offer.'], 422);
        }

        // bloķētie nevar mainīties
        if ($user->blockedUserIds()->contains($wantedBook->user_id)) {
            return response()->json(['message' => 'You cannot swap with this user.'], 422);
        }

        $exists = SwapRequest::where('requester_id', $user->id)
            ->where('wanted_book_id', $wantedBook->id)
            ->where('status', 'pending')
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'You already have a pending request for this book.'], 422);
        }

        $swap = DB::transaction(function () use ($offeredBook, $wantedBook, $user) {
            $offeredBook?->update(['status' => 'Pending']);
            $wantedBook->update(['status' => 'Pending']);

            return SwapRequest::create([
                'requester_id' => $user->id,
                'owner_id' => $wantedBook->user_id,
                'offered_book_id' => $offeredBook?->id,
                'wanted_book_id' => $wantedBook->id,
                'open_offer' => $offeredBook === null,
                'status' => 'pending',
            ]);
        });

        return response()->json($swap->load(['offeredBook', 'wantedBook', 'requester:id,name']), 201);
    }

    public function incoming(Request $request)
    {
        $requests = SwapRequest::where('owner_id', $request->user()->id)
            ->where('owner_dismissed', false)
            ->with(['requester:id,name', 'offeredBook', 'wantedBook'])
            ->latest()
            ->get();

        return response()->json($requests);
    }

    public function outgoing(Request $request)
    {
        $requests = SwapRequest::where('requester_id', $request->user()->id)
            ->where('requester_dismissed', false)
            ->with(['offeredBook', 'wantedBook.user:id,name', 'owner:id,name'])
            ->latest()
            ->get();

        return response()->json($requests);
    }

    // pieprasītāja brīvās grāmatas, no kurām īpašnieks var izvēlēties
    // arī parastam pieprasījumam - īpašnieks var palūgt citu grāmatu (pretpiedāvājums)
    public function choices(Request $request, SwapRequest $swap)
    {
        if ($swap->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if (!in_array($swap->stage, ['pick', 'answer'])) {
            return response()->json(['message' => 'A book has already been chosen for this request.'], 422);
        }

        $books = Book::where('user_id', $swap->requester_id)
            ->where('status', 'Available')
            ->orderBy('title')
            ->get(['id', 'title', 'author', 'genre', 'condition', 'cover_image']);

        return response()->json($books);
    }

    // īpašnieks izvēlas grāmatu, tad pieprasītājam jāapstiprina
    // ja pieprasītājs jau piedāvāja grāmatu (answer), tā ir pretpiedāvājuma - vecā grāmata atkal brīva
    public function pick(Request $request, SwapRequest $swap)
    {
        if ($swap->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if (!in_array($swap->stage, ['pick', 'answer'])) {
            return response()->json(['message' => 'A book has already been chosen for this request.'], 422);
        }

        $data = $request->validate(['book_id' => ['required', 'integer']]);
        $book = Book::find($data['book_id']);

        if (!$book || $book->user_id !== $swap->requester_id) {
            return response()->json(['message' => 'This book is not in their library.'], 422);
        }

        if ($book->status !== 'Available') {
            return response()->json(['message' => 'This book is no longer available.'], 422);
        }

        // pretpiedāvājumā - ko pieprasītājs sākumā piedāvāja
        $oldBook = $swap->stage === 'answer' ? $swap->offeredBook : null;

        DB::transaction(function () use ($swap, $book, $oldBook) {
            $oldBook?->update(['status' => 'Available']);
            $book->update(['status' => 'Pending']);
            // open_offer = true, tagad pieprasītājam jāapstiprina (stage confirm)
            $swap->update(['offered_book_id' => $book->id, 'open_offer' => true]);
        });

        try {
            $swap->requester->notify(new SwapPicked($swap->fresh(['owner', 'offeredBook', 'wantedBook']), $oldBook?->title));
        } catch (\Exception $e) {}

        return response()->json($swap->fresh(['offeredBook', 'wantedBook', 'requester:id,name']));
    }

    public function destroy(Request $request, SwapRequest $swap)
    {
        $userId = $request->user()->id;
        $isRequester = $swap->requester_id === $userId;
        $isOwner = $swap->owner_id === $userId;

        if (!$isRequester && !$isOwner) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if ($swap->status === 'pending') {
            if (!$isRequester) {
                return response()->json(['message' => 'Decline the request before dismissing it.'], 422);
            }
            // pieprasītājs atceļ savu pieprasījumu
            $swap->release('requester', ['requester_dismissed' => true]);
            return response()->json(['message' => 'Request cancelled.']);
        }

        if ($isRequester) {
            $swap->update(['requester_dismissed' => true]);
        } else {
            $swap->update(['owner_dismissed' => true]);
        }

        return response()->json(['message' => 'Dismissed.']);
    }

    // parastu apmaiņu pieņem īpašnieks, bet ja īpašnieks izvēlējās grāmatu - apstiprina pieprasītājs
    public function accept(Request $request, SwapRequest $swap)
    {
        $userId = $request->user()->id;

        if ($swap->status !== 'pending') {
            return response()->json(['message' => 'This request is no longer pending.'], 422);
        }

        if ($swap->stage === 'pick' && $swap->owner_id === $userId) {
            return response()->json(['message' => 'Choose a book from their library first.'], 422);
        }

        $who = match ($swap->stage) {
            'answer' => $swap->owner_id === $userId ? 'owner' : null,
            'confirm' => $swap->requester_id === $userId ? 'requester' : null,
            default => null,
        };

        if (!$who) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $swap->complete($who);

        // paziņo otram
        try {
            $other = $who === 'owner' ? $swap->requester : $swap->owner;
            $other->notify(new SwapAccepted($swap->fresh(['offeredBook', 'wantedBook'])));
        } catch (\Exception $e) {}

        return response()->json($swap->fresh(['offeredBook', 'wantedBook', 'requester:id,name']));
    }

    // īpašnieks var noraidīt jebkurā brīdī, pieprasītājs - kad jāapstiprina īpašnieka izvēle
    public function decline(Request $request, SwapRequest $swap)
    {
        $userId = $request->user()->id;

        if ($swap->status !== 'pending') {
            return response()->json(['message' => 'This request is no longer pending.'], 422);
        }

        $byOwner = $swap->owner_id === $userId;
        $byRequester = $swap->requester_id === $userId && $swap->stage === 'confirm';

        if (!$byOwner && !$byRequester) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $swap->release($byOwner ? 'owner' : 'requester');

        try {
            if ($byOwner) {
                $swap->requester->notify(new SwapDeclined($swap->fresh(['offeredBook', 'wantedBook'])));
            } else {
                $swap->owner->notify(new SwapChoiceDeclined($swap->fresh(['requester', 'wantedBook'])));
            }
        } catch (\Exception $e) {}

        return response()->json($swap->fresh(['offeredBook', 'wantedBook', 'requester:id,name']));
    }
}
