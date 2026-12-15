<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Book extends Model
{
    use HasFactory, SoftDeletes;

    public const FORMATS = [
        'hardcover' => 'Hardcover',
        'paperback' => 'Paperback',
        'ebook' => 'eBook',
        'audiobook' => 'Audiobook',
    ];

    protected $fillable = [
        'title', 'author', 'isbn', 'description', 'category_id', 'publisher',
        'publication_year', 'quantity', 'available_quantity', 'cover_image', 'status',
        'format', 'pages', 'call_number', 'acquisition_source', 'acquisition_price', 'tags',
        'librarian_notes', 'catalog_rating',
    ];

    protected $hidden = ['librarian_notes'];

    protected $appends = ['cover_url'];

    public function getCoverUrlAttribute(): ?string
    {
        if ($this->cover_image) {
            return Storage::disk('public')->url($this->cover_image);
        }

        $sampleCover = 'images/study-covers/'.$this->isbn.'.jpg';

        return is_file(public_path($sampleCover)) ? '/'.$sampleCover : null;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(Borrowing::class);
    }

    public function readingEntries(): HasMany
    {
        return $this->hasMany(ReadingEntry::class);
    }

    public function scopeSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $term = "%{$search}%";
        $isbn = preg_replace('/[\s-]+/', '', $search);
        $query->where(fn (Builder $books) => $books->where('title', 'like', $term)
            ->orWhere('author', 'like', $term)
            ->orWhere('isbn', 'like', $isbn !== '' ? "%{$isbn}%" : $term)
            ->orWhereHas('category', fn (Builder $categories) => $categories->where('name', 'like', $term)));
    }
}
