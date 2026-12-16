<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Services\Circulation;
use App\Services\Csv;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StocktakeController extends Controller
{
    private const FINDINGS = [
        'found' => 'Found',
        'misplaced' => 'Wrong shelf',
        'not_seen' => 'Not scanned',
        'excluded' => 'Not expected on shelf',
    ];

    public function index(): Response
    {
        return Inertia::render('Stocktake', [
            'sessions' => DB::table('stocktakes')->join('users', 'users.id', '=', 'stocktakes.started_by')
                ->select('stocktakes.*', 'users.name as started_by_name')->orderByDesc('stocktakes.id')->paginate(15),
            'shelves' => $this->catalogCopies()->whereNotNull('copies.shelf_location')
                ->distinct()->orderBy('copies.shelf_location')->pluck('copies.shelf_location'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $shelf = $request->validate(['shelf_location' => ['present', 'nullable', 'string', 'max:100']])['shelf_location'];

        $stocktake = DB::transaction(function () use ($request, $shelf): int {
            $id = DB::table('stocktakes')->insertGetId([
                'shelf_location' => $shelf, 'started_by' => $request->user()->id, 'created_at' => now(),
            ]);
            $snapshot = $this->catalogCopies()->where('copies.shelf_location', $shelf)
                ->select('copies.id', 'books.title', 'copies.barcode', 'copies.shelf_location', 'copies.status', 'copies.condition')
                ->selectRaw('? AS stocktake_id, CASE WHEN copies.status = ? AND copies.condition <> ? THEN ? ELSE ? END AS finding',
                    [$id, BookCopy::AVAILABLE, 'Repair', 'not_seen', 'excluded']);

            DB::table('stocktake_items')->insertUsing(
                ['book_copy_id', 'title', 'barcode', 'catalog_shelf', 'copy_status', 'condition', 'stocktake_id', 'finding'],
                $snapshot,
            );

            return $id;
        }, 3);

        return $this->redirectTo($stocktake);
    }

    public function show(Request $request, int $stocktake): Response
    {
        $session = DB::table('stocktakes')->find($stocktake) ?? abort(404);
        $finding = $request->validate(['finding' => ['nullable', Rule::in(array_keys(self::FINDINGS))]])['finding'] ?? null;
        $items = $this->items($stocktake);

        return Inertia::render('Stocktake', [
            'stocktake' => $session,
            'findings' => self::FINDINGS,
            'counts' => (clone $items)->selectRaw('finding, COUNT(*) AS total')->groupBy('finding')->pluck('total', 'finding'),
            'finding' => $finding,
            'items' => $items->when($finding, fn (Builder $query) => $query->where('finding', $finding))
                ->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function scan(Request $request, int $stocktake): RedirectResponse
    {
        $barcode = strtoupper(trim($request->validate(['barcode' => ['required', 'string', 'max:80']])['barcode']));

        $message = DB::transaction(function () use ($stocktake, $barcode): string {
            $session = $this->openSession($stocktake);
            $copy = $this->catalogCopies()->where('copies.barcode', $barcode)
                ->first(['copies.id', 'copies.barcode', 'copies.shelf_location', 'copies.status', 'copies.condition', 'books.title']);
            if (! $copy) {
                throw ValidationException::withMessages(['barcode' => 'No active catalog copy matches that barcode.']);
            }

            $item = $this->items($stocktake)->where('book_copy_id', $copy->id)->first();
            if ($item?->scanned_at) {
                return "{$barcode} was already scanned.";
            }
            $this->ensure($item?->resolution === null, 'This copy was already marked missing. Review its status in Manage Books.');

            $excluded = $copy->status !== BookCopy::AVAILABLE || $copy->condition === 'Repair';
            $finding = match (true) {
                $excluded => 'excluded',
                strcasecmp($copy->shelf_location ?? '', $session->shelf_location ?? '') !== 0 => 'misplaced',
                default => 'found',
            };
            $scan = [
                'scanned_at' => now(), 'finding' => $finding, 'title' => $copy->title, 'barcode' => $copy->barcode,
                'catalog_shelf' => $copy->shelf_location, 'copy_status' => $copy->status, 'condition' => $copy->condition,
            ];
            if ($item) {
                $this->items($stocktake)->where('id', $item->id)->update($scan);
            } else {
                $this->items($stocktake)->insert([
                    ...$scan, 'stocktake_id' => $stocktake, 'book_copy_id' => $copy->id,
                ]);
            }

            return $barcode.' · '.self::FINDINGS[$finding].'.';
        }, 3);

        return $this->redirectTo($stocktake)->with('success', $message);
    }

    public function resolve(Request $request, int $stocktake, int $item, Circulation $circulation): RedirectResponse
    {
        $action = $request->validate(['resolution' => ['required', Rule::in(['missing', 'shelf_updated'])]])['resolution'];

        DB::transaction(function () use ($stocktake, $item, $action, $circulation): void {
            $session = $this->openSession($stocktake);
            $record = $this->items($stocktake)->find($item) ?? abort(404);
            $this->ensure($record->resolution === null, 'This discrepancy was already resolved.');
            $this->ensure($action === 'missing'
                ? $record->finding === 'not_seen'
                : $record->finding === 'misplaced' && $session->shelf_location !== null,
                'This action does not apply to the recorded finding.');

            $identity = BookCopy::find($record->book_copy_id);
            $book = $identity ? Book::lockForUpdate()->find($identity->book_id) : null;
            $copy = $book?->copies()->lockForUpdate()->find($record->book_copy_id);
            $this->ensure($copy && $copy->status === BookCopy::AVAILABLE && $copy->condition !== 'Repair'
                && $copy->condition === $record->condition && $copy->barcode === $record->barcode
                && $copy->shelf_location === $record->catalog_shelf, 'The copy changed during this stocktake. Review it in Manage Books before making changes.');

            if ($action === 'missing') {
                $circulation->changeCopyStatus($book, $copy, BookCopy::MISSING, "Not found during stocktake #{$stocktake}.");
            } else {
                $copy->update(['shelf_location' => $session->shelf_location]);
                ActivityLog::create(['actor_id' => auth()->id(),
                    'description' => Str::limit("Updated shelf for {$copy->barcode} during stocktake #{$stocktake}.", 255, '')]);
            }

            $this->items($stocktake)->where('id', $item)->update(['resolution' => $action, 'resolved_at' => now()]);
        }, 3);

        return back()->with('success', $action === 'missing' ? 'Copy marked missing.' : 'Copy shelf location updated.');
    }

    public function finish(int $stocktake): RedirectResponse
    {
        DB::transaction(function () use ($stocktake): void {
            $this->openSession($stocktake);
            DB::table('stocktakes')->where('id', $stocktake)->update(['completed_at' => now()]);
        }, 3);

        return $this->redirectTo($stocktake)->with('success', 'Stocktake completed. The report is ready to export.');
    }

    public function export(int $stocktake): StreamedResponse
    {
        $session = DB::table('stocktakes')->find($stocktake) ?? abort(404);

        return response()->streamDownload(function () use ($session): void {
            $out = fopen('php://output', 'w');
            Csv::writeRow($out, ['Stocktake', 'Shelf checked', 'Completed at', 'Title', 'Barcode', 'Catalog shelf', 'Copy status', 'Condition', 'Finding', 'Scanned at', 'Resolution', 'Resolved at']);
            foreach ($this->items($session->id)->lazyById(250) as $item) {
                Csv::writeRow($out, [$session->id, $session->shelf_location ?? 'Unassigned', $session->completed_at,
                    $item->title, $item->barcode, $item->catalog_shelf ?? 'Unassigned', $item->copy_status, $item->condition, self::FINDINGS[$item->finding],
                    $item->scanned_at,
                    match ($item->resolution) {
                        'missing' => 'Marked missing', 'shelf_updated' => 'Shelf updated', default => null
                    },
                    $item->resolved_at]);
            }
            fclose($out);
        }, "stocktake-{$stocktake}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function catalogCopies(): Builder
    {
        return DB::table('book_copies as copies')->join('books', 'books.id', '=', 'copies.book_id')
            ->whereNull('copies.deleted_at')->whereNull('books.deleted_at');
    }

    private function items(int $stocktake): Builder
    {
        return DB::table('stocktake_items')->where('stocktake_id', $stocktake);
    }

    private function openSession(int $stocktake): stdClass
    {
        $session = DB::table('stocktakes')->lockForUpdate()->find($stocktake) ?? abort(404);
        $this->ensure($session->completed_at === null, 'This stocktake has already been completed.');

        return $session;
    }

    private function redirectTo(int $stocktake): RedirectResponse
    {
        return redirect()->route('admin.stocktakes.show', $stocktake);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['action' => $message]);
        }
    }
}
