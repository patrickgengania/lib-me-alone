<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\GoogleBooks;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EbookController extends Controller
{
    public function index(Request $request, GoogleBooks $google): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'mode' => ['nullable', Rule::in(['free', 'all'])],
            'page' => ['nullable', 'integer', 'between:1,50'],
            'shelf' => ['nullable', Rule::in(['trending', 'kids', 'bestsellers', 'classics'])],
        ]);
        $query = $filters['q'] ?? '';
        $mode = $filters['mode'] ?? 'free';
        $page = (int) ($filters['page'] ?? 1);
        $shelf = $filters['shelf'] ?? ($query === '' ? 'trending' : 'bestsellers');
        $curated = in_array($shelf, ['trending', 'kids'], true);
        $key = (string) config('services.google_books.key');
        $normalized = strtoupper(preg_replace('/[\s-]+/', '', preg_replace('/^isbn:\s*/i', '', $query)));
        $isbn = preg_match('/^(?:[0-9]{9}[0-9X]|[0-9]{13})$/D', $normalized) ? $normalized : null;
        $result = ! $curated && $key && $query !== '' ? $google->search($key, $isbn ? 'isbn:'.$isbn : $query, $mode, $page) : null;
        $notice = null;

        if ($curated) {
            $result = ['items' => $this->gutenberg($shelf, $query), 'hasMore' => false];
            $page = 1;
            $mode = 'free';
        }

        if ($result === null) {
            $bestsellers = collect(config('ebooks.bestsellers.books'))->map(function (array $row, int $index) {
                [$isbn, $title, $author, $publisher, $year] = $row;

                return [
                    'id' => 'ISBN:'.$isbn,
                    'isbn' => $isbn,
                    'title' => $title,
                    'author' => $author,
                    'publisher' => $publisher,
                    'publication_year' => $year,
                    'rank' => $index + 1,
                ];
            });
            $classics = collect(config('ebooks.featured'))->map(
                fn ($row) => array_combine(['id', 'title', 'author', 'publisher', 'publication_year'], $row)
            );

            if ($isbn) {
                $book = Book::where('status', 'active')->where('isbn', $isbn)->first(['title', 'author', 'publisher', 'publication_year', 'isbn', 'cover_image']);
                $items = [$bestsellers->firstWhere('isbn', $isbn) ?? [
                    'id' => 'ISBN:'.$isbn,
                    'isbn' => $isbn,
                    'title' => $book?->title ?? 'ISBN '.$isbn,
                    'author' => $book?->author,
                    'publisher' => $book?->publisher,
                    'publication_year' => $book?->publication_year,
                    'cover_url' => $book?->cover_url,
                ]];
            } else {
                if ($query === '') {
                    $items = ($shelf === 'classics' ? $classics : $bestsellers)->all();
                } else {
                    $items = $bestsellers->concat($classics)
                        ->filter(fn ($edition) => Str::contains($edition['title'].' '.$edition['author'], $query, ignoreCase: true))
                        ->values()->all();
                    $notice = $key
                        ? 'Google Books search is temporarily unavailable. Showing matches from Bestsellers and Classics.'
                        : 'Showing matches from Bestsellers and Classics. Exact ISBN lookup is also available.';
                }
            }

            $result = ['items' => $items, 'hasMore' => false];
            $page = 1;
        }

        $chart = $query === '' ? match ($shelf) {
            'trending' => config('ebooks.gutenberg.chart'),
            'bestsellers' => Arr::except(config('ebooks.bestsellers'), ['books']),
            default => null,
        } : null;

        return Inertia::render('Ebooks', [
            'books' => $result['items'],
            'hasMore' => $result['hasMore'],
            'filters' => compact('query', 'mode', 'page', 'shelf'),
            'chart' => $chart,
            'notice' => $notice,
            'canSearchGoogle' => ! $curated && $key !== '',
            'curatedShelf' => $curated,
        ]);
    }

    private function gutenberg(string $shelf, string $query): array
    {
        $catalog = config('ebooks.gutenberg');

        return collect($catalog[$shelf])->map(function (int $id, int $index) use ($catalog, $shelf): array {
            [$title, $author, $description] = $catalog['books'][$id];
            $url = 'https://www.gutenberg.org/ebooks/'.$id;

            return [
                'id' => 'gutenberg:'.$id, 'title' => $title, 'author' => $author, 'description' => $description,
                'provider' => 'Project Gutenberg', 'rank' => $shelf === 'trending' ? $index + 1 : null,
                'access' => ['state' => 'full', 'reader' => $url.'.html.images', 'details' => $url],
            ];
        })->filter(fn (array $book) => $query === '' || Str::contains($book['title'].' '.$book['author'], $query, ignoreCase: true))
            ->values()->all();
    }
}
