<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StudyCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_status_rating_and_review_are_private_and_filterable(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->create(['format' => 'paperback', 'catalog_rating' => 4]);
        $url = "/user/books/{$book->id}/reading";

        $this->actingAs($member)->from('/user/books')->patch($url, [
            'status' => 'finished', 'rating' => 5, 'review' => 'A private review.',
            'started_on' => '2026-06-05', 'finished_on' => '2026-06-10',
        ])->assertRedirect('/user/books')->assertSessionHas('success');

        $this->get('/user/books?show=finished&format=paperback&stars=5')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.id', $book->id)
            ->where('books.data.0.reading_entries.0.review', 'A private review.')
            ->where('books.data.0.reading_entries.0.finished_on', '2026-06-10'));
        $this->get('/user/books?stars=4')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
        $this->actingAs($other)->get('/user/books?stars=4')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->has('books.data.0.reading_entries', 0));

        $this->actingAs($member)->patch($url, ['status' => 'wishlist'])->assertSessionHas('success');
        $this->assertDatabaseHas('reading_entries', ['user_id' => $member->id, 'book_id' => $book->id, 'status' => 'wishlist', 'rating' => null]);
        $this->assertDatabaseCount('reading_entries', 1);
    }

    public function test_librarian_notes_and_loan_borrowers_are_only_visible_to_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $borrower = User::factory()->create();
        $guestMember = User::factory()->create();
        $book = Book::factory()->create();
        $loan = Borrowing::factory()->for($book)->for($borrower)->create(['status' => 'borrowed', 'due_date' => '2026-06-20']);

        $this->actingAs($guestMember)->patch("/admin/books/{$book->id}/notes", ['librarian_notes' => 'Private note.'])->assertForbidden();
        $this->actingAs($admin)->patch("/admin/books/{$book->id}/notes", ['librarian_notes' => 'Private note.'])->assertSessionHas('success');
        $this->get('/admin/books?show=checked_out')->assertInertia(fn (Assert $page) => $page
            ->where('books.data.0.librarian_notes', 'Private note.')
            ->where('books.data.0.borrowings.0.user.name', $borrower->name));
        $this->actingAs($guestMember)->get('/user/books')->assertInertia(fn (Assert $page) => $page
            ->missing('books.data.0.librarian_notes')->has('books.data.0.borrowings', 0));
        $this->actingAs($borrower)->get('/user/books?show=checked_out')->assertInertia(fn (Assert $page) => $page
            ->where('books.data.0.borrowings.0.id', $loan->id)->missing('books.data.0.borrowings.0.user'));
    }

    public function test_reading_dates_and_ratings_are_validated(): void
    {
        $book = Book::factory()->create();
        $this->actingAs(User::factory()->create())->from('/user/books')->patch("/user/books/{$book->id}/reading", [
            'rating' => 6, 'started_on' => '2026-06-11', 'finished_on' => '2026-06-10', 'status' => 'unknown',
        ])->assertSessionHasErrors(['rating', 'finished_on', 'status']);
        $this->assertDatabaseEmpty('reading_entries');
    }

    public function test_reading_room_lists_are_private_and_follow_existing_reading_statuses(): void
    {
        [$member, $other] = User::factory()->count(2)->create()->all();
        [$current, $finished] = Book::factory()->count(2)->create()->all();

        $this->get('/reading-room')->assertRedirect('/login');
        $this->actingAs($member)->patch("/user/books/{$current->id}/reading", ['status' => 'reading'])->assertSessionHas('success');
        $this->patch("/user/books/{$finished->id}/reading", ['status' => 'finished', 'review' => 'My finished book.'])->assertSessionHas('success');
        $this->patch("/user/books/{$finished->id}/saved", ['list' => 'favorite', 'enabled' => true])->assertSessionHas('success');
        $this->patch("/user/books/{$current->id}/saved", ['list' => 'reading_list', 'enabled' => true])->assertSessionHas('success');

        $this->get('/reading-room')->assertInertia(fn (Assert $page) => $page->component('ReadingRoom')
            ->where('shelf', 'reading')->has('books.data', 1)->where('books.data.0.id', $current->id)
            ->where('books.data.0.is_on_reading_list', true));
        $this->get('/reading-room?shelf=finished')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.reading_entries.0.review', 'My finished book.'));
        $this->get('/reading-room?shelf=favorites')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.id', $finished->id)->where('books.data.0.is_favorite', true));

        $this->actingAs($other)->get('/reading-room?shelf=favorites')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
        $this->get('/reading-room?shelf=finished')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
    }

    public function test_staff_can_manage_their_own_reading_lists_without_exposing_them_to_members(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['status' => 'inactive']);

        $this->actingAs($admin)->patch("/admin/books/{$book->id}/saved", ['list' => 'favorite', 'enabled' => true])
            ->assertSessionHas('success');
        $this->get('/admin/books?show=favorites')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.id', $book->id)->where('books.data.0.is_favorite', true));
        $this->get('/reading-room?shelf=favorites')->assertInertia(fn (Assert $page) => $page
            ->where('catalogUrl', '/admin/books')->has('books.data', 1));

        $this->actingAs($member)->patch("/admin/books/{$book->id}/saved", ['list' => 'favorite', 'enabled' => true])
            ->assertForbidden();
        $this->get('/reading-room?shelf=favorites')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
    }
}
