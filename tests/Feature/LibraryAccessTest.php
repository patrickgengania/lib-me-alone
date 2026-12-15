<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\ReadingEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LibraryAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_member_and_admin_return_to_the_same_library_with_appropriate_data(): void
    {
        $book = Book::factory()->create([
            'title' => 'Active sample title',
            'librarian_notes' => 'Private condition notes.',
            'acquisition_price' => '19.99',
        ]);
        Book::factory()->create(['title' => 'Inactive sample title', 'status' => 'inactive']);
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        ReadingEntry::create(['user_id' => $member->id, 'book_id' => $book->id, 'review' => 'Private review.']);
        Borrowing::factory()->for($member)->for($book)->create(['status' => 'borrowed']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Books')
            ->where('auth.user', null)->where('admin', false)->has('books.data', 1)
            ->where('books.data.0.id', $book->id)
            ->missing('books.data.0.librarian_notes')->missing('books.data.0.acquisition_price')
            ->missing('books.data.0.reading_entries')->missing('books.data.0.borrowings'));
        $this->post("/user/books/{$book->id}/borrow")->assertRedirect('/login');

        $this->followingRedirects()->post('/login', ['email' => $member->email, 'password' => 'password'])
            ->assertInertia(fn (Assert $page) => $page->component('Books')
                ->where('auth.user.role', 'user')->where('admin', false)->has('books.data', 1)
                ->where('books.data.0.reading_entries.0.review', 'Private review.')
                ->missing('books.data.0.librarian_notes'));
        $this->followingRedirects()->post('/logout')->assertInertia(fn (Assert $page) => $page
            ->component('Books')->where('auth.user', null)->missing('books.data.0.reading_entries'));

        $this->followingRedirects()->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertInertia(fn (Assert $page) => $page->component('Books')->where('admin', true)->has('books.data', 2)
                ->where('books.data.0.librarian_notes', 'Private condition notes.'));
    }
}
