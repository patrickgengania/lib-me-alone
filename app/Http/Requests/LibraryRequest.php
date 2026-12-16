<?php

namespace App\Http\Requests;

use App\Models\Book;
use App\Models\ReadingEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LibraryRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'admin.categories.store', 'admin.categories.update' => [
                'name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($this->route('category'))],
                'description' => ['nullable', 'string', 'max:500'],
            ],
            'admin.users.update' => ['is_active' => ['required', 'boolean']],
            'admin.borrowings.reject' => ['rejection_reason' => ['required', 'string', 'max:500']],
            default => [
                'q' => ['nullable', 'string', 'max:160'],
                'category' => ['nullable', 'integer', 'min:1'],
                'availability' => ['nullable', Rule::in(['available', 'unavailable'])],
                'status' => ['nullable', Rule::in(['active', 'inactive', 'pending', 'borrowed', 'overdue', 'due_soon', 'return_requested', 'returned', 'lost', 'rejected', 'cancelled'])],
                'sort' => ['nullable', Rule::in(['newest', 'oldest', 'title', 'author', 'name', 'due'])],
                'show' => ['nullable', Rule::in([...array_keys(ReadingEntry::STATUSES), 'checked_out', 'available', 'unavailable', 'low_stock', 'favorites', 'reading_list', 'newly_added'])],
                'format' => ['nullable', Rule::in(array_keys(Book::FORMATS))],
                'stars' => ['nullable', 'integer', 'between:1,5'],
                'page' => ['nullable', 'integer', 'between:1,100000'],
            ],
        };
    }
}
