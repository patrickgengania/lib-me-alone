<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CirculationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EbookController;
use App\Http\Controllers\FineController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\LibraryOperationsController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\MemberLibraryController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\StudyController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [CatalogController::class, 'library'])->middleware('library.role')->name('library');
Route::get('/faq', fn () => Inertia::render('Faq'))->middleware('library.role')->name('faq');
Route::get('/ebooks', [EbookController::class, 'index'])
    ->middleware(['library.role', 'throttle:30,1,ebooks'])->name('ebooks');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
    ->middleware('throttle:15,1,google-callback')->name('google.callback');

Route::middleware('guest')->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'start'])
        ->middleware('throttle:10,1,google-start')->name('google.start');
    Route::get('/login', fn () => Inertia::render('Auth', ['mode' => 'login']))->name('login');
    Route::post('/login', [AccountController::class, 'login'])->middleware('throttle:8,1,login')->name('login.store');
    Route::get('/register', fn () => Inertia::render('Auth', ['mode' => 'register']))->name('register');
    Route::post('/register', [AccountController::class, 'register'])->middleware('throttle:6,1,register')->name('register.store');
    Route::get('/verify-email', fn () => redirect()->route('login'));
    Route::get('/forgot-password', fn () => Inertia::render('Auth', ['mode' => 'forgot']))->name('password.request');
    Route::post('/forgot-password', [AccountController::class, 'sendReset'])->middleware('throttle:5,1,forgot')->name('password.email');
    Route::get('/reset-password/{token}', [AccountController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AccountController::class, 'reset'])->middleware('throttle:6,1,reset')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [AccountController::class, 'dashboard'])->middleware('library.role')->name('dashboard');
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
    Route::get('/reading-room', [StudyController::class, 'room'])->middleware('library.role:user')->name('reading-room');
    Route::middleware('library.role')->group(function () {
        Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
        Route::patch('/profile', [AccountController::class, 'update'])->middleware('throttle:15,1,profile-update')->name('profile.update');
        Route::post('/profile/defer-setup', [AccountController::class, 'deferProfileSetup'])->middleware('library.role:user')->name('profile.defer-setup');
        Route::patch('/profile/password', [AccountController::class, 'changePassword'])->middleware('throttle:10,1,profile-password')->name('profile.password');
        Route::post('/profile/google', [GoogleAuthController::class, 'link'])
            ->middleware('throttle:10,1,google-link')->name('profile.google');
        Route::get('/profile/verify-email', fn () => redirect()->route('profile'));
    });
    Route::get('/notifications', [MemberLibraryController::class, 'notifications'])->middleware('library.role')->name('notifications');
    Route::patch('/notifications', [MemberLibraryController::class, 'markRead'])->middleware('library.role')->name('notifications.read');
    Route::get('/fine-receipts/{payment}', [FineController::class, 'receipt'])->middleware('library.role')->name('fine-receipts.show');

    Route::prefix('admin')->name('admin.')->middleware('library.role:admin')->group(function () {
        Route::get('/dashboard', [CirculationController::class, 'dashboard'])->name('dashboard');
        Route::get('/books/isbn-lookup', [LibraryOperationsController::class, 'lookup'])->middleware('throttle:30,1')->name('books.lookup');
        Route::post('/books/import', [LibraryOperationsController::class, 'import'])->name('books.import');
        Route::patch('/books/{book}/copies/{copy}', [LibraryOperationsController::class, 'copy'])->name('books.copies.update');
        Route::patch('/books/{book}/copies/{copy}/status', [LibraryOperationsController::class, 'copyStatus'])->name('books.copies.status');
        Route::delete('/books/{book}/holds/{hold}', [LibraryOperationsController::class, 'cancelHold'])->name('books.holds.cancel');
        Route::resource('books', CatalogController::class);
        Route::patch('/books/{book}/saved', [MemberLibraryController::class, 'saveBook'])->name('books.saved');
        Route::get('/settings', [LibraryOperationsController::class, 'settings'])->name('settings');
        Route::patch('/settings', [LibraryOperationsController::class, 'saveSettings'])->name('settings.update');
        Route::get('/exports/{report}', [LibraryOperationsController::class, 'export'])->name('exports');
        Route::prefix('stocktakes')->name('stocktakes.')->group(function () {
            Route::get('/', [StocktakeController::class, 'index'])->name('index');
            Route::post('/', [StocktakeController::class, 'store'])->name('store');
            Route::get('/{stocktake}', [StocktakeController::class, 'show'])->whereNumber('stocktake')->name('show');
            Route::post('/{stocktake}/scan', [StocktakeController::class, 'scan'])->whereNumber('stocktake')->name('scan');
            Route::patch('/{stocktake}/items/{item}', [StocktakeController::class, 'resolve'])->whereNumber(['stocktake', 'item'])->name('resolve');
            Route::patch('/{stocktake}/finish', [StocktakeController::class, 'finish'])->whereNumber('stocktake')->name('finish');
            Route::get('/{stocktake}/export', [StocktakeController::class, 'export'])->whereNumber('stocktake')->name('export');
        });
        Route::get('/users/{user}', [LibraryOperationsController::class, 'member'])->name('users.show');
        Route::post('/desk', [LibraryOperationsController::class, 'desk'])->name('desk');
        Route::get('/desk/preview', [LibraryOperationsController::class, 'previewDesk'])->name('desk.preview');
        Route::patch('/borrowings/{borrowing}/waive', [LibraryOperationsController::class, 'waive'])->name('borrowings.waive');
        Route::post('/borrowings/{borrowing}/payments', [FineController::class, 'store'])->name('borrowings.payments.store');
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
        Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
        Route::patch('/profile', [AccountController::class, 'update'])->middleware('throttle:15,1,profile-update')->name('profile.update');
        Route::patch('/profile/password', [AccountController::class, 'changePassword'])->middleware('throttle:10,1,profile-password')->name('profile.password');
    });

    Route::prefix('user')->name('user.')->middleware('library.role:user')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'member'])->name('dashboard');
        Route::get('/books', [CatalogController::class, 'browse'])->name('books.index');
        Route::get('/books/{book}', [CatalogController::class, 'details'])->name('books.show');
        Route::get('/reservations', [MemberLibraryController::class, 'reservations'])->name('reservations.index');
        Route::post('/books/{book}/hold', [MemberLibraryController::class, 'hold'])->name('books.hold');
        Route::delete('/books/{book}/hold', [MemberLibraryController::class, 'cancelHold'])->name('books.hold.cancel');
        Route::patch('/books/{book}/saved', [MemberLibraryController::class, 'saveBook'])->name('books.saved');
        Route::post('/saved-searches', [MemberLibraryController::class, 'saveSearch'])->name('searches.store');
        Route::delete('/saved-searches/{search}', [MemberLibraryController::class, 'deleteSearch'])->name('searches.destroy');
        Route::patch('/borrowings/{borrowing}/renew', [MemberLibraryController::class, 'renew'])->name('borrowings.renew');
        Route::patch('/borrowings/{borrowing}/request-return', [CirculationController::class, 'requestReturn'])->name('borrowings.request-return');
        Route::patch('/books/{book}/reading', [StudyController::class, 'saveReading'])->name('books.reading');
        Route::post('/books/{book}/borrow', [CirculationController::class, 'store'])->name('borrowings.store');
        Route::get('/borrowings', [CirculationController::class, 'current'])->name('borrowings.index');
        Route::get('/borrowing-history', [CirculationController::class, 'memberHistory'])->name('borrowings.history');
        Route::get('/fines', [FineController::class, 'index'])->name('fines');
        Route::patch('/borrowings/{borrowing}/cancel', [CirculationController::class, 'cancel'])->name('borrowings.cancel');
        Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
        Route::patch('/profile', [AccountController::class, 'update'])->middleware('throttle:15,1,profile-update')->name('profile.update');
        Route::patch('/profile/password', [AccountController::class, 'changePassword'])->middleware('throttle:10,1,profile-password')->name('profile.password');
    });
});
