<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\User;
use App\Support\Distance;
use App\Support\OpenLibrary;
use App\Support\WishlistMatcher;
use App\Support\WorkKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookController extends Controller
{
    // grāmatas, ko var dabūt apmaiņā - viena kartīte katrai grāmatai (work_key)
    public function browse(Request $request)
    {
        $user = auth('sanctum')->user();
        $hasLocation = $user?->hasLocation() ?? false;

        $query = $this->swappableCopies($user);

        if ($search = $request->query('search')) {
            // atrod visu grupu, ja kaut viens eksemplārs atbilst (meklē "1984", parādās arī "Nineteen Eighty-Four")
            $query->whereIn('books.work_key', Book::select('work_key')->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%")
                  ->orWhere('genre', 'like', "%{$search}%");
            }));
        }

        if ($genres = $request->query('genres')) {
            $query->whereIn('books.genre', (array) $genres);
        }

        if ($languages = $request->query('languages')) {
            $query->whereIn('books.language', (array) $languages);
        }

        $distance = $hasLocation ? $this->ownerDistanceSql($user) : null;
        if ($distance && ($km = (int) $request->query('max_km'))) {
            $query->whereRaw("$distance <= " . Distance::limit($km));
        }

        // visu eksemplāru vērtējumi kopā, saskaitīti vienreiz un pievienoti ar join
        $ratings = DB::table('ratings as r')
            ->join('books as rb', 'rb.id', '=', 'r.book_id')
            ->selectRaw('rb.work_key as wk, avg(r.stars) as avg_stars, count(*) as cnt')
            ->groupBy('rb.work_key');

        // cik reizes šī grāmata samainīta (pieņemtas apmaiņas, kur to izvēlējās), kārtošanai "most_swapped"
        $swaps = DB::table('swap_requests as s')
            ->join('books as sb', 'sb.id', '=', 's.wanted_book_id')
            ->where('s.status', 'accepted')
            ->selectRaw('sb.work_key as wk, count(*) as cnt')
            ->groupBy('sb.work_key');

        $query->leftJoinSub($ratings, 'rs', 'rs.wk', '=', 'books.work_key')
            ->leftJoinSub($swaps, 'sw', 'sw.wk', '=', 'books.work_key')
            ->selectRaw('coalesce(max(sw.cnt), 0) as swaps_count')
            ->selectRaw('max(books.id) as rep_id, count(*) as copies_count, max(books.created_at) as newest')
            ->selectRaw('max(books.cover_image) as any_cover')
            ->selectRaw('max(rs.avg_stars) as ratings_avg_stars')
            ->selectRaw('coalesce(max(rs.cnt), 0) as ratings_count')
            ->groupBy('books.work_key');

        if ($distance) {
            $query->selectRaw("min($distance) as distance_sq");
        }

        $sort = $request->query('sort', 'title_asc');
        if ($sort === 'nearest' && !$distance) {
            $sort = 'title_asc';
        }

        match ($sort) {
            'title_desc' => $query->orderByRaw('min(lower(books.title)) desc'),
            'author_asc' => $query->orderByRaw('min(lower(books.author)) asc'),
            'author_desc' => $query->orderByRaw('min(lower(books.author)) desc'),
            'newest' => $query->orderByDesc('newest'),
            'popular' => $query->orderByDesc('ratings_count'),
            'top_rated' => $query->orderByDesc('ratings_avg_stars'),
            'most_swapped' => $query->orderByDesc('swaps_count')->orderByRaw('min(lower(books.title)) asc'),
            'nearest' => $query->orderByRaw('distance_sq is null')->orderBy('distance_sq'),
            default => $query->orderByRaw('min(lower(books.title)) asc'),
        };

        $perPage = min((int) $request->query('per_page', 12), 500);
        $groups = $query->paginate($perPage);

        // katrai grupai viens eksemplārs, ko rādīt kartītē
        $reps = Book::with('user:id,name')->whereIn('id', $groups->pluck('rep_id'))->get()->keyBy('id');

        $groups->setCollection($groups->getCollection()->map(function ($g) use ($reps) {
            $book = $reps[$g->rep_id];

            return [
                ...$book->toArray(),
                'cover_image' => $book->cover_image ?? $g->any_cover,
                'copies_count' => (int) $g->copies_count,
                'ratings_avg_stars' => $g->ratings_avg_stars,
                'ratings_count' => (int) $g->ratings_count,
                'swaps_count' => (int) $g->swaps_count,
                'distance_km' => Distance::toKm($g->distance_sq ?? null),
            ];
        }));

        return response()->json([...$groups->toArray(), 'has_location' => $hasLocation]);
    }

    // kopējā karte - pieejamās grāmatas pa ~5 km reģioniem, bez lietotāju vārdiem
    public function map()
    {
        $user = auth('sanctum')->user();
        $mine = $user ? $this->ownedKeys($user) : collect();

        $books = Book::query()
            ->where('status', 'Available')
            ->whereHas('user', fn($q) => $q->where('show_on_map', true)
                ->where('is_blocked', false)
                ->whereNull('deleted_at')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude'))
            ->when($user, fn($q) => $q->where('user_id', '!=', $user->id))
            ->with('user:id,latitude,longitude')
            ->orderBy('title')
            ->get()
            ->reject(fn($b) => $mine->contains($b->work_key));

        $points = [];
        foreach ($books as $book) {
            $lat = $this->coarse($book->user->latitude, 0.05);
            $lng = $this->coarse($book->user->longitude, 0.08);
            $cell = "$lat,$lng";
            $key = $book->work_key;

            $points[$cell] ??= ['lat' => $lat, 'lng' => $lng, 'books' => []];

            // vienāda grāmata vienā reģionā - vienreiz ar skaitu
            if (isset($points[$cell]['books'][$key])) {
                $points[$cell]['books'][$key]['copies']++;
                $points[$cell]['books'][$key]['cover_image'] ??= $book->cover_image;
                continue;
            }

            $points[$cell]['books'][$key] = [
                ...$book->only(['id', 'title', 'author', 'genre', 'cover_image']),
                'copies' => 1,
            ];
        }

        return response()->json(array_values(array_map(fn($p) => [
            ...$p,
            'books' => array_values($p['books']),
        ], $points)));
    }

    // režģa šūnas centrs - ~5 km Latvijā
    private function coarse(float $value, float $step): float
    {
        return round(floor($value / $step) * $step + $step / 2, 3);
    }

    // visi pieejamie konkrētās grāmatas eksemplāri
    public function copies(Request $request)
    {
        $data = $request->validate([
            'work_key' => ['required_without:title', 'nullable', 'string'],
            'title' => ['required_without:work_key', 'nullable', 'string'],
            'author' => ['required_without:work_key', 'nullable', 'string'],
        ]);

        // vecās saites (e-pastā) nāk ar title + author
        $key = $data['work_key'] ?? WorkKey::find($data['title'], $data['author']);

        $user = auth('sanctum')->user();

        if ($user && $this->ownedKeys($user)->contains($key)) {
            return response()->json(['i_have' => true, 'copies' => []]);
        }

        $query = $this->swappableCopies($user)
            ->with('user:id,name')
            ->withAvg('ratings', 'stars')
            ->withCount('ratings')
            ->where('books.work_key', $key);

        if ($user?->hasLocation()) {
            $query->selectRaw($this->ownerDistanceSql($user) . ' as distance_sq')
                ->orderByRaw('distance_sq is null')->orderBy('distance_sq');
        }

        $blocked = $user ? $user->blockedUserIds() : collect();

        $copies = $query->latest('books.created_at')->get()->map(function ($book) use ($blocked) {
            $book->distance_km = Distance::toKm($book->distance_sq);
            $book->blocked = $blocked->contains($book->user_id);
            unset($book->distance_sq);
            return $book;
        });

        return response()->json(['i_have' => false, 'copies' => $copies]);
    }

    // ieteikumi pievienojot grāmatu - vispirms jau esošās, tad no Open Library kataloga
    public function autocomplete(Request $request)
    {
        $raw = trim((string) $request->query('q', ''));
        $q = $this->normalize($raw);

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $mine = $this->ownedKeys($request->user());

        $local = Book::where('status', '!=', 'Removed')
            ->where(fn($w) => $w->where('title', 'like', "%{$q}%")->orWhere('author', 'like', "%{$q}%"))
            ->selectRaw('min(title) as title, min(author) as author, min(genre) as genre, work_key, count(*) as copies')
            ->groupBy('work_key')
            ->orderByDesc('copies')
            ->limit(5)
            ->get()
            ->map(fn($b) => [
                'title' => $b->title,
                'author' => $b->author,
                'genre' => $b->genre,
                'work_key' => $b->work_key,
                'source' => 'local',
            ]);

        // katalogs - tikai tie darbi, kuru mums vēl nav sarakstā
        $catalog = collect(OpenLibrary::search($raw))
            ->reject(fn($c) => $local->contains('work_key', $c['work_key']))
            ->map(fn($c) => [...$c, 'genre' => null, 'source' => 'catalog']);

        $results = $local->concat($catalog)
            ->map(fn($b) => [...$b, 'mine' => $mine->contains($b['work_key'])])
            ->values();

        return response()->json($results);
    }

    public function authors(Request $request)
    {
        $q = $this->normalize((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(
            Book::where('status', '!=', 'Removed')
                ->where('author', 'like', "%{$q}%")
                ->selectRaw('min(author) as author, count(*) as books')
                ->groupByRaw('lower(author)')
                ->orderByDesc('books')
                ->limit(8)
                ->pluck('author')
        );
    }

    // eksemplāri, ko lietotājs var pieprasīt - bez savām un jau esošām grāmatām
    private function swappableCopies(?User $user)
    {
        $query = Book::query()
            ->where('books.status', 'Available')
            ->whereHas('user', fn($q) => $q->where('is_blocked', false));

        if ($user) {
            // not in nevis not exists - savas grāmatas nolasa vienreiz, nevis katrai rindai
            // ar 10 000 grāmatām not exists bija ~5 s (NFP-02)
            $query->where('books.user_id', '!=', $user->id)
                ->whereRaw(
                    "books.work_key not in (select mine.work_key from books as mine where mine.user_id = ? and mine.status != 'Removed')",
                    [$user->id]
                );
        }

        return $query;
    }

    private function ownerDistanceSql(User $user): string
    {
        $expr = Distance::sql($user, 'owners.latitude', 'owners.longitude');

        return "(select $expr from users as owners where owners.id = books.user_id)";
    }

    // grāmatas, kas lietotājam jau ir
    private function ownedKeys(User $user)
    {
        return $user->books()->where('status', '!=', 'Removed')->pluck('work_key');
    }

    // tāpat kā saglabājot - bez atstarpēm
    private function normalize(string $value): string
    {
        return str_replace(' ', '', trim($value));
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $books = $user->books()->latest()->get();

        // kas citi meklē šīs grāmatas (no vēlmju sarakstiem)
        $wanted = WishlistMatcher::wantedBy($user, $books->where('status', '!=', 'Removed'));
        $books->each(function ($b) use ($wanted) {
            $w = $wanted[$b->work_key] ?? null;
            $b->wanted_count = $w['count'] ?? 0;
            $b->wanted_by = $w['users'] ?? [];
        });

        return response()->json($books);
    }

    // pirmie burti lieli, atstarpes ārā
    private function toPascalCase(string $value): string
    {
        return str_replace(' ', '', ucwords(mb_strtolower($value)));
    }

    public function store(Request $request)
    {
        $request->merge([
            'title' => $this->toPascalCase($request->input('title', '')),
            'author' => $this->toPascalCase($request->input('author', '')),
        ]);

        $userId = $request->user()->id;

        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:255',
                'regex:/[\p{L}\p{N}]/u',
                Rule::unique('books')->where(fn($q) => $q->where('user_id', $userId)->where('author', $request->input('author')))],
            'author' => ['required', 'string', 'min:2', 'max:255',
                'regex:/^[\p{L}\s\'\-\.]+$/u'],
            'genre' => ['required', 'string', 'max:100'],
            'language' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'in:New,Good,Fair,Worn'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'title.unique' => 'You already have a book with this title and author in your library.',
            'title.min' => 'Title must be at least 2 characters.',
            'title.regex' => 'Title must contain at least one letter or number.',
            'author.min' => 'Author name must be at least 2 characters.',
            'author.regex' => 'Author name can only contain letters, spaces, hyphens, apostrophes, and dots.',
        ]);

        $key = $this->resolveKey($request, $data);
        $this->ensureNotOwned($request->user(), $key);

        $book = $request->user()->books()->create([...$data, 'work_key' => $key]);
        WorkKey::adopt($key, $book->title, $book->author);

        // pievienoja - pats vairs nemeklē, citiem paziņojam
        $request->user()->wishlist()->where('work_key', $book->work_key)->delete();
        WishlistMatcher::bookAdded($book->fresh());

        return response()->json($book, 201);
    }

    // apmaiņā vai admina pārbaudē esošu grāmatu mainīt nevar
    // citādi var nomainīt nosaukumu pēc tam, kad otrs to jau pieprasīja
    private function locked(Book $book)
    {
        if (in_array($book->status, ['Pending', 'UnderReview'])) {
            return response()->json(['message' => 'This book is in a pending swap or under review, so it cannot be changed right now.'], 422);
        }

        return null;
    }

    public function update(Request $request, Book $book)
    {
        if ($book->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if ($error = $this->locked($book)) {
            return $error;
        }

        $request->merge([
            'title' => $this->toPascalCase($request->input('title', '')),
            'author' => $this->toPascalCase($request->input('author', '')),
        ]);

        $userId = $request->user()->id;

        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:255',
                'regex:/[\p{L}\p{N}]/u',
                Rule::unique('books')->where(fn($q) => $q->where('user_id', $userId)->where('author', $request->input('author')))->ignore($book->id)],
            'author' => ['required', 'string', 'min:2', 'max:255',
                'regex:/^[\p{L}\s\'\-\.]+$/u'],
            'genre' => ['required', 'string', 'max:100'],
            'language' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'in:New,Good,Fair,Worn'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'title.unique' => 'You already have a book with this title and author in your library.',
            'title.min' => 'Title must be at least 2 characters.',
            'title.regex' => 'Title must contain at least one letter or number.',
            'author.min' => 'Author name must be at least 2 characters.',
            'author.regex' => 'Author name can only contain letters, spaces, hyphens, apostrophes, and dots.',
        ]);

        $key = $this->resolveKey($request, $data, $book);
        $this->ensureNotOwned($request->user(), $key, $book);

        $book->update([...$data, 'work_key' => $key]);
        WorkKey::adopt($key, $book->title, $book->author);

        return response()->json($book);
    }

    // kurā grupā grāmata iet:
    // izvēlēta no ieteikumiem -> tā atslēga, noņemta sasaiste -> pēc nosaukuma,
    // citādi sasaistīta paliek kā bija, nesasaistīta - pēc nosaukuma
    private function resolveKey(Request $request, array $data, ?Book $book = null): string
    {
        $picked = $request->input('work_key');

        if ($picked !== null && $picked !== '') {
            if (!is_string($picked) || !WorkKey::valid($picked)) {
                throw ValidationException::withMessages(['title' => 'This book link is not valid. Pick the book again.']);
            }
            return $picked;
        }

        if ($request->boolean('unlink')) {
            return WorkKey::plain($data['title'], $data['author']);
        }

        if ($book && WorkKey::isLinked($book)) {
            return $book->work_key;
        }

        return WorkKey::find($data['title'], $data['author']);
    }

    // tā pati grāmata ar citu nosaukumu (1984 / Nineteen Eighty-Four) - otrreiz nevar
    private function ensureNotOwned(User $user, string $key, ?Book $except = null): void
    {
        $owned = $user->books()->where('status', '!=', 'Removed')
            ->where('work_key', $key)
            ->when($except, fn($q) => $q->where('id', '!=', $except->id))
            ->exists();

        if ($owned) {
            throw ValidationException::withMessages([
                'title' => 'You already have a book with this title and author in your library.',
            ]);
        }
    }

    public function destroy(Request $request, Book $book)
    {
        if ($book->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        // ja grāmata pending, nevar dzēst
        if ($book->status === 'Pending') {
            return response()->json(['message' => 'This book is part of a pending swap. Cancel the swap first.'], 422);
        }

        $book->delete();
        return response()->json(['message' => 'Book deleted.']);
    }

    public function uploadCover(Request $request, Book $book)
    {
        if ($book->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if ($error = $this->locked($book)) {
            return $error;
        }

        $request->validate(['cover' => ['required', 'image', 'max:2048']]);

        // dzēšam veco attēlu ja ir
        if ($book->cover_image) {
            Storage::disk('public')->delete($book->cover_image);
        }

        $path = $request->file('cover')->store('covers', 'public');
        $book->update(['cover_image' => $path]);

        return response()->json(['cover_image' => $path]);
    }

    public function removeCover(Request $request, Book $book)
    {
        if ($book->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        if ($error = $this->locked($book)) {
            return $error;
        }

        if ($book->cover_image) {
            Storage::disk('public')->delete($book->cover_image);
            $book->update(['cover_image' => null]);
        }

        return response()->json(['message' => 'Cover removed.']);
    }

    // līdzīgas grāmatas - tāds pats žanrs vai valoda, katra grāmata vienreiz
    public function suggestions(Book $book)
    {
        $repIds = $this->swappableCopies(auth('sanctum')->user())
            ->where(fn($q) => $q->where('books.genre', $book->genre)->orWhere('books.language', $book->language))
            ->where('books.work_key', '!=', $book->work_key)
            ->selectRaw('max(books.id) as rep_id')
            ->groupBy('books.work_key')
            ->inRandomOrder()
            ->limit(6)
            ->pluck('rep_id');

        $similar = Book::with('user:id,name')
            ->withAvg('ratings', 'stars')
            ->withCount('ratings')
            ->whereIn('id', $repIds)
            ->get();

        return response()->json($similar);
    }

    // skaitļi priekš galvenās lapas
    public function stats()
    {
        return response()->json([
            'books' => Book::where('status', 'Available')->count(),
            'users' => User::whereNull('deleted_at')->count(),
        ]);
    }
}
