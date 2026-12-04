<?php

namespace App\Models;

use App\Support\WorkKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'title', 'author', 'genre', 'language', 'condition', 'status', 'description', 'cover_image', 'work_key'])]
class Book extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(fn(Book $book) => WorkKey::fill($book));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }
}
