<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CirculationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EbookController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\StudyController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [CatalogController::class, 'library'])->middleware('library.role')->name('library');
Route::get('/ebooks', [EbookController::class, 'index'])
    ->middleware(['library.role', 'throttle:30,1,ebooks'])->name('ebooks');

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Auth', ['mode' => 'login']))->name('login');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:8,1,login')->name('login.store');
    Route::get('/register', fn () => Inertia::render('Auth', ['mode' => 'register']))->name('register');
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:6,1,register')->name('register.store');
    Route::get('/forgot-password', fn () => Inertia::render('Auth', ['mode' => 'forgot']))->name('password.request');
    Route::post('/forgot-password', [AccountController::class, 'sendReset'])->middleware('throttle:5,1,forgot')->name('password.email');
    Route::get('/reset-password/{token}', [AccountController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AccountController::class, 'reset'])->middleware('throttle:6,1,reset')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [AccountController::class, 'dashboard'])->name('dashboard');
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');

    Route::prefix('admin')->name('admin.')->middleware('library.role:admin')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
        Route::resource('books', CatalogController::class);
        Route::patch('/books/{book}/reading', [StudyController::class, 'saveReading'])->name('books.reading');
        Route::patch('/books/{book}/notes', [StudyController::class, 'saveNotes'])->name('books.notes');
        Route::resource('categories', ManagementController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('/users', [ManagementController::class, 'users'])->name('users.index');
        Route::patch('/users/{user}', [ManagementController::class, 'setActive'])->name('users.update');
        Route::get('/borrowings', [CirculationController::class, 'queue'])->name('borrowings.index');
        Route::get('/borrowing-history', [CirculationController::class, 'adminHistory'])->name('borrowings.history');
        Route::patch('/borrowings/{borrowing}/approve', [CirculationController::class, 'approve'])->name('borrowings.approve');
        Route::patch('/borrowings/{borrowing}/reject', [CirculationController::class, 'reject'])->name('borrowings.reject');
        Route::patch('/borrowings/{borrowing}/return', [CirculationController::class, 'returnBook'])->name('borrowings.return');
        Route::get('/profile', fn () => Inertia::render('Profile'))->name('profile');
        Route::patch('/profile', [AccountController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [AccountController::class, 'changePassword'])->name('profile.password');
    });

    Route::prefix('user')->name('user.')->middleware('library.role:user')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'member'])->name('dashboard');
        Route::get('/books', [CatalogController::class, 'browse'])->name('books.index');
        Route::get('/books/{book}', [CatalogController::class, 'details'])->name('books.show');
        Route::patch('/books/{book}/reading', [StudyController::class, 'saveReading'])->name('books.reading');
        Route::post('/books/{book}/borrow', [CirculationController::class, 'store'])->name('borrowings.store');
        Route::get('/borrowings', [CirculationController::class, 'current'])->name('borrowings.index');
        Route::get('/borrowing-history', [CirculationController::class, 'memberHistory'])->name('borrowings.history');
        Route::patch('/borrowings/{borrowing}/cancel', [CirculationController::class, 'cancel'])->name('borrowings.cancel');
        Route::get('/profile', fn () => Inertia::render('Profile'))->name('profile');
        Route::patch('/profile', [AccountController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [AccountController::class, 'changePassword'])->name('profile.password');
    });
});
