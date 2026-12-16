<?php

namespace App\Http\Controllers;

use App\Http\Requests\LibraryRequest;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookHold;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\LibrarySetting;
use App\Services\Circulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CirculationController extends Controller
{
    public function dashboard(LibraryRequest $request): Response
    {
        $today = Circulation::date()->toDateString();
        $loans = Borrowing::where('status', 'borrowed');
        $pending = Borrowing::where('status', 'pending');
        $returns = Borrowing::awaitingReturn()->toBase()
            ->selectRaw('COUNT(*) AS total, MIN(return_requested_at) AS oldest')->first();

        return $this->listing($request, true, false, [
            'stats' => [
                'overdue' => (clone $loans)->where('due_date', '<', $today)->count(),
                'due_soon' => $loans->whereBetween('due_date', [$today, Circulation::dueSoonThrough()->toDateString()])->count(),
                'pending' => (clone $pending)->count(),
                'return_requested' => (int) $returns->total,
                'low_stock' => Book::where('status', 'active')->where('available_quantity', '<=', 1)->count(),
            ],
            'oldestPending' => $pending->min('requested_at'),
            'oldestReturn' => $returns->oldest,
            'activity' => ActivityLog::with('actor:id,name')->latest('created_at')->latest('id')->limit(12)->get(),
            'categories' => Category::withCount('books')->orderByDesc('books_count')->orderBy('name')->take(5)->get(),
        ]);
    }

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

    public function requestReturn(Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        Gate::authorize('requestReturn', $borrowing);
        $circulation->requestReturn($borrowing);

        return back()->with('success', 'Return requested. Bring the book to the library desk for check-in.');
    }

    public function cancel(Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        Gate::authorize('cancel', $borrowing);
        $circulation->transition($borrowing, 'cancel');

        return back()->with('success', 'Borrowing request cancelled.');
    }

    private function listing(LibraryRequest $request, bool $admin, bool $history, array $dashboard = []): Response
    {
        $filters = $request->validated();
        $statuses = $history ? Borrowing::CLOSED : Borrowing::OPEN;
        $status = $filters['status'] ?? null;
        $returnQueue = $status === 'return_requested' && ! $history;
        $today = Circulation::date();
        $records = Borrowing::with('book:id,title,author,isbn,cover_image', 'copy:id,barcode')
            ->whereIn('status', $statuses);

        if ($admin) {
            $records->with('user:id,name,email');
        } else {
            $records->where('user_id', $request->user()->id);
        }

        if ($status === 'overdue' && ! $history) {
            $records->where('status', 'borrowed')->where('due_date', '<', $today->toDateString());
        } elseif ($status === 'due_soon' && ! $history) {
            $records->where('status', 'borrowed')->whereBetween('due_date', [$today->toDateString(), Circulation::dueSoonThrough()->toDateString()]);
        } elseif ($returnQueue) {
            $records->awaitingReturn();
        } elseif (in_array($status, $statuses)) {
            $records->where('status', $status);
        }

        if (($search = $filters['q'] ?? '') !== '') {
            $records->where(function ($match) use ($search, $admin) {
                $match->whereHas('book', fn ($books) => $books->search($search));
                if ($admin) {
                    $match->orWhereHas('copy', fn ($copies) => $copies->where('barcode', 'like', "%{$search}%"))
                        ->orWhereHas('user', fn ($users) => $users->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")->when(ctype_digit($search), fn ($query) => $query->orWhereKey((int) $search)));
                }
            });
        }

        $sort = $filters['sort'] ?? ($returnQueue ? 'oldest' : 'newest');
        match (true) {
            $sort === 'due' => $records->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date'),
            $returnQueue => $records->orderBy('return_requested_at', $sort === 'oldest' ? 'asc' : 'desc'),
            $sort === 'oldest' => $records->orderBy('request_date')->orderBy('requested_at')->orderBy('id'),
            default => $records->orderByDesc('request_date')->orderByDesc('requested_at'),
        };

        return Inertia::render($dashboard ? 'Dashboard' : 'Borrowings', [
            ...$dashboard,
            'librarySettings' => LibrarySetting::values(),
            'admin' => $admin,
            'history' => $history,
            'records' => $records->orderByDesc('id')->paginate(12)->withQueryString()
                ->through(fn (Borrowing $loan) => $history ? $loan->append('return_status') : $loan),
            'filters' => (object) $filters,
            'today' => $today->toDateString(),
            'libraryTimezone' => config('library.timezone'),
            'holds' => ! $admin && ! $history ? BookHold::with('book:id,title')->where('user_id', $request->user()->id)
                ->orderBy('id')->get()->map(fn (BookHold $hold) => [
                    'id' => $hold->id, 'book' => $hold->book, ...$hold->pickupDetails(),
                ]) : [],
        ]);
    }
}
