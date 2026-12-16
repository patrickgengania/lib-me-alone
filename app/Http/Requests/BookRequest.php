<?php

namespace App\Http\Requests;

use App\Models\Book;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('isbn'))) {
            $this->merge(['isbn' => strtoupper(preg_replace('/[\s-]+/', '', $this->input('isbn')))]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'author' => ['required', 'string', 'max:160'],
            'isbn' => ['required', 'regex:/^(?:[0-9]{9}[0-9X]|[0-9]{13})$/D', Rule::unique('books')->ignore($this->route('book'))],
            'description' => ['required', 'string', 'max:8000'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'publisher' => ['required', 'string', 'max:160'],
            'publication_year' => ['required', 'integer', 'min:1', 'max:'.today()->addYear()->year],
            'quantity' => $this->route('book') ? ['sometimes', 'required', 'integer', 'between:0,100000'] : ['required', 'integer', 'between:0,100000'],
            'expected_quantity' => ['sometimes', 'required', 'integer', 'between:0,100000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'cover_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'format' => ['nullable', Rule::in(array_keys(Book::FORMATS))],
            'pages' => ['nullable', 'integer', 'between:1,50000'],
            'call_number' => ['nullable', 'string', 'max:48'],
            'acquisition_source' => ['nullable', 'string', 'max:100'],
            'acquisition_price' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
            'tags' => ['nullable', 'string', 'max:250'],
            'catalog_rating' => ['nullable', 'integer', 'between:1,5'],
        ];
    }

    public function messages(): array
    {
        return ['isbn.regex' => 'Enter a valid ISBN-10 or ISBN-13 format.'];
    }
}
