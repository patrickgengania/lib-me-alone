<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudyRequest;
use App\Models\Book;
use App\Models\ReadingEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudyController extends Controller
{
    private const SHELVES = [
        'reading' => 'Currently reading',
        'favorites' => 'Favorites',
        'reading_list' => 'Reading list',
        'finished' => 'Done reading',
    ];

    public function room(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'shelf' => ['nullable', Rule::in(array_keys(self::SHELVES))],
            'page' => ['nullable', 'integer', 'between:1,100000'],
        ]);
        $reader = $request->user();
        $shelf = $filters['shelf'] ?? 'reading';
        $isAdmin = $reader->role === 'admin';

        $books = Book::select('id', 'category_id', 'title', 'author', 'isbn', 'cover_image')
            ->when(! $isAdmin, fn ($query) => $query->where('status', 'active'))
            ->onReadingShelf($reader->id, $shelf)
            ->withReadingLists($reader->id)
            ->with([
                'category:id,name',
                'readingEntries' => fn ($entries) => $entries->where('user_id', $reader->id)
                    ->select('book_id', 'status', 'rating', 'started_on', 'finished_on', 'review'),
            ]);

        if (isset(ReadingEntry::STATUSES[$shelf])) {
            $books->orderByDesc(ReadingEntry::select('updated_at')
                ->whereColumn('reading_entries.book_id', 'books.id')->where('user_id', $reader->id));
        } else {
            $books->orderBy('title');
        }

        $results = $books->orderByDesc('id')->paginate(12)->withQueryString();
        if ($results->currentPage() > $results->lastPage()) {
            return redirect()->route('reading-room', ['shelf' => $shelf, 'page' => $results->lastPage()]);
        }

        return Inertia::render('ReadingRoom', [
            'books' => $results,
            'shelves' => self::SHELVES,
            'shelf' => $shelf,
            'readingStatuses' => ReadingEntry::STATUSES,
            'catalogUrl' => $isAdmin ? '/admin/books' : '/user/books',
        ]);
    }

    public function saveReading(StudyRequest $request, Book $book): RedirectResponse
    {
        abort_if($request->user()->role !== 'admin' && $book->status !== 'active', 404);

        $fields = $request->safe()->only(['status', 'rating', 'started_on', 'finished_on', 'review']);
        ReadingEntry::upsert([[
            'user_id' => $request->user()->id,
            'book_id' => $book->id,
            ...array_fill_keys(['status', 'rating', 'started_on', 'finished_on', 'review'], null),
            ...$fields,
        ]], ['user_id', 'book_id'], ['status', 'rating', 'started_on', 'finished_on', 'review', 'updated_at']);

        return back()->with('success', 'Reading details saved.');
    }

    public function saveNotes(StudyRequest $request, Book $book): RedirectResponse
    {
        $book->update(['librarian_notes' => $request->validated('librarian_notes')]);

        return back()->with('success', 'Librarian notes saved.');
    }
}
