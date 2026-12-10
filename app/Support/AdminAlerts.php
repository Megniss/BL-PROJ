<?php

namespace App\Support;

use App\Models\AdminAlert;
use App\Models\Block;
use App\Models\Book;
use App\Models\Rating;
use App\Models\SwapRequest;
use App\Models\User;

// ziņojumi adminam: kas jāpārbauda vai jāsalabo
// statuss: open (jāskatās), resolved (atrisināts), dismissed (ignorēts - par to vairs neziņo)
class AdminAlerts
{
    public const STALE_DAYS = 7;        // apmaiņa gaida atbildi (tāpat kā apmaiņu cilnē)
    public const BLOCKED_BY = 3;        // tik daudz citu bloķējuši
    public const LOW_RATINGS = 2;       // tik daudz 1★ par atdotajām grāmatām
    public const SPAM_BOOKS = 10;       // tik daudz grāmatu stundas laikā

    // izveido vai atjauno ziņojumu
    // $repeat - notikums atkārtojās (count + 1), citādi tikai atjauno datus
    public static function raise(string $type, string $key, array $data, bool $repeat = true): void
    {
        $alert = AdminAlert::firstOrNew(['key' => $key]);

        // ignorētais paliek ignorēts, tikai svaigi dati
        if ($alert->exists && $alert->status === 'dismissed') {
            $alert->update(['data' => $data]);
            return;
        }

        $fresh = !$alert->exists || $alert->status === 'resolved';
        if (!$fresh && !$repeat) {
            $alert->update(['data' => $data]);
            return;
        }

        $alert->fill([
            'type' => $type,
            'data' => $data,
            'status' => 'open',
            'count' => $fresh ? 1 : $alert->count + 1,
            'resolved_by' => $fresh ? null : $alert->resolved_by,
            'resolved_at' => $fresh ? null : $alert->resolved_at,
            'last_at' => now(),
        ])->save();
    }

    // problēma pazuda pati (apvienoja, apmaiņa vairs negaida)
    public static function settle(string $key): void
    {
        AdminAlert::where('key', $key)->where('status', 'open')
            ->update(['status' => 'resolved', 'resolved_by' => null, 'resolved_at' => now()]);
    }

    // --- dublikāti ---

    // vienāds nosaukums, bet dažādas grupas (piem. cits autora rakstījums) - varbūt jāapvieno
    public static function checkTitle(string $title): void
    {
        $key = 'duplicate:' . mb_strtolower($title);

        $groups = Book::where('status', '!=', 'Removed')
            ->where(fn($q) => $q->where('title', $title)->orWhereRaw('lower(title) = ?', [mb_strtolower($title)]))
            ->selectRaw('work_key, min(id) as book_id, min(title) as title, min(author) as author, count(*) as copies')
            ->groupBy('work_key')
            ->orderByDesc('copies')
            ->get();

        if ($groups->count() < 2) {
            self::settle($key);
            return;
        }

        self::raise('duplicate_book', $key, [
            'title' => $title,
            'groups' => $groups->map(fn($g) => [
                'work_key' => $g->work_key,
                'book_id' => (int) $g->book_id,
                'title' => $g->title,
                'author' => $g->author,
                'copies' => (int) $g->copies,
            ])->all(),
        ], false);
    }

    // --- iestrēgušas apmaiņas ---

    public static function checkStaleSwaps(): void
    {
        $stale = SwapRequest::where('status', 'pending')
            ->where('created_at', '<=', now()->subDays(self::STALE_DAYS))
            ->with(['requester:id,name', 'owner:id,name', 'wantedBook:id,title', 'offeredBook:id,title'])
            ->get();

        foreach ($stale as $swap) {
            self::raise('stale_swap', 'stale:' . $swap->id, [
                'swap_id' => $swap->id,
                'requester' => $swap->requester?->name,
                'owner' => $swap->owner?->name,
                'wanted' => $swap->wantedBook?->title,
                'offered' => $swap->offeredBook?->title,
                'days' => (int) $swap->created_at->diffInDays(now()),
            ], false);
        }

        // vairs negaida - atrisinājās pats
        AdminAlert::where('type', 'stale_swap')->where('status', 'open')->get()
            ->reject(fn($a) => $stale->contains('id', $a->data['swap_id'] ?? null))
            ->each(fn($a) => self::settle($a->key));
    }

    // --- drošība ---

    public static function loginLocked(User $user): void
    {
        self::raise('login_locked', 'locked:' . $user->id, self::who($user));
    }

    public static function adminPasswordFailed(User $admin): void
    {
        self::raise('admin_password_failed', 'adminpw:' . $admin->id, self::who($admin));
    }

    // --- aizdomīgi lietotāji ---

    public static function checkBlocked(User $user): void
    {
        $count = Block::where('blocked_id', $user->id)->count();

        if ($count >= self::BLOCKED_BY) {
            self::raise('blocked_by_many', 'blocked:' . $user->id, [...self::who($user), 'n' => $count], false);
        }
    }

    // 1★ par grāmatu, ko šis lietotājs atdeva apmaiņā
    public static function checkRating(Rating $rating): void
    {
        if ($rating->stars > 1) {
            return;
        }

        $swap = $rating->swapRequest;
        $giverId = $rating->rater_id === $swap->requester_id ? $swap->owner_id : $swap->requester_id;
        $giver = User::find($giverId);
        if (!$giver) {
            return;
        }

        $count = Rating::where('stars', '<=', 1)
            ->where('rater_id', '!=', $giverId)
            ->whereHas('swapRequest', fn($q) => $q->where('requester_id', $giverId)->orWhere('owner_id', $giverId))
            ->count();

        if ($count >= self::LOW_RATINGS) {
            self::raise('low_ratings', 'ratings:' . $giverId, [...self::who($giver), 'n' => $count], false);
        }
    }

    public static function checkSpam(User $user): void
    {
        $count = $user->books()->where('created_at', '>=', now()->subHour())->count();

        if ($count >= self::SPAM_BOOKS) {
            self::raise('book_spam', 'spam:' . $user->id, [...self::who($user), 'n' => $count], false);
        }
    }

    private static function who(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email];
    }
}
