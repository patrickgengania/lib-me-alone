<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleBooks
{
    public const PAGE_SIZE = 16;

    public function search(string $key, string $query, string $mode, int $page): ?array
    {
        $cacheKey = 'google-books:'.hash('sha256', implode('|', [$key, $query, $mode, $page]));

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($key, $query, $mode, $page) {
            $params = [
                'key' => $key,
                'q' => $query,
                'printType' => 'books',
                'startIndex' => ($page - 1) * self::PAGE_SIZE,
                'maxResults' => self::PAGE_SIZE,
                'fields' => 'totalItems,items(id,volumeInfo(title,authors,publisher,publishedDate,pageCount,description,imageLinks,industryIdentifiers,infoLink,previewLink),accessInfo(country,viewability,webReaderLink))',
            ];

            if (! str_starts_with($query, 'isbn:')) {
                $params['filter'] = $mode === 'free' ? 'free-ebooks' : 'ebooks';
            }

            try {
                $response = Http::connectTimeout(2)->timeout(6)->acceptJson()
                    ->get('https://www.googleapis.com/books/v1/volumes', $params);
            } catch (ConnectionException) {
                return null;
            }

            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || ! isset($data['totalItems'])) {
                return null;
            }

            return [
                'items' => collect($data['items'] ?? [])->map($this->normalize(...))->filter()->unique('id')->values()->all(),
                'hasMore' => count($data['items'] ?? []) === self::PAGE_SIZE
                    && (int) $data['totalItems'] > $page * self::PAGE_SIZE,
            ];
        });
    }

    private function normalize(array $volume): ?array
    {
        $id = $volume['id'] ?? '';
        $info = $volume['volumeInfo'] ?? [];
        if (! preg_match('/^[A-Za-z0-9_-]+$/D', $id) || empty($info['title'])) {
            return null;
        }

        $access = $volume['accessInfo'] ?? [];
        $state = match ($access['viewability'] ?? '') {
            'ALL_PAGES' => 'full',
            'PARTIAL' => 'preview',
            default => 'none',
        };
        $details = $this->googleUrl($info['infoLink'] ?? null) ?? 'https://books.google.com/books?id='.$id;
        $reader = match ($state) {
            'full' => $this->googleUrl($access['webReaderLink'] ?? null) ?? $this->googleUrl($info['previewLink'] ?? null),
            'preview' => $this->googleUrl($info['previewLink'] ?? null),
            default => null,
        };
        $identifiers = collect($info['industryIdentifiers'] ?? [])->pluck('identifier', 'type');

        return [
            'id' => $id,
            'title' => $info['title'],
            'author' => implode(', ', $info['authors'] ?? []),
            'publisher' => $info['publisher'] ?? null,
            'publication_year' => Str::substr($info['publishedDate'] ?? '', 0, 4),
            'pages' => $info['pageCount'] ?? null,
            'isbn' => $identifiers->get('ISBN_13') ?? $identifiers->get('ISBN_10'),
            'description' => Str::limit(strip_tags(html_entity_decode($info['description'] ?? '')), 1200),
            'cover_url' => $this->googleUrl($info['imageLinks']['thumbnail'] ?? $info['imageLinks']['smallThumbnail'] ?? null),
            'access' => ['state' => $reader ? $state : 'none', 'reader' => $reader, 'details' => $details, 'country' => $access['country'] ?? null],
        ];
    }

    private function googleUrl(?string $value): ?string
    {
        if (! $value || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($value);
        $host = strtolower($parts['host'] ?? '');

        if (! in_array($host, ['books.google.com', 'play.google.com', 'books.googleusercontent.com', 'lh3.googleusercontent.com'], true)
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        return Str::startsWith($value, 'http:') ? 'https:'.substr($value, 5) : $value;
    }
}
