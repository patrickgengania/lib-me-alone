<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookRequest;
use App\Http\Requests\LibraryRequest;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\ReadingEntry;
use App\Services\BookInventory;
use App\Services\Circulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function library(LibraryRequest $request): Response
    {
        return $this->listing($request, $request->user()?->role === 'admin');
    }

    public function index(LibraryRequest $request): Response
    {
        return $this->listing($request, true);
    }

    public function browse(LibraryRequest $request): Response
    {
        return $this->listing($request, false);
    }

    public function create(): Response
    {
        return Inertia::render('BookForm', ['categories' => $this->categories()]);
    }

    public function store(BookRequest $request, BookInventory $inventory): RedirectResponse
    {
        $inventory->save($request->validated());

        return redirect()->route('admin.books.index')->with('success', 'Book added to the collection.');
    }

    public function show(Book $book): Response
    {
        return Inertia::render('BookDetails', ['book' => $book->load('category'), 'admin' => true]);
    }

    public function details(Request $request, Book $book): Response
    {
        abort_unless($book->status === 'active', 404);

        return Inertia::render('BookDetails', [
            'book' => $book->load('category'),
            'openLoan' => $book->borrowings()->where('user_id', $request->user()->id)->whereIn('status', Borrowing::OPEN)->exists(),
        ]);
    }

    public function edit(Book $book): Response
    {
        return Inertia::render('BookForm', ['book' => $book, 'categories' => $this->categories()]);
    }

    public function update(BookRequest $request, Book $book, BookInventory $inventory): RedirectResponse
    {
        $inventory->save($request->validated(), $book);

        return redirect()->route('admin.books.show', $book)->with('success', 'Book updated.');
    }

    public function destroy(Book $book, BookInventory $inventory): RedirectResponse
    {
        $inventory->remove($book);

        return redirect()->route('admin.books.index')->with('success', 'Book removed from the collection.');
    }

    private function listing(LibraryRequest $request, bool $admin): Response
    {
        $filters = $request->validated();
        $viewer = $request->user()?->id;
        $query = Book::with('category:id,name')->search($filters['q'] ?? '');
        if ($viewer !== null) {
            $query->with([
                'readingEntries' => fn ($entries) => $entries->where('user_id', $viewer)
                    ->select('book_id', 'status', 'rating', 'started_on', 'finished_on', 'review'),
                'borrowings' => fn ($loans) => $loans->select('id', 'book_id', 'user_id', 'status', 'borrowed_date', 'due_date')
                    ->when($admin, fn ($loans) => $loans->with('user:id,name')->where('status', 'borrowed'))
                    ->when(! $admin, fn ($loans) => $loans->where('user_id', $viewer)->whereIn('status', Borrowing::OPEN))
                    ->latest('id'),
            ]);
        } elseif (isset(ReadingEntry::STATUSES[$filters['show'] ?? null])) {
            unset($filters['show']);
        }
        $query->when(! $admin, fn ($books) => $books->where('status', 'active'))
            ->when($filters['category'] ?? null, fn ($books, $category) => $books->where('category_id', $category))
            ->when($filters['format'] ?? null, fn ($books, $format) => $books->where('format', $format));

        if ($admin && in_array($filters['status'] ?? null, ['active', 'inactive'])) {
            $query->where('status', $filters['status']);
        }

        $show = $filters['show'] ?? null;
        if ($show === 'checked_out') {
            $query->whereHas('borrowings', fn ($loans) => $loans->where('status', 'borrowed')
                ->when($viewer !== null && ! $admin, fn ($loans) => $loans->where('user_id', $viewer)));
        } elseif ($show === 'available') {
            $query->where('status', 'active')->where('available_quantity', '>', 0);
        } elseif ($show === 'unavailable') {
            $query->where(fn ($books) => $books->where('status', 'inactive')->orWhere('available_quantity', 0));
        } elseif (isset(ReadingEntry::STATUSES[$show])) {
            $query->whereHas('readingEntries', fn ($entries) => $entries->where('user_id', $viewer)->where('status', $show));
        }

        if ($stars = $filters['stars'] ?? null) {
            $query->where(function ($books) use ($viewer, $stars) {
                $books->whereHas('readingEntries', fn ($entries) => $entries->where('user_id', $viewer)->where('rating', $stars))
                    ->orWhere(function ($books) use ($viewer, $stars) {
                        $books->where('catalog_rating', $stars)
                            ->whereDoesntHave('readingEntries', fn ($entries) => $entries->where('user_id', $viewer)->whereNotNull('rating'));
                    });
            });
        }

        match ($filters['availability'] ?? null) {
            'available' => $query->where('available_quantity', '>', 0),
            'unavailable' => $query->where('available_quantity', 0),
            default => null,
        };

        match ($filters['sort'] ?? ($admin && ! $request->routeIs('library') ? 'newest' : 'title')) {
            'author' => $query->orderBy('author')->orderBy('title'),
            'title' => $query->orderBy('title'),
            'oldest' => $query->oldest(),
            default => $query->latest(),
        };

        $books = $query->orderByDesc('id')->paginate(32)->withQueryString();
        if ($admin) {
            $books->through(fn (Book $book) => $book->makeVisible('librarian_notes'));
        } elseif ($viewer === null) {
            $books->through(fn (Book $book) => $book->makeHidden(['acquisition_source', 'acquisition_price']));
        }

        return Inertia::render('Books', [
            'admin' => $admin,
            'books' => $books,
            'categories' => $this->categories(),
            'filters' => (object) $filters,
            'catalogUrl' => $request->url(),
            'formats' => Book::FORMATS,
            'readingStatuses' => ReadingEntry::STATUSES,
            'year' => Circulation::date()->year,
        ]);
    }

    private function categories()
    {
        return Category::orderBy('name')->get(['id', 'name']);
    }
}
