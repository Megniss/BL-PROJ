<?php

namespace App\Models;

use App\Support\WorkKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// viena grāmata lietotāja vēlmju sarakstā
class Wishlist extends Model
{
    protected $fillable = ['user_id', 'title', 'author', 'notified_at', 'work_key'];

    protected static function booted(): void
    {
        static::saving(fn(Wishlist $wish) => WorkKey::fill($wish));
    }

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
