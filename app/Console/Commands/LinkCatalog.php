<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\Wishlist;
use App\Support\OpenLibrary;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

// esošajām grāmatām meklē Open Library darbu un sasaista
// tikai droši gadījumi - nosaukums un autors sakrīt, citādi atstāj kā ir
class LinkCatalog extends Command
{
    protected $signature = 'books:link-catalog
        {--dry-run : tikai parāda, ko sasaistītu}
        {--delay=1 : sekundes starp pieprasījumiem}';

    protected $description = 'Sasaista esošās grāmatas ar Open Library, lai vienādas grāmatas būtu vienā kartītē';

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $delay = (float) $this->option('delay');

        $groups = $this->unlinkedGroups();
        if ($groups->isEmpty()) {
            $this->info('Visas grāmatas jau sasaistītas.');
            return self::SUCCESS;
        }

        $linked = [];
        $skipped = [];

        foreach ($groups as $i => $g) {
            if ($i > 0 && $delay > 0) {
                usleep((int) ($delay * 1_000_000));
            }

            $match = $this->match($g['title'], $g['author']);
            if (!$match) {
                $skipped[] = [$g['title'], $g['author']];
                continue;
            }

            $linked[] = [$g['title'], $g['author'], $match['title'] . ' - ' . $match['author'], $match['work_key']];

            if (!$dry) {
                Book::where('work_key', $g['key'])->update(['work_key' => $match['work_key']]);
                Wishlist::where('work_key', $g['key'])->update(['work_key' => $match['work_key']]);
            }
        }

        if ($linked) {
            $this->info(($dry ? 'Sasaistītu' : 'Sasaistītas') . ': ' . count($linked));
            $this->table(['Nosaukums', 'Autors', 'Open Library', 'ID'], $linked);
        }

        if ($skipped) {
            $this->warn('Neatrada drošu atbilstību: ' . count($skipped) . ' (tās var apvienot admin panelī)');
            $this->table(['Nosaukums', 'Autors'], $skipped);
        }

        return self::SUCCESS;
    }

    // katra nesasaistītā grupa vienreiz - no grāmatām un vēlmju sarakstiem
    private function unlinkedGroups()
    {
        $rows = collect([Book::class, Wishlist::class])
            ->flatMap(fn($model) => $model::where('work_key', 'not like', 'ol:%')
                ->get(['title', 'author', 'work_key']));

        return $rows->unique('work_key')
            ->map(fn($r) => ['key' => $r->work_key, 'title' => $r->title, 'author' => $r->author])
            ->values();
    }

    private function match(string $title, string $author): ?array
    {
        $query = $this->spaced($title) . ' ' . $this->spaced($author);

        foreach (OpenLibrary::search($query) as $doc) {
            $sameTitle = $this->same($doc['title'], $title)
                || $this->same(Str::before($doc['title'], ':'), $title);
            $sameAuthor = collect($doc['authors'])->contains(fn($a) => $this->same($a, $author));

            if ($sameTitle && $sameAuthor) {
                return $doc;
            }
        }

        return null;
    }

    // saglabātie nosaukumi ir bez atstarpēm (NineteenEighty-Four) - meklēšanai atdala vārdus
    private function spaced(string $value): string
    {
        return preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', $value);
    }

    // salīdzina bez atstarpēm, pieturzīmēm un garumzīmēm
    private function same(string $a, string $b): bool
    {
        $clean = fn($s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));

        return $clean($a) !== '' && $clean($a) === $clean($b);
    }
}
