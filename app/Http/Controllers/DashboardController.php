<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookHold;
use App\Models\Borrowing;
use App\Services\Circulation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function member(Request $request): Response
    {
        $records = $request->user()->borrowings();
        $open = (clone $records)->whereIn('status', Borrowing::OPEN);
        $loans = (clone $open)->where('status', 'borrowed');
        $pending = (clone $open)->where('status', 'pending');
        $today = Circulation::date();

        return Inertia::render('Dashboard', [
            'readyPickups' => BookHold::with('book:id,title')->where('user_id', $request->user()->id)
                ->whereNotNull('book_copy_id')->where('pickup_deadline', '>', now())
                ->orderBy('pickup_deadline')->orderBy('id')->limit(3)
                ->get(['id', 'book_id', 'book_copy_id', 'pickup_deadline'])
                ->map(fn (BookHold $hold) => $hold->reservationDetails()),
            'stats' => [
                'loans' => (clone $loans)->count(),
                'pending' => (clone $pending)->count(),
                'overdue' => (clone $loans)->whereDate('due_date', '<', $today)->count(),
            ],
            'recent' => $loans->with('book:id,title,author')->latest('updated_at')->latest('id')->get()
                ->concat($pending->with('book:id,title,author')->latest('updated_at')->latest('id')->take(5)->get()),
            'books' => Book::with('category:id,name')->where('status', 'active')->where('available_quantity', '>', 0)->latest('id')->take(4)->get(),
            'today' => $today->toDateString(),
        ]);
    }
}
