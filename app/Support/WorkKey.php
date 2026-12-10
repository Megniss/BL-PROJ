<?php

namespace App\Support;

use App\Models\Book;
use App\Models\Wishlist;

// grāmatas grupas atslēga - pēc tās vienādas grāmatas saiet vienā kartītē
// parasti nosaukums|autors, bet var būt arī kopīga vairākiem nosaukumiem (1984 un Nineteen Eighty-Four)
// ol:OL1168083W - sasaistīta ar Open Library darbu
class WorkKey
{
    public static function plain(string $title, string $author): string
    {
        return mb_strtolower($title) . '|' . mb_strtolower($author);
    }

    public static function isCatalog(?string $key): bool
    {
        return (bool) preg_match('/^ol:OL\d+W$/', (string) $key);
    }

    // ja kādam jau ir tāds pats nosaukums + autors, ņem viņa atslēgu,
    // lai ar roku ierakstīta grāmata nonāk tajā pašā kartītē
    public static function find(string $title, string $author): string
    {
        foreach ([Book::class, Wishlist::class] as $model) {
            // sqlite lower() maina tikai a-z, tāpēc arī precīza sakritība (Ēnu...)
            $key = $model::where(fn($q) => $q
                    ->where(fn($w) => $w->where('title', $title)->where('author', $author))
                    ->orWhere(fn($w) => $w->whereRaw('lower(title) = ?', [mb_strtolower($title)])
                        ->whereRaw('lower(author) = ?', [mb_strtolower($author)])))
                ->whereNotNull('work_key')
                ->selectRaw('work_key, count(*) as cnt')
                ->groupBy('work_key')
                ->orderByDesc('cnt')
                ->value('work_key');

            if ($key) {
                return $key;
            }
        }

        return self::plain($title, $author);
    }

    // atslēga, ko var atsūtīt no formas - katalogs vai kāda jau esoša grupa
    public static function valid(?string $key): bool
    {
        if (!$key) {
            return false;
        }

        return self::isCatalog($key)
            || Book::where('work_key', $key)->exists()
            || Wishlist::where('work_key', $key)->exists();
    }

    // kāds sasaistīja ar katalogu - tie paši nosaukumi pārējiem pāriet tajā pašā grupā
    public static function adopt(string $key, string $title, string $author): void
    {
        $plain = self::plain($title, $author);
        if ($key === $plain) {
            return;
        }

        Book::where('work_key', $plain)->update(['work_key' => $key]);
        Wishlist::where('work_key', $plain)->update(['work_key' => $key]);
    }

    // vai atslēga iestatīta ar nolūku (katalogs vai apvienota), nevis vienkārši no nosaukuma
    public static function isLinked($model): bool
    {
        $title = $model->getOriginal('title') ?? $model->title;
        $author = $model->getOriginal('author') ?? $model->author;

        return $model->work_key && $model->work_key !== self::plain($title, $author);
    }

    // modeļiem - ja atslēga nav dota tieši, aprēķina no nosaukuma un autora
    // sasaistītu atslēgu nemaina, arī ja nosaukumu izlabo
    public static function fill($model): void
    {
        if ($model->isDirty('work_key')) {
            return;
        }

        $renamed = $model->isDirty('title') || $model->isDirty('author');

        if (!$model->work_key || ($renamed && !self::isLinked($model))) {
            $model->work_key = self::find($model->title, $model->author);
        }
    }
}
