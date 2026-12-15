<?php

namespace App\Http\Controllers;

use App\Http\Requests\LibraryRequest;
use App\Models\Book;
use App\Models\Borrowing;
use App\Services\Circulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CirculationController extends Controller
{
    public function queue(LibraryRequest $request): Response
    {
        return $this->listing($request, true, false);
    }

    public function adminHistory(LibraryRequest $request): Response
    {
        return $this->listing($request, true, true);
    }

    public function current(LibraryRequest $request): Response
    {
        return $this->listing($request, false, false);
    }

    public function memberHistory(LibraryRequest $request): Response
    {
        return $this->listing($request, false, true);
    }

    public function store(Request $request, Book $book, Circulation $circulation): RedirectResponse
    {
        $circulation->request($request->user(), $book);

        return redirect()->route('user.borrowings.index')->with('success', 'Borrowing request sent to the library desk.');
    }

    public function approve(Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        $circulation->transition($borrowing, 'approve');

        return back()->with('success', 'Request approved and loan started.');
    }

    public function reject(LibraryRequest $request, Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        $circulation->transition($borrowing, 'reject', $request->validated('rejection_reason'));

        return back()->with('success', 'Request rejected.');
    }

    public function returnBook(Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        $circulation->transition($borrowing, 'return');

        return back()->with('success', 'Book marked as returned.');
    }

    public function cancel(Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        Gate::authorize('cancel', $borrowing);
        $circulation->transition($borrowing, 'cancel');

        return back()->with('success', 'Borrowing request cancelled.');
    }

    private function listing(LibraryRequest $request, bool $admin, bool $history): Response
    {
        $filters = $request->validated();
        $statuses = $history ? Borrowing::CLOSED : Borrowing::OPEN;
        $status = $filters['status'] ?? null;
        $today = Circulation::date();
        $records = Borrowing::with('book:id,title,author,isbn')
            ->whereIn('status', $statuses);

        if ($admin) {
            $records->with('user:id,name,email');
        } else {
            $records->where('user_id', $request->user()->id);
        }

        if ($status === 'overdue' && ! $history) {
            $records->where('status', 'borrowed')->whereDate('due_date', '<', $today);
        } elseif (in_array($status, $statuses)) {
            $records->where('status', $status);
        }

        if (($search = $filters['q'] ?? '') !== '') {
            $records->where(function ($match) use ($search, $admin) {
                $match->whereHas('book', fn ($books) => $books->search($search));
                if ($admin) {
                    $match->orWhereHas('user', fn ($users) => $users->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                }
            });
        }

        match ($filters['sort'] ?? 'newest') {
            'due' => $records->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date'),
            'oldest' => $records->orderBy('request_date'),
            default => $records->orderByDesc('request_date'),
        };

        return Inertia::render('Borrowings', [
            'admin' => $admin,
            'history' => $history,
            'records' => $records->orderByDesc('id')->paginate(12)->withQueryString(),
            'filters' => (object) $filters,
            'today' => $today->toDateString(),
        ]);
    }
}
