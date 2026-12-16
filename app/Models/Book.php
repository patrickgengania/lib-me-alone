<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Book extends Model
{
    use HasFactory, SoftDeletes;

    public const FORMATS = [
        'hardcover' => 'Hardcover',
        'paperback' => 'Paperback',
        'ebook' => 'eBook',
        'audiobook' => 'Audiobook',
    ];

    public const SAVED_SHELVES = ['favorites' => 'favorite', 'reading_list' => 'reading_list'];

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

    protected static function booted(): void
    {
        static::created(fn (Book $book) => $book->addCopies($book->quantity ?? 0));
    }

    public function copies(): HasMany
    {
        return $this->hasMany(BookCopy::class);
    }

    public function holds(): HasMany
    {
        return $this->hasMany(BookHold::class);
    }

    public function addCopies(int $quantity): void
    {
        while ($quantity > 0) {
            $batch = min(250, $quantity);
            $now = now();
            $rows = [];
            for ($index = 0; $index < $batch; $index++) {
                $rows[] = ['book_id' => $this->id, 'barcode' => 'COPY-'.Str::ulid(),
                    'created_at' => $now, 'updated_at' => $now];
            }
            BookCopy::insert($rows);
            $quantity -= $batch;
        }
    }

    public function syncAvailability(): void
    {
        $this->update([
            'quantity' => $this->copies()->where('status', '!=', BookCopy::RETIRED)->count(),
            'available_quantity' => $this->copies()->lendable()->count(),
        ]);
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

    public function readersWhoSaved(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'member_books');
    }

    public function scopeOnReadingShelf(Builder $query, int $reader, string $shelf): void
    {
        if (isset(self::SAVED_SHELVES[$shelf])) {
            $flag = self::SAVED_SHELVES[$shelf];
            $query->whereHas('readersWhoSaved', fn ($users) => $users->whereKey($reader)->where("member_books.{$flag}", true));

            return;
        }

        $query->whereHas('readingEntries', fn ($entries) => $entries->where('user_id', $reader)->where('status', $shelf));
    }

    public function scopeWithReadingLists(Builder $query, int $reader): void
    {
        $query->withExists([
            'readersWhoSaved as is_favorite' => fn ($users) => $users->whereKey($reader)->where('member_books.favorite', true),
            'readersWhoSaved as is_on_reading_list' => fn ($users) => $users->whereKey($reader)->where('member_books.reading_list', true),
        ]);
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
