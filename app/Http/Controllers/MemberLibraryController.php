<?php

namespace App\Http\Controllers;

use App\Http\Requests\LibraryRequest;
use App\Models\Book;
use App\Models\BookHold;
use App\Models\Borrowing;
use App\Services\Circulation;
use App\Services\HoldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberLibraryController extends Controller
{
    public function reservations(Request $request): Response
    {
        return Inertia::render('Reservations', [
            'reservations' => BookHold::with('book:id,title,author')->where('user_id', $request->user()->id)
                ->orderByRaw('CASE WHEN book_copy_id IS NULL THEN 1 ELSE 0 END')->orderBy('id')
                ->paginate(15)->through(fn (BookHold $hold) => $hold->reservationDetails()),
        ]);
    }

    public function hold(Request $request, Book $book, HoldQueue $holds): RedirectResponse
    {
        DB::transaction(function () use ($request, $book, $holds) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            abort_unless($book->status === 'active', 404);
            $member = $request->user()->id;
            $holds->allocate($book);
            if ($book->holds()->where('user_id', $member)->exists()) {
                return;
            }
            if ($book->available_quantity > 0 || $book->borrowings()->where('user_id', $member)->where('status', 'borrowed')->exists()) {
                throw ValidationException::withMessages(['action' => 'You can reserve this title when it is unavailable and you do not have it on loan.']);
            }
            $book->holds()->create(['user_id' => $member]);
        }, 3);

        return back()->with('success', 'Reservation saved. We’ll notify you when a copy is ready for pickup.');
    }

    public function cancelHold(Request $request, Book $book, HoldQueue $holds): RedirectResponse
    {
        DB::transaction(function () use ($request, $book, $holds) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            $hold = $book->holds()->where('user_id', $request->user()->id)->first();
            if ($hold) {
                $holds->release($hold);
                $holds->allocate($book);
            }
        }, 3);

        return back()->with('success', 'Reservation cancelled.');
    }

    public function renew(Request $request, Borrowing $borrowing, Circulation $circulation): RedirectResponse
    {
        $circulation->renew($request->user(), $borrowing);

        return back()->with('success', 'Loan renewed.');
    }

    public function saveBook(Request $request, Book $book): RedirectResponse
    {
        $data = $request->validate([
            'list' => ['required', Rule::in(['favorite', 'reading_list', 'availability_alert'])],
            'enabled' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $book, $data) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            abort_unless($book->status === 'active'
                || ($request->user()->role === 'admin' && $data['list'] !== 'availability_alert'), 404);
            if ($data['list'] === 'availability_alert' && $data['enabled'] && $book->available_quantity > 0) {
                throw ValidationException::withMessages(['action' => 'This title is already available.']);
            }
            DB::table('member_books')->upsert([
                'user_id' => $request->user()->id, 'book_id' => $book->id, $data['list'] => $data['enabled'],
            ], ['user_id', 'book_id'], [$data['list']]);
        }, 3);

        return back()->with('success', 'Your library list was updated.');
    }

    public function saveSearch(LibraryRequest $request): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        $filters = array_filter(Arr::except($request->validated(), ['page']), fn ($value) => $value !== null && $value !== '');

        DB::table('saved_searches')->upsert([
            'user_id' => $request->user()->id, 'name' => $name, 'filters' => json_encode($filters, JSON_THROW_ON_ERROR),
        ], ['user_id', 'name'], ['filters']);

        return back()->with('success', 'Search saved.');
    }

    public function deleteSearch(Request $request, int $search): RedirectResponse
    {
        DB::table('saved_searches')->where('user_id', $request->user()->id)->where('id', $search)->delete();

        return back()->with('success', 'Saved search removed.');
    }

    public function notifications(Request $request): Response
    {
        return Inertia::render('Notifications', [
            'notifications' => $this->notificationQuery($request)->latest('created_at')->latest('id')->paginate(25),
        ]);
    }

    public function markRead(Request $request): RedirectResponse
    {
        $this->notificationQuery($request)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    private function notificationQuery(Request $request): Builder
    {
        return DB::table('library_notifications')->where('user_id', $request->user()->id);
    }
}
