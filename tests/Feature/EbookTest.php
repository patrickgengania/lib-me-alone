<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EbookTest extends TestCase
{
    use RefreshDatabase;

    public function test_featured_editions_and_isbn_lookup_work_without_a_search_key(): void
    {
        config(['services.google_books.key' => null]);
        Http::preventStrayRequests();

        $this->get('/ebooks?shelf=bestsellers')->assertInertia(fn (Assert $page) => $page
            ->component('Ebooks')->has('books', 10)->where('chart.date', 'December 8, 2026')
            ->where('books.0.title', 'Sunrise on the Reaping')->where('books.0.rank', 1)
            ->where('books.9.title', 'Chain Reaction')->where('books.9.rank', 10));

        $this->get('/ebooks?shelf=classics')->assertInertia(fn (Assert $page) => $page
            ->component('Ebooks')->has('books', 8)->where('books.0.id', '6lgVAAAAYAAJ'));

        $this->get('/ebooks?q=9781250899569')->assertInertia(fn (Assert $page) => $page
            ->has('books', 1)->where('books.0.id', 'ISBN:9781250899569')->where('books.0.title', 'The Wedding People'));

        $this->get('/ebooks?q=978-0-14-143951-8')->assertInertia(fn (Assert $page) => $page
            ->has('books', 1)->where('books.0.id', 'ISBN:9780141439518'));

        $this->get('/ebooks?q=Dracula')->assertInertia(fn (Assert $page) => $page
            ->has('books', 1)->where('books.0.title', 'Dracula')->whereType('notice', 'string'));
    }

    public function test_trending_and_kids_shelves_offer_free_full_books_and_search_without_google(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::preventStrayRequests();

        $this->get('/ebooks')->assertInertia(fn (Assert $page) => $page
            ->component('Ebooks')->where('filters.shelf', 'trending')->where('canSearchGoogle', false)
            ->has('books', 10)->where('chart.date', 'Week ending December 16, 2026')
            ->where('books.0.title', 'Pride and Prejudice')->where('books.0.provider', 'Project Gutenberg')
            ->where('books.0.rank', 1)->where('books.0.access.state', 'full')
            ->where('books.0.access.reader', 'https://www.gutenberg.org/ebooks/1342.html.images'));

        $this->get('/ebooks?shelf=kids')->assertInertia(fn (Assert $page) => $page
            ->has('books', 6)->where('chart', null)->where('books.0.title', 'The Tale of Peter Rabbit')
            ->where('books.0.access.reader', 'https://www.gutenberg.org/ebooks/14838.html.images'));

        $this->get('/ebooks?shelf=kids&q=Baum&mode=all&page=2')->assertInertia(fn (Assert $page) => $page
            ->where('filters.mode', 'free')->where('filters.page', 1)->has('books', 1)
            ->where('books.0.title', 'The Wonderful Wizard of Oz')->where('books.0.access.state', 'full'));
        $this->get('/ebooks?shelf=kids&q=Dracula')->assertInertia(fn (Assert $page) => $page->has('books', 0));
    }

    public function test_google_search_uses_its_key_on_the_server_and_labels_reading_access(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::response([
            'totalItems' => 2,
            'items' => [
                [
                    'id' => 'fullEdition',
                    'volumeInfo' => ['title' => 'A verified edition', 'description' => '<p>Edition description</p>'],
                    'accessInfo' => ['viewability' => 'ALL_PAGES', 'webReaderLink' => 'http://books.google.com/books?id=fullEdition'],
                ],
                [
                    'id' => 'previewEdition',
                    'volumeInfo' => ['title' => 'A second edition', 'previewLink' => 'https://books.google.com/books?id=previewEdition'],
                    'accessInfo' => ['viewability' => 'PARTIAL'],
                ],
            ],
        ])]);

        $response = $this->get('/ebooks?q=A+verified+edition&mode=all');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('books.0.access.state', 'full')->where('books.0.access.reader', 'https://books.google.com/books?id=fullEdition')
            ->where('books.0.description', 'Edition description')->where('books.1.access.state', 'preview'));
        $response->assertDontSee('test-key');
        Http::assertSent(fn (Request $request) => $request['key'] === 'test-key' && $request['filter'] === 'ebooks');
    }

    public function test_search_quota_failure_falls_back_to_featured_matches(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::response([], 429)]);

        $this->get('/ebooks?q=Dracula')->assertInertia(fn (Assert $page) => $page
            ->has('books', 1)->where('books.0.id', '7NRDAQAAMAAJ')->whereType('notice', 'string'));
    }
}
