<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudyRequest;
use App\Models\Book;
use App\Models\ReadingEntry;
use Illuminate\Http\RedirectResponse;

class StudyController extends Controller
{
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
