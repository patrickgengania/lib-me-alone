<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LibraryOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_desk_checkout_allocates_copies_and_returns_advance_holds_in_order(): void
    {
        $this->travelTo(now()->startOfDay());
        $admin = User::factory()->create(['role' => 'admin']);
        [$borrower, $first, $second] = User::factory()->count(3)->create()->all();
        $title = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $title->copies()->sole();
        $this->actingAs($admin)->patch('/admin/settings', [
            'loan_days' => 7, 'max_renewals' => 1, 'hold_pickup_hours' => 12, 'daily_fine_rate' => '1.50',
        ])->assertSessionHas('success');
        $this->post('/admin/desk', ['member_id' => $borrower->id, 'code' => $copy->barcode, 'direction' => 'out'])
            ->assertSessionHas('success');
        $loan = Borrowing::sole();
        $this->assertSame($copy->id, $loan->book_copy_id);
        $this->assertSame(today()->addWeek()->toDateString(), $loan->due_date->toDateString());
        $this->assertSame('On Loan', $copy->fresh()->status);

        $this->actingAs($borrower)->patch("/user/borrowings/{$loan->id}/renew")->assertSessionHas('success');
        $this->patch("/user/borrowings/{$loan->id}/renew")->assertSessionHasErrors('action');
        $this->assertSame(1, $loan->fresh()->renewals);

        foreach ([$first, $second] as $member) {
            $this->actingAs($member)->post("/user/books/{$title->id}/hold")->assertSessionHas('success');
        }
        $this->get("/user/books/{$title->id}")->assertInertia(fn (Assert $page) => $page->where('hold.position', 2));
        $this->get('/user/borrowings')->assertInertia(fn (Assert $page) => $page->where('holds.0.position', 2));

        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $borrower->id, 'code' => $title->isbn, 'direction' => 'in'])
            ->assertSessionHas('success');
        $this->assertSame('On Hold', $copy->fresh()->status);
        $this->assertEquals(0, $title->fresh()->available_quantity);
        $this->assertDatabaseHas('book_holds', ['user_id' => $first->id, 'book_copy_id' => $copy->id]);
        $this->assertDatabaseHas('library_notifications', ['user_id' => $first->id, 'message' => "{$title->title} is ready for pickup."]);

        $this->travel(13)->hours();
        $this->artisan('library:maintain')->assertSuccessful();
        $this->assertDatabaseMissing('book_holds', ['user_id' => $first->id]);
        $this->assertDatabaseHas('book_holds', ['user_id' => $second->id, 'book_copy_id' => $copy->id]);
        $this->post('/admin/desk', ['member_id' => $first->id, 'code' => $copy->barcode, 'direction' => 'out'])
            ->assertSessionHasErrors('action');
        $this->post('/admin/desk', ['member_id' => $second->id, 'code' => $copy->barcode, 'direction' => 'out'])
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('book_holds', ['user_id' => $second->id]);
    }

    public function test_overdue_notifications_are_deduplicated_and_staff_can_waive_fines(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $title = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $member->id, 'code' => $title->isbn, 'direction' => 'out'])
            ->assertSessionHas('success');
        $this->travel(16)->days();
        $this->artisan('library:maintain')->assertSuccessful();
        $this->artisan('library:maintain')->assertSuccessful();
        $this->assertDatabaseCount('library_notifications', 2);
        $loan = Borrowing::sole();
        $this->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page->where('stats.overdue', 1)->has('activity', 1));
        $this->get("/admin/users/{$member->id}")->assertInertia(fn (Assert $page) => $page->where('loans.data.0.fine', 0.5));
        $this->patch("/admin/borrowings/{$loan->id}/waive")->assertSessionHas('success');
        $this->assertNotNull($loan->fresh()->fine_waived_at);
        $this->get('/admin/exports/overdue')->assertDownload('overdue.csv');

        $this->actingAs($member)->get('/admin/exports/overdue')->assertForbidden();
        $this->patch('/notifications')->assertRedirect();
        $this->get('/notifications')->assertInertia(fn (Assert $page) => $page->where('unreadNotifications', 0)
            ->has('notifications.data', 2));
    }

    public function test_active_hold_blocks_renewal_and_damaged_copy_releases_only_after_repair(): void
    {
        [$borrower, $waiting] = User::factory()->count(2)->create()->all();
        $admin = User::factory()->create(['role' => 'admin']);
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $borrower->id, 'code' => $copy->barcode, 'direction' => 'out'])
            ->assertSessionHas('success');
        $loan = Borrowing::sole();
        $this->actingAs($waiting)->post("/user/books/{$book->id}/hold")->assertSessionHas('success');
        $this->actingAs($borrower)->patch("/user/borrowings/{$loan->id}/renew")->assertSessionHasErrors('action');
        $this->assertSame(0, $loan->fresh()->renewals);

        $this->actingAs($admin)->patch("/admin/books/{$book->id}/copies/{$copy->id}", [
            'barcode' => $copy->barcode, 'condition' => 'Repair',
        ])->assertSessionHas('success');
        $this->patch("/admin/borrowings/{$loan->id}/return")->assertSessionHas('success');
        $this->assertDatabaseHas('book_holds', ['user_id' => $waiting->id, 'book_copy_id' => null]);
        $this->assertEquals(0, $book->fresh()->available_quantity);
        $this->patch("/admin/books/{$book->id}/copies/{$copy->id}", [
            'barcode' => $copy->barcode, 'condition' => 'Good', 'shelf_location' => 'A-12',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('book_holds', ['user_id' => $waiting->id, 'book_copy_id' => $copy->id]);
        $this->assertSame('A-12', $copy->fresh()->shelf_location);
    }

    public function test_csv_import_skips_duplicate_isbns_and_titles_and_creates_copies(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::factory()->create();
        $header = 'isbn,title,author,publisher,publication_year,description,category_id,quantity';
        $csv = implode("\n", [
            $header, "9780000000001,Desk handbook,A Writer,A Press,2020,Description,{$category->id},2",
            "9780000000001,Duplicate ISBN,A Writer,A Press,2020,Description,{$category->id},1",
            "9780000000002,desk handbook,A Writer,A Press,2020,Description,{$category->id},1",
        ]);
        $this->actingAs($admin)->post('/admin/books/import', ['catalog' => UploadedFile::fake()->createWithContent('catalog.csv', $csv)])
            ->assertSessionHas('success', 'Imported 1 titles. Skipped 2 duplicates.');
        $this->assertDatabaseCount('books', 1);
        $this->assertDatabaseCount('book_copies', 2);
        $this->get('/admin/exports/inventory')->assertDownload('inventory.csv');
    }

    public function test_isbn_lookup_falls_back_to_open_library(): void
    {
        config(['services.google_books.key' => null]);
        Http::fake(['https://openlibrary.org/api/books*' => Http::response([
            'ISBN:9780000000001' => ['title' => 'Desk Handbook', 'publish_date' => 'May 2020',
                'authors' => [['name' => 'A Writer']], 'publishers' => [['name' => 'A Press']]],
        ])]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->getJson('/admin/books/isbn-lookup?isbn=978-0000000001')
            ->assertOk()->assertJsonPath('title', 'Desk Handbook')->assertJsonPath('publication_year', '2020');
    }

    public function test_member_lists_searches_and_availability_alerts_are_private(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$member, $other] = User::factory()->count(2)->create()->all();
        $book = Book::factory()->create(['quantity' => 0, 'available_quantity' => 0]);
        $this->actingAs($member)->patch("/user/books/{$book->id}/saved", ['list' => 'favorite', 'enabled' => true])->assertSessionHas('success');
        $this->patch("/user/books/{$book->id}/saved", ['list' => 'reading_list', 'enabled' => true])->assertSessionHas('success');
        $this->patch("/user/books/{$book->id}/saved", ['list' => 'availability_alert', 'enabled' => true])->assertSessionHas('success');
        $this->post('/user/saved-searches', ['name' => 'My search', 'show' => 'favorites'])->assertSessionHas('success');
        $this->get('/user/books?show=favorites')->assertInertia(fn (Assert $page) => $page->has('books.data', 1)->has('savedSearches', 1));
        $this->actingAs($other)->get('/user/books?show=reading_list')
            ->assertInertia(fn (Assert $page) => $page->has('books.data', 0)->has('savedSearches', 0));

        $this->actingAs($admin)->patch("/admin/books/{$book->id}", $book->only([
            'isbn', 'title', 'author', 'publisher', 'publication_year', 'description', 'category_id', 'status',
        ]) + ['quantity' => 1])->assertSessionHas('success');
        $this->assertDatabaseHas('library_notifications', ['user_id' => $member->id, 'message' => "{$book->title} is available."]);
        $this->assertDatabaseHas('member_books', ['user_id' => $member->id, 'availability_alert' => false, 'reading_list' => true]);
    }
}
