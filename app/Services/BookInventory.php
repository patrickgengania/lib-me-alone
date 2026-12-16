<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BookInventory
{
    public function __construct(private HoldQueue $holds) {}

    public function save(array $data, ?Book $book = null): Book
    {
        $upload = $data['cover_image'] ?? null;
        unset($data['cover_image']);
        $path = $upload ? $upload->store('covers', 'public') : null;
        if ($upload && ! $path) {
            throw new RuntimeException('The book cover could not be saved.');
        }

        $previousCover = null;
        try {
            $saved = DB::transaction(function () use ($data, $book, $path, &$previousCover) {
                $current = $book ? Book::query()->lockForUpdate()->findOrFail($book->id) : new Book;
                if (! Category::query()->lockForUpdate()->find($data['category_id'])) {
                    throw ValidationException::withMessages(['category_id' => 'Choose an existing category.']);
                }

                $existing = $current->exists ? $current->copies()->where('status', '!=', BookCopy::RETIRED)->count() : 0;
                $expected = $data['expected_quantity'] ?? null;
                unset($data['expected_quantity']);
                if ($book && $expected !== null && (int) $expected !== $existing) {
                    throw ValidationException::withMessages(['quantity' => 'Inventory changed. Reload this title before adding copies.']);
                }

                $data['quantity'] ??= $existing;
                $difference = $data['quantity'] - $existing;
                if (($data['status'] ?? null) === 'inactive' && $current->exists && $current->holds()->exists()) {
                    throw ValidationException::withMessages(['status' => 'Resolve holds before making this title inactive.']);
                }

                if ($difference < 0) {
                    throw ValidationException::withMessages(['quantity' => 'Open the title’s physical copies and retire the specific barcode to reduce inventory.']);
                }

                $data['available_quantity'] = $current->available_quantity ?? $data['quantity'];
                if ($path) {
                    $previousCover = $current->cover_image;
                    $data['cover_image'] = $path;
                }

                $updating = $current->exists;
                $current->fill($data)->save();
                if ($updating && $difference > 0) {
                    $current->addCopies($difference);
                }
                $this->holds->allocate($current);

                return $current;
            }, 3);
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($previousCover) {
            Storage::disk('public')->delete($previousCover);
        }

        return $saved;
    }

    public function remove(Book $book): void
    {
        DB::transaction(function () use ($book) {
            $book = Book::query()->lockForUpdate()->findOrFail($book->id);
            if ($book->holds()->exists() || $book->borrowings()->whereIn('status', Borrowing::OPEN)->exists()) {
                throw ValidationException::withMessages(['action' => 'Resolve pending requests, active loans, and holds before removing this book.']);
            }

            $book->delete();
        }, 3);
    }
}
