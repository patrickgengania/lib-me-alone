<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $shelves = [
            'Literature & Fiction' => 'Novels, short stories, and plays from around the world.',
            'History & Society' => 'Historical writing, biography, and social inquiry.',
            'Science & Nature' => 'Natural history, astronomy, and the sciences.',
            'Arts & Design' => 'Visual culture, creative practice, and design.',
            'Technology' => 'Computing, software, and digital systems.',
            'Reference' => 'Language, writing, and other reference works.',
            'Romance' => 'Contemporary and historical romance.',
            'Fantasy' => 'Imagined worlds, myth, and magical realism.',
            'Classics' => 'Literary classics and Gothic fiction.',
        ];

        $categories = collect($shelves)->mapWithKeys(
            fn ($description, $name) => [$name => Category::firstOrCreate(['name' => $name], ['description' => $description])->id]
        );
        $editions = json_decode(file_get_contents(__DIR__.'/data/study-catalog.json'), true, flags: JSON_THROW_ON_ERROR);
        $metadataFields = [
            'format', 'pages', 'call_number', 'acquisition_source', 'acquisition_price',
            'tags', 'catalog_rating', 'librarian_notes',
        ];

        foreach ($editions as $edition) {
            $book = Book::withTrashed()->firstOrCreate(['isbn' => $edition['isbn']], [
                ...Arr::except($edition, ['genre', 'isbn']),
                'category_id' => $categories[$edition['genre']],
                'available_quantity' => $edition['quantity'],
                'status' => 'active',
            ]);

            if (! $book->wasRecentlyCreated && $book->title === $edition['title'] && $book->author === $edition['author']
                && ! $book->format && ! $book->pages && ! $book->catalog_rating) {
                $book->update(Arr::only($edition, $metadataFields));
            }
        }
    }
}
