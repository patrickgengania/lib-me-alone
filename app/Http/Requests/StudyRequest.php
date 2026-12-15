<?php

namespace App\Http\Requests;

use App\Models\ReadingEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudyRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->routeIs('admin.books.notes')) {
            return ['librarian_notes' => ['nullable', 'string', 'max:2000']];
        }

        return [
            'status' => ['nullable', Rule::in(array_keys(ReadingEntry::STATUSES))],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'started_on' => ['nullable', 'date_format:Y-m-d'],
            'finished_on' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('started_on'), 'after_or_equal:started_on')],
            'review' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
