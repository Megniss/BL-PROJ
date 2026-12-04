<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Wishlist;
use App\Support\WorkKey;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// vēlmju saraksts - grāmatas, ko lietotājs meklē
class WishlistController extends Controller
{
    public const MAX_ITEMS = 50;

    public function index(Request $request)
    {
        $user = $request->user();

        // ja grāmata jau ir pašam (piem. dabūja apmaiņā) - no saraksta ārā
        $owned = $user->books()->where('status', '!=', 'Removed')->pluck('work_key');

        $items = $user->wishlist()->latest()->get();
        foreach ($items as $i => $item) {
            if ($owned->contains($item->work_key)) {
                $item->delete();
                $items->forget($i);
            }
        }

        $blocked = $user->blockedUserIds();

        // cik eksemplāru šobrīd var pieprasīt
        $items = $items->values()->map(function ($item) use ($user, $blocked) {
            $item->available = Book::where('status', 'Available')
                ->where('user_id', '!=', $user->id)
                ->whereNotIn('user_id', $blocked)
                ->whereHas('user', fn($q) => $q->where('is_blocked', false))
                ->where('work_key', $item->work_key)
                ->count();
            return $item;
        });

        return response()->json($items);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        // tāpat kā grāmatām - lieli sākuma burti, bez atstarpēm, lai sakrīt
        $request->merge([
            'title' => $this->toPascalCase($request->input('title', '')),
            'author' => $this->toPascalCase($request->input('author', '')),
        ]);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:255', 'regex:/[\p{L}\p{N}]/u',
                Rule::unique('wishlists')->where(fn($q) => $q->where('user_id', $user->id)->where('author', $request->input('author')))],
            'author' => ['required', 'string', 'min:2', 'max:255', 'regex:/^[\p{L}\s\'\-\.]+$/u'],
        ], [
            'title.unique' => 'This book is already in your wishlist.',
            'title.min' => 'Title must be at least 2 characters.',
            'title.regex' => 'Title must contain at least one letter or number.',
            'author.min' => 'Author name must be at least 2 characters.',
            'author.regex' => 'Author name can only contain letters, spaces, hyphens, apostrophes, and dots.',
        ]);

        // izvēlēta no ieteikumiem (katalogs vai esoša grupa) vai pēc nosaukuma
        $picked = $request->input('work_key');
        if ($picked && (!is_string($picked) || !WorkKey::valid($picked))) {
            return response()->json(['message' => 'This book link is not valid. Pick the book again.'], 422);
        }
        $key = $picked ?: WorkKey::find($data['title'], $data['author']);

        $ownsIt = $user->books()->where('status', '!=', 'Removed')->where('work_key', $key)->exists();
        if ($ownsIt) {
            return response()->json(['message' => 'You already have this book in your library.'], 422);
        }

        if ($user->wishlist()->count() >= self::MAX_ITEMS) {
            return response()->json(['message' => 'Your wishlist is full (max ' . self::MAX_ITEMS . ' books).'], 422);
        }

        if ($user->wishlist()->where('work_key', $key)->exists()) {
            return response()->json(['message' => 'This book is already in your wishlist.'], 422);
        }

        $item = $user->wishlist()->create([...$data, 'work_key' => $key]);
        WorkKey::adopt($key, $item->title, $item->author);

        // vai kādam vispār ir šī grāmata (frontā rāda popup, ja nav)
        $item->exists_anywhere = Book::where('status', '!=', 'Removed')
            ->where('user_id', '!=', $user->id)
            ->where('work_key', $key)
            ->exists();

        return response()->json($item, 201);
    }

    public function destroy(Request $request, Wishlist $wishlist)
    {
        if ($wishlist->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $wishlist->delete();
        return response()->json(['message' => 'Removed from wishlist.']);
    }

    private function toPascalCase(string $value): string
    {
        return str_replace(' ', '', ucwords(mb_strtolower($value)));
    }
}
