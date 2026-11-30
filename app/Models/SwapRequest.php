<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['requester_id', 'owner_id', 'offered_book_id', 'wanted_book_id', 'open_offer', 'status', 'closed_by', 'closed_at', 'requester_dismissed', 'owner_dismissed'])]
class SwapRequest extends Model
{
    protected $casts = ['closed_at' => 'datetime', 'open_offer' => 'boolean'];

    protected $appends = ['stage'];

    // kura solī gaidošs pieprasījums ir, frontam lai zin kādas pogas rādīt
    // answer - īpašnieks pieņem/noraida (parastā apmaiņa)
    // pick - īpašnieks izvēlas grāmatu no pieprasītāja bibliotēkas
    // confirm - pieprasītājs apstiprina vai noraida īpašnieka izvēli
    public function getStageAttribute(): ?string
    {
        if ($this->status !== 'pending') {
            return null;
        }
        if (!$this->open_offer) {
            return 'answer';
        }
        return $this->offered_book_id ? 'confirm' : 'pick';
    }

    // ko ierakstīt kad apmaiņu pieņem vai noraida, piem. update(['status' => 'declined', ...SwapRequest::closedBy('owner')])
    public static function closedBy(string $who): array
    {
        return ['closed_by' => $who, 'closed_at' => now()];
    }

    // apmaina grāmatas un aizver citus pieprasījumus uz tām pašām grāmatām
    // to pašu lieto lietotājs un admins, tāpēc šeit
    public function complete(string $closedBy): void
    {
        DB::transaction(function () use ($closedBy) {
            $ids = [$this->offered_book_id, $this->wanted_book_id];

            Book::where('id', $this->offered_book_id)->update(['user_id' => $this->owner_id, 'status' => 'Available']);
            Book::where('id', $this->wanted_book_id)->update(['user_id' => $this->requester_id, 'status' => 'Available']);
            $this->update(['status' => 'accepted', ...self::closedBy($closedBy)]);

            $conflicting = self::where('id', '!=', $this->id)
                ->where('status', 'pending')
                ->where(fn($q) => $q->whereIn('offered_book_id', $ids)->orWhereIn('wanted_book_id', $ids))
                ->get(['id', 'offered_book_id', 'wanted_book_id']);

            if ($conflicting->isEmpty()) {
                return;
            }

            $bookIdsToFree = $conflicting
                ->flatMap(fn($s) => [$s->offered_book_id, $s->wanted_book_id])
                ->filter()->unique()->diff($ids)->values();

            self::whereIn('id', $conflicting->pluck('id'))->update(['status' => 'declined', ...self::closedBy('system')]);
            if ($bookIdsToFree->isNotEmpty()) {
                Book::whereIn('id', $bookIdsToFree)->update(['status' => 'Available']);
            }
        });
    }

    // atbrīvo abas grāmatas (offered var būt null, ja vēl nav izvēlēta)
    public function release(string $closedBy, array $extra = []): void
    {
        DB::transaction(function () use ($closedBy, $extra) {
            Book::whereIn('id', array_filter([$this->offered_book_id, $this->wanted_book_id]))->update(['status' => 'Available']);
            $this->update(['status' => 'declined', ...self::closedBy($closedBy), ...$extra]);
        });
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function offeredBook(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'offered_book_id');
    }

    public function wantedBook(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'wanted_book_id');
    }
}
