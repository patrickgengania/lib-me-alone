<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\User;
use App\Services\Circulation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function admin(): Response
    {
        return Inertia::render('Dashboard', [
            'admin' => true,
            'stats' => [
                'titles' => Book::count(),
                'members' => User::where('role', 'user')->where('is_active', true)->count(),
                'pending' => Borrowing::where('status', 'pending')->count(),
                'loans' => Borrowing::where('status', 'borrowed')->count(),
            ],
            'recent' => Borrowing::with('book:id,title,author', 'user:id,name')->latest('id')->take(5)->get(),
            'categories' => Category::withCount('books')->orderByDesc('books_count')->orderBy('name')->take(5)->get(),
            'today' => Circulation::date()->toDateString(),
        ]);
    }

    public function member(Request $request): Response
    {
        $records = $request->user()->borrowings();
        $open = (clone $records)->whereIn('status', Borrowing::OPEN);
        $today = Circulation::date();

        return Inertia::render('Dashboard', [
            'stats' => [
                'loans' => (clone $open)->where('status', 'borrowed')->count(),
                'pending' => (clone $open)->where('status', 'pending')->count(),
                'overdue' => (clone $open)->where('status', 'borrowed')->whereDate('due_date', '<', $today)->count(),
            ],
            'recent' => $open->with('book:id,title,author')->latest('id')->take(5)->get(),
            'books' => Book::with('category:id,name')->where('status', 'active')->where('available_quantity', '>', 0)->latest('id')->take(4)->get(),
            'today' => $today->toDateString(),
        ]);
    }
}
