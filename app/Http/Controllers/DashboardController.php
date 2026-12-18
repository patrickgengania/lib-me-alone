<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookHold;
use App\Models\Borrowing;
use App\Models\LibrarySetting;
use App\Services\Circulation;
use App\Services\FineLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function member(Request $request, FineLedger $fines): Response
    {
        $member = $request->user();
        $records = $member->borrowings();
        $open = (clone $records)->whereIn('status', Borrowing::OPEN);
        $loans = (clone $open)->where('status', 'borrowed');
        $pending = (clone $open)->where('status', 'pending');
        $today = Circulation::date()->toDateString();
        $dueSoonThrough = Circulation::dueSoonThrough()->toDateString();
        $settings = LibrarySetting::values();
        $activeLoans = $loans->with('book:id,title,author,deleted_at')->latest('updated_at')->latest('id')->get();
        [$overdue, $dueSoon] = $activeLoans
            ->filter(fn (Borrowing $loan) => $loan->due_date && $loan->due_date->toDateString() <= $dueSoonThrough)
            ->sortBy('due_date')
            ->partition(fn (Borrowing $loan) => $loan->due_date->toDateString() < $today);
        $dueSoon = $dueSoon->take(3)->values();
        $blockedBooks = $dueSoon->isEmpty() ? collect() : BookHold::blocksRenewal()
            ->whereIn('book_id', $dueSoon->pluck('book_id'))->distinct()->pluck('book_id')->flip();

        return Inertia::render('Dashboard', [
            'readyPickups' => BookHold::with('book:id,title')->where('user_id', $member->id)
                ->whereNotNull('book_copy_id')->where('pickup_deadline', '>', now())
                ->orderBy('pickup_deadline')->orderBy('id')->limit(3)
                ->get(['id', 'book_id', 'book_copy_id', 'pickup_deadline'])
                ->map(fn (BookHold $hold) => $hold->reservationDetails()),
            'stats' => [
                'loans' => $activeLoans->count(),
                'pending' => (clone $pending)->count(),
                'overdue' => $overdue->count(),
            ],
            'needsAttention' => [
                'overdue' => $overdue->take(3)->values()->map(fn (Borrowing $loan) => [
                    ...$loan->only('id', 'book', 'return_requested_at'),
                    'due_date' => $loan->due_date->toDateString(),
                    'overdue_days' => (int) $loan->due_date->diffInDays(Carbon::parse($today)),
                ]),
                'dueSoon' => $dueSoon->map(fn (Borrowing $loan) => [
                    ...$loan->only('id', 'book', 'return_requested_at'),
                    'due_date' => $loan->due_date->toDateString(),
                    'can_renew' => ! $loan->return_requested_at && ! $loan->book->trashed()
                        && $loan->renewals < (int) $settings['max_renewals'] && ! $blockedBooks->has($loan->book_id),
                ]),
                'fineBalance' => $fines->balance($member, FineLedger::cents($settings['daily_fine_rate'])),
            ],
            'recent' => $activeLoans->concat($pending->with('book:id,title,author')->latest('updated_at')->latest('id')->take(5)->get()),
            'books' => Book::with('category:id,name')->where('status', 'active')->where('available_quantity', '>', 0)->latest('id')->take(4)->get(),
            'today' => $today,
        ]);
    }
}
