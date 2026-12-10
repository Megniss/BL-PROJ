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

    // pirmie burti lieli, atstarpes ārā - lai vienādas grāmatas sakrīt
    // vārdu ar jauktiem burtiem (JkRowling, McDonald) atstāj, citādi saglabājot otrreiz sabojātos
    public static function pascal(?string $value): string
    {
        $words = preg_split('/\s+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);

        return implode('', array_map(function ($w) {
            if ($w !== mb_strtolower($w) && $w !== mb_strtoupper($w)) {
                return $w;
            }
            $w = mb_strtolower($w);
            return mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
        }, $words));
    }

    // vienādi noteikumi lietotājam un adminam
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:255', 'regex:/[\p{L}\p{N}]/u'],
            'author' => ['required', 'string', 'min:2', 'max:255', 'regex:/^[\p{L}\s\'\-\.]+$/u'],
            'genre' => ['required', 'string', 'max:100'],
            'language' => ['required', 'string', 'max:100'],
            'condition' => ['required', 'in:New,Good,Fair,Worn'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function messages(): array
    {
        return [
            'title.unique' => 'You already have a book with this title and author in your library.',
            'title.min' => 'Title must be at least 2 characters.',
            'title.regex' => 'Title must contain at least one letter or number.',
            'author.min' => 'Author name must be at least 2 characters.',
            'author.regex' => 'Author name can only contain letters, spaces, hyphens, apostrophes, and dots.',
        ];
    }

    // vai lietotājam jau ir šī grāmata (arī ar citu nosaukumu tajā pašā grupā)
    public static function ownerHas(int $userId, string $key, ?int $exceptId = null): bool
    {
        return self::where('user_id', $userId)
            ->where('status', '!=', 'Removed')
            ->where('work_key', $key)
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))
            ->exists();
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
