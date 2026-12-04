<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Open Library katalogs - viens "work" ID visiem izdevumiem un tulkojumiem
// (1984 un Nineteen Eighty-Four abi ir OL1168083W)
class OpenLibrary
{
    public const LIMIT = 5;

    public static function search(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $cacheKey = 'openlibrary:' . md5(mb_strtolower($q));
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout(3)
                ->withHeaders(['User-Agent' => 'BookLoop/1.0'])
                ->get('https://openlibrary.org/search.json', [
                    'q' => $q,
                    'fields' => 'key,title,author_name,first_publish_year',
                    'limit' => self::LIMIT,
                ]);
        } catch (\Exception $e) {
            // katalogs nav pieejams - iztiek ar mūsu pašu grāmatām
            return [];
        }

        if (!$response->ok()) {
            return [];
        }

        $results = collect($response->json('docs', []))
            ->filter(fn($d) => !empty($d['title']) && !empty($d['author_name'][0]) && preg_match('#^/works/(OL\d+W)$#', $d['key'] ?? ''))
            ->map(fn($d) => [
                'title' => $d['title'],
                'author' => $d['author_name'][0],
                'authors' => array_values(array_unique($d['author_name'])),
                'year' => $d['first_publish_year'] ?? null,
                'work_key' => 'ol:' . basename($d['key']),
            ])
            ->values()
            ->all();

        Cache::put($cacheKey, $results, now()->addDay());

        return $results;
    }
}
