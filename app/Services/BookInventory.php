<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class BookInventory
{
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

                $checkedOut = $current->exists ? $current->quantity - $current->available_quantity : 0;
                if ($data['quantity'] < $checkedOut) {
                    throw ValidationException::withMessages(['quantity' => "At least {$checkedOut} copies are needed for active loans."]);
                }

                $data['available_quantity'] = $data['quantity'] - $checkedOut;
                if ($path) {
                    $previousCover = $current->cover_image;
                    $data['cover_image'] = $path;
                }

                $current->fill($data)->save();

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
            if ($book->borrowings()->whereIn('status', Borrowing::OPEN)->exists()) {
                throw ValidationException::withMessages(['action' => 'Resolve pending requests and active loans before removing this book.']);
            }

            $book->delete();
        }, 3);
    }
}
