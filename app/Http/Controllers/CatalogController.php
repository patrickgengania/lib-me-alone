<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookRequest;
use App\Http\Requests\LibraryRequest;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\ReadingEntry;
use App\Services\BookInventory;
use App\Services\Circulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function show(Request $request, Book $book): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:160']]);
        $copies = $book->copies()->orderBy('id');
        if (($search = $filters['q'] ?? '') !== '') {
            $copies->where(fn ($query) => $query->where('barcode', 'like', "%{$search}%")
                ->orWhere('shelf_location', 'like', "%{$search}%"));
        }

        return Inertia::render('BookDetails', [
            'book' => $book->load('category'),
            'admin' => true,
            'saved' => DB::table('member_books')->where('user_id', $request->user()->id)->where('book_id', $book->id)
                ->first(['favorite', 'reading_list']),
            'copies' => $copies->paginate(15)->withQueryString(),
            'copyFilters' => (object) array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'copyDispositions' => BookCopy::DISPOSITIONS,
            'staffHolds' => $book->holds()->with('user:id,name', 'copy:id,barcode')->orderBy('id')->paginate(10, ['*'], 'holds_page')->withQueryString(),
        ]);
    }

    public function details(Request $request, Book $book): Response
    {
        abort_unless($book->status === 'active', 404);

        $member = $request->user()->id;
        $hold = $book->holds()->where('user_id', $member)->first();
        $loanStatuses = $book->borrowings()->where('user_id', $member)->whereIn('status', Borrowing::OPEN)->pluck('status');

        return Inertia::render('BookDetails', [
            'book' => $book->load('category'),
            'saved' => DB::table('member_books')->where('user_id', $member)->where('book_id', $book->id)->first(),
            'hold' => $hold?->pickupDetails(),
            'openLoan' => $loanStatuses->isNotEmpty(),
            'onLoan' => $loanStatuses->contains('borrowed'),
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
            $query->withReadingLists($viewer)->with([
                'readingEntries' => fn ($entries) => $entries->where('user_id', $viewer)
                    ->select('book_id', 'status', 'rating', 'started_on', 'finished_on', 'review'),
                'borrowings' => fn ($loans) => $loans->select('id', 'book_id', 'user_id', 'status', 'borrowed_date', 'due_date')
                    ->when($admin, fn ($loans) => $loans->with('user:id,name')->where('status', 'borrowed'))
                    ->when(! $admin, fn ($loans) => $loans->where('user_id', $viewer)->whereIn('status', Borrowing::OPEN))
                    ->latest('id'),
            ]);
        } elseif (isset(ReadingEntry::STATUSES[$filters['show'] ?? null]) || isset(Book::SAVED_SHELVES[$filters['show'] ?? null])) {
            unset($filters['show']);
        }
        $query->when(! $admin, fn ($books) => $books->where('status', 'active'))
            ->when($filters['category'] ?? null, fn ($books, $category) => $books->where('category_id', $category))
            ->when($filters['format'] ?? null, fn ($books, $format) => $books->where('format', $format));

        if ($admin && in_array($filters['status'] ?? null, ['active', 'inactive'])) {
            $query->where('status', $filters['status']);
        }

        $show = $filters['show'] ?? null;
        if ($admin && $show === 'low_stock') {
            $query->where('status', 'active')->where('available_quantity', '<=', 1)->orderBy('available_quantity');
        } elseif ($viewer !== null && (isset(Book::SAVED_SHELVES[$show]) || isset(ReadingEntry::STATUSES[$show]))) {
            $query->onReadingShelf($viewer, $show);
        } elseif ($show === 'newly_added') {
            $query->where('created_at', '>=', now()->subDays(30))->latest();
        } elseif ($show === 'checked_out') {
            $query->whereHas('borrowings', fn ($loans) => $loans->where('status', 'borrowed')
                ->when($viewer !== null && ! $admin, fn ($loans) => $loans->where('user_id', $viewer)));
        } elseif ($show === 'available') {
            $query->where('status', 'active')->where('available_quantity', '>', 0);
        } elseif ($show === 'unavailable') {
            $query->where(fn ($books) => $books->where('status', 'inactive')->orWhere('available_quantity', 0));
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
            'savedSearches' => ! $admin && $viewer !== null
                ? DB::table('saved_searches')->where('user_id', $viewer)->orderBy('name')->get()->map(fn ($search) => [
                    'id' => $search->id, 'name' => $search->name, 'filters' => json_decode($search->filters, true),
                ])
                : [],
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
