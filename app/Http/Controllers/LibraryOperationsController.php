<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookRequest;
use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookHold;
use App\Models\Borrowing;
use App\Models\LibrarySetting;
use App\Models\User;
use App\Services\BookInventory;
use App\Services\CheckoutBlocked;
use App\Services\Circulation;
use App\Services\Csv;
use App\Services\FineLedger;
use App\Services\GoogleBooks;
use App\Services\HoldQueue;
use App\Services\LibraryNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibraryOperationsController extends Controller
{
    public function desk(Request $request, Circulation $circulation): RedirectResponse
    {
        [$member, $book, $copyId, $data] = $this->deskInput($request);
        try {
            $result = $circulation->desk($member, $book, $data['direction'], $copyId, $data['preview'] ?? null);
        } catch (CheckoutBlocked $error) {
            if ($request->expectsJson()) {
                throw $error;
            }

            return back()->withErrors($error->errors())
                ->with('checkoutResolution', $this->checkoutResolution($error, $member, $book));
        }

        if ($data['direction'] === 'in') {
            return back()->with('success', 'Copy checked in.')
                ->with('checkinResult', Arr::only($result, ['book_title', 'barcode', 'destination']));
        }

        return back()->with('success', 'Copy checked out.');
    }

    public function previewDesk(Request $request, Circulation $circulation): JsonResponse
    {
        [$member, $book, $copyId, $data] = $this->deskInput($request);

        try {
            $response = response()->json($circulation->desk($member, $book, $data['direction'], $copyId, preview: true));
        } catch (CheckoutBlocked $error) {
            $response = response()->json([
                'message' => $error->getMessage(),
                'errors' => $error->errors(),
                'resolution' => $this->checkoutResolution($error, $member, $book),
            ], $error->status);
        }

        return $response->header('Cache-Control', 'no-store, private');
    }

    /** @return array{label: string, url: string} */
    private function checkoutResolution(CheckoutBlocked $error, User $member, Book $book): array
    {
        $memberUrl = route('admin.users.show', $member, absolute: false);
        $bookUrl = route('admin.books.show', $book, absolute: false);
        [$label, $url] = match ($error->reason) {
            CheckoutBlocked::ACCOUNT => ['Open member account', $memberUrl],
            CheckoutBlocked::LOANS => ['Review member loans', $memberUrl.'#member-loans'],
            CheckoutBlocked::FINES => ['Review member fines', $memberUrl.'#member-loans'],
            CheckoutBlocked::HOLDS => ['Review holds', $bookUrl.'#book-holds'],
            CheckoutBlocked::COPIES => ['Review physical copies', $bookUrl.'#physical-copies'],
            CheckoutBlocked::TITLE => ['Open catalog record', $book->trashed() ? route('admin.books.index', absolute: false) : $bookUrl],
        };

        return ['label' => $label, 'url' => $url];
    }

    private function deskInput(Request $request): array
    {
        $request->merge(['member_id' => User::idFromLibraryLookup($request->input('member_id'))]);
        $data = $request->validate([
            'member_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'user')],
            'code' => ['required', 'string', 'max:80'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'preview' => ['sometimes', 'required', 'array:copy_id,barcode,due_date,loan_id'],
            'preview.copy_id' => ['required_with:preview', 'integer', 'min:1'],
            'preview.barcode' => ['required_with:preview', 'string', 'max:80'],
            'preview.due_date' => ['nullable', 'date_format:Y-m-d'],
            'preview.loan_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'member_id.required' => 'Enter a library card number such as LBMA0001.',
            'member_id.exists' => 'No member matches this library card number.',
        ]);
        $copy = BookCopy::where('barcode', strtoupper(trim($data['code'])))->first();
        $book = $copy ? Book::withTrashed()->find($copy->book_id)
            : Book::where('isbn', $this->isbn($data['code']))->first();
        if (! $book) {
            throw ValidationException::withMessages(['code' => 'No title or copy matches this ISBN or barcode.']);
        }

        return [User::findOrFail($data['member_id']), $book, $copy?->id, $data];
    }

    public function copy(Request $request, Book $book, BookCopy $copy, HoldQueue $holds): RedirectResponse
    {
        abort_unless($copy->book_id === $book->id, 404);
        if (is_string($request->input('barcode'))) {
            $request->merge(['barcode' => strtoupper(trim($request->input('barcode')))]);
        }
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:80', Rule::unique('book_copies')->ignore($copy)],
            'shelf_location' => ['nullable', 'string', 'max:100'],
            'condition' => ['required', Rule::in(BookCopy::CONDITIONS)],
        ]);

        DB::transaction(function () use ($book, $copy, $data, $holds) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            $copy = $book->copies()->findOrFail($copy->id);
            if ($copy->status === BookCopy::HELD && $data['condition'] !== 'Good') {
                throw ValidationException::withMessages(['action' => 'Resolve the pickup hold before changing this copy’s condition.']);
            }
            $copy->update($data);
            $holds->allocate($book);
            ActivityLog::create(['actor_id' => auth()->id(), 'description' => Str::limit("Edited copy {$copy->barcode} of {$book->title}", 255, '')]);
        }, 3);

        return back()->with('success', 'Copy updated.');
    }

    public function cancelHold(Book $book, BookHold $hold, HoldQueue $holds): RedirectResponse
    {
        abort_unless($hold->book_id === $book->id, 404);
        DB::transaction(function () use ($book, $hold, $holds) {
            $book = Book::lockForUpdate()->findOrFail($book->id);
            $hold = $book->holds()->findOrFail($hold->id);
            $holds->release($hold);
            $holds->allocate($book);
            LibraryNotifications::send($hold->user_id, "hold-cancelled:{$hold->id}",
                "The desk cancelled your hold for {$book->title}.", '/user/borrowings');
        }, 3);

        return back()->with('success', 'Hold cancelled.');
    }

    public function copyStatus(Request $request, Book $book, BookCopy $copy, Circulation $circulation): RedirectResponse
    {
        abort_unless($copy->book_id === $book->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in([BookCopy::AVAILABLE, BookCopy::MISSING, BookCopy::LOST, BookCopy::RETIRED])],
            'reason' => ['required', 'string', 'max:250'],
        ]);
        $circulation->changeCopyStatus($book, $copy, $data['status'], $data['reason']);

        return back()->with('success', 'Copy status updated.');
    }

    public function member(User $user, FineLedger $ledger): Response
    {
        abort_unless($user->role === 'user', 404);
        $rate = FineLedger::cents(LibrarySetting::values()['daily_fine_rate']);
        $loans = $user->borrowings()->withPaidFines()->with([
            'book:id,title,isbn', 'copy:id,barcode', 'finePayments:id,borrowing_id,amount_cents',
        ])->where(fn ($query) => $query->whereIn('status', ['borrowed', 'lost'])
            ->orWhere(fn ($query) => $query->where('status', 'returned')->whereColumn('returned_date', '>', 'due_date')))
            ->latest('updated_at')->latest('id')->paginate(20)->through(function (Borrowing $loan) use ($ledger, $rate) {
                $amounts = $ledger->amounts($loan, $rate);

                return [...$loan->toArray(), ...$amounts, 'fine' => $amounts['balance_cents'] / 100];
            });

        return Inertia::render('MemberDetail', [
            'member' => [...$user->only('id', 'name', 'email', 'is_active'), 'library_card_number' => $user->libraryCardNumber()],
            'loans' => $loans,
            'today' => Circulation::date()->toDateString(),
            'balance' => $ledger->balance($user, $rate),
            'paymentKey' => (string) Str::uuid(),
        ]);
    }

    public function waive(Request $request, Borrowing $borrowing, FineLedger $ledger): RedirectResponse
    {
        $ledger->waive($borrowing, $request->user());

        return back()->with('success', 'Fine waived.');
    }

    public function settings(): Response
    {
        return Inertia::render('LibrarySettings', ['settings' => LibrarySetting::values()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'loan_days' => ['required', 'integer', 'between:1,365'],
            'max_renewals' => ['required', 'integer', 'between:0,20'],
            'hold_pickup_hours' => ['required', 'integer', 'between:1,720'],
            'daily_fine_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'max_active_loans' => ['sometimes', 'required', 'integer', 'between:1,1000'],
            'max_outstanding_fine' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
        ]);
        LibrarySetting::upsert(collect($data)->map(fn ($value, $name) => ['name' => $name, 'value' => $value])->values()->all(), ['name'], ['value']);

        return back()->with('success', 'Library rules saved.');
    }

    public function lookup(Request $request, GoogleBooks $google): JsonResponse
    {
        $isbn = $this->isbn($request->validate(['isbn' => ['required', 'string', 'max:25']])['isbn']);
        abort_unless(preg_match('/^(?:[0-9]{9}[0-9X]|[0-9]{13})$/D', $isbn), 422, 'Enter an ISBN-10 or ISBN-13.');
        $key = config('services.google_books.key');
        if ($key && ($book = $google->search($key, 'isbn:'.$isbn, 'all', 1)['items'][0] ?? null)) {
            return response()->json(collect($book)->only(['title', 'author', 'publisher', 'publication_year', 'pages', 'description']));
        }

        $details = rescue(fn () => Http::connectTimeout(2)->timeout(5)->get('https://openlibrary.org/api/books', [
            'bibkeys' => 'ISBN:'.$isbn, 'jscmd' => 'data', 'format' => 'json',
        ])->throw()->json('ISBN:'.$isbn), report: false);
        abort_unless(is_array($details) && isset($details['title']), 404, 'No metadata source returned this ISBN.');
        preg_match('/\b[0-9]{4}\b/', $details['publish_date'] ?? '', $year);

        return response()->json([
            'title' => $details['title'], 'author' => implode(', ', array_column($details['authors'] ?? [], 'name')),
            'publisher' => implode(', ', array_column($details['publishers'] ?? [], 'name')),
            'publication_year' => $year[0] ?? null, 'pages' => $details['number_of_pages'] ?? null,
        ]);
    }

    public function import(Request $request, BookInventory $inventory): RedirectResponse
    {
        $file = $request->validate(['catalog' => ['required', 'file', 'extensions:csv', 'max:2048']])['catalog'];
        $csv = $file->openFile('r');
        $header = array_map(fn ($name) => strtolower(trim((string) $name, "\xEF\xBB\xBF \t")), $csv->fgetcsv(',', '"', ''));
        $required = ['isbn', 'title', 'author', 'publisher', 'publication_year', 'description', 'category_id', 'quantity'];
        if (array_diff($required, $header) || count($header) !== count(array_unique($header))) {
            throw ValidationException::withMessages(['catalog' => 'Required CSV columns: '.implode(', ', $required).'.']);
        }

        $result = DB::transaction(function () use ($csv, $header, $inventory) {
            $csv->seek(1);
            $rules = (new BookRequest)->rules();
            unset($rules['cover_image']);
            $added = $duplicates = 0;
            while (! $csv->eof()) {
                $number = $csv->key() + 1;
                $row = $csv->fgetcsv(',', '"', '');
                if ($row === false || $row === [null]) {
                    continue;
                }
                if ($number > 501 || count($row) !== count($header)) {
                    throw ValidationException::withMessages(['catalog' => "Invalid columns or row limit exceeded on line {$number}. Use up to 500 rows."]);
                }
                $data = array_combine($header, array_map(fn ($value) => trim((string) $value), $row));
                $data['isbn'] = $this->isbn($data['isbn']);
                $data['status'] = ($data['status'] ?? '') ?: 'active';
                $data = array_map(fn ($value) => $value === '' ? null : $value, $data);
                unset($data['cover_image']);
                if (Book::withTrashed()->where('isbn', $data['isbn'])
                    ->orWhereRaw('LOWER(title) = ?', [mb_strtolower($data['title'] ?? '')])->exists()) {
                    $duplicates++;

                    continue;
                }
                $validator = Validator::make($data, $rules);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['catalog' => "Line {$number}: ".$validator->errors()->first()]);
                }
                $inventory->save($validator->validated());
                $added++;
            }

            return "Imported {$added} titles. Skipped {$duplicates} duplicates.";
        }, 3);

        return back()->with('success', $result);
    }

    public function export(string $report): StreamedResponse
    {
        abort_unless(in_array($report, ['inventory', 'overdue', 'borrowing-history'], true), 404);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            if ($report === 'inventory') {
                Csv::writeRow($out, ['Title', 'ISBN', 'Barcode', 'Shelf location', 'Condition', 'Status', 'Status reason']);
                foreach (Book::with('copies')->lazyById(100) as $book) {
                    if ($book->copies->isEmpty()) {
                        Csv::writeRow($out, [$book->title, $book->isbn, null, null, null, 'No copies', null]);
                    }
                    foreach ($book->copies as $copy) {
                        Csv::writeRow($out, [$book->title, $book->isbn, $copy->barcode, $copy->shelf_location, $copy->condition, $copy->status, $copy->status_reason]);
                    }
                }
            } else {
                Csv::writeRow($out, ['Member ID', 'Member', 'Title', 'ISBN', 'Barcode', 'Requested at', 'Due date', 'Returned date', 'Status', 'Lost date']);
                $loans = Borrowing::with(['book:id,title,isbn', 'user:id,name', 'copy:id,barcode']);
                if ($report === 'overdue') {
                    $loans->where('status', 'borrowed')->where('due_date', '<', Circulation::date()->toDateString());
                } else {
                    $loans->whereIn('status', Borrowing::CLOSED);
                }
                foreach ($loans->lazyById(250) as $loan) {
                    Csv::writeRow($out, [$loan->user_id, $loan->user->name, $loan->book->title, $loan->book->isbn,
                        $loan->copy?->barcode, $loan->requested_at?->setTimezone(config('library.timezone'))->toDateTimeString(),
                        $loan->due_date?->toDateString(), $loan->returned_date?->toDateString(), $loan->status, $loan->lost_date?->toDateString()]);
                }
            }
            fclose($out);
        }, $report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function isbn(string $value): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $value));
    }
}
