<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CirculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_approval_return_and_rejection_keep_inventory_consistent(): void
    {
        $member = User::factory()->create();
        $otherMember = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $bookForm = $book->only(['title', 'author', 'isbn', 'description', 'category_id', 'publisher', 'publication_year', 'status']);

        $this->actingAs($member)->post("/user/books/{$book->id}/borrow")->assertRedirect('/user/borrowings');
        $first = Borrowing::firstOrFail();
        $this->assertSame('pending', $first->status);
        $this->assertEquals(1, $book->fresh()->available_quantity);
        $this->post("/user/books/{$book->id}/borrow")->assertSessionHasErrors('action');

        $this->actingAs($otherMember)->post("/user/books/{$book->id}/borrow")->assertRedirect('/user/borrowings');
        $second = Borrowing::latest('id')->firstOrFail();
        $this->patch("/user/borrowings/{$first->id}/cancel")->assertForbidden();

        $this->actingAs($admin)->patch("/admin/borrowings/{$first->id}/approve")->assertSessionHas('success');
        $first->refresh();
        $this->assertSame('borrowed', $first->status);
        $this->assertSame(today()->toDateString(), $first->approved_date->toDateString());
        $this->assertSame(today()->toDateString(), $first->borrowed_date->toDateString());
        $this->assertSame(today()->addDays(14)->toDateString(), $first->due_date->toDateString());
        $this->assertEquals(0, $book->fresh()->available_quantity);

        $this->patch("/admin/borrowings/{$second->id}/approve")->assertSessionHasErrors('action');
        $this->patch("/admin/borrowings/{$first->id}/approve")->assertSessionHasErrors('action');
        $this->patch("/admin/books/{$book->id}", $bookForm + ['quantity' => 0])->assertSessionHasErrors('quantity');
        $this->delete("/admin/books/{$book->id}")->assertSessionHasErrors('action');

        $this->patch("/admin/borrowings/{$second->id}/reject", [])->assertSessionHasErrors('rejection_reason');
        $this->patch("/admin/borrowings/{$second->id}/reject", ['rejection_reason' => 'All copies are checked out.'])->assertSessionHas('success');
        $this->assertSame('rejected', $second->fresh()->status);
        $this->assertEquals(0, $book->fresh()->available_quantity);

        $this->patch("/admin/borrowings/{$first->id}/return")->assertSessionHas('success');
        $this->patch("/admin/borrowings/{$first->id}/return")->assertSessionHasErrors('action');
        $this->assertSame('returned', $first->fresh()->status);
        $this->assertEquals(1, $book->fresh()->available_quantity);
        $this->delete("/admin/books/{$book->id}")->assertRedirect('/admin/books');
        $this->assertSoftDeleted($book);

        $this->actingAs($member)->get('/user/borrowing-history')->assertInertia(fn (Assert $page) => $page
            ->component('Borrowings')->has('records.data', 1)->where('records.data.0.status', 'returned')
            ->where('records.data.0.book.title', $book->title));
    }

    public function test_approved_loans_move_between_the_members_reading_shelves_on_confirmed_check_in(): void
    {
        [$member, $other] = User::factory()->count(2)->create()->all();
        $admin = User::factory()->create(['role' => 'admin']);
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $this->actingAs($other)->patch("/user/books/{$book->id}/reading", ['status' => 'wishlist'])->assertSessionHas('success');
        $this->actingAs($member)->patch("/user/books/{$book->id}/reading", [
            'status' => 'wishlist', 'rating' => 4, 'review' => 'My notes.',
            'started_on' => '2026-11-03', 'finished_on' => '2026-11-05',
        ])->assertSessionHas('success');
        $this->post("/user/books/{$book->id}/borrow")->assertRedirect('/user/borrowings');
        $loan = Borrowing::sole();
        $this->get('/reading-room')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));

        $this->actingAs($admin)->patch("/admin/borrowings/{$loan->id}/approve")->assertSessionHas('success');
        $this->actingAs($member)->get('/reading-room')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.id', $book->id)
            ->where('books.data.0.reading_entries.0.status', 'reading'));
        $this->patch("/user/borrowings/{$loan->id}/request-return")->assertSessionHas('success');
        $this->get('/reading-room?shelf=finished')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));

        $this->actingAs($admin)->patch("/admin/borrowings/{$loan->id}/return")->assertSessionHas('success');
        $this->actingAs($member)->get('/reading-room')->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
        $this->get('/reading-room?shelf=finished')->assertInertia(fn (Assert $page) => $page
            ->has('books.data', 1)->where('books.data.0.id', $book->id)
            ->where('books.data.0.reading_entries.0.status', 'finished')
            ->where('books.data.0.reading_entries.0.review', 'My notes.')
            ->where('books.data.0.reading_entries.0.rating', 4)
            ->where('books.data.0.reading_entries.0.started_on', '2026-11-03')
            ->where('books.data.0.reading_entries.0.finished_on', '2026-11-05'));
        $this->assertDatabaseHas('reading_entries', ['user_id' => $other->id, 'book_id' => $book->id, 'status' => 'wishlist']);
    }

    public function test_member_cannot_borrow_unavailable_or_inactive_books(): void
    {
        $this->actingAs(User::factory()->create());
        $outOfStock = Book::factory()->create(['available_quantity' => 0, 'quantity' => 0]);
        $inactive = Book::factory()->create(['status' => 'inactive']);
        $this->post("/user/books/{$outOfStock->id}/borrow")->assertSessionHasErrors('action');
        $this->post("/user/books/{$inactive->id}/borrow")->assertSessionHasErrors('action');
        $this->get("/user/books/{$inactive->id}")->assertNotFound();
        $this->assertDatabaseCount('borrowings', 0);
    }

    #[TestWith(['2026-12-18 16:00:00', '2026-12-19', 'returned_early'])]
    #[TestWith(['2026-12-30 15:59:59', '2026-12-30', 'returned_on_time'])]
    #[TestWith(['2026-12-30 16:00:00', '2026-12-31', 'returned_late'])]
    public function test_staff_receipt_completes_a_member_return_once(string $receivedAt, string $returnedDate, string $returnStatus): void
    {
        config(['library.timezone' => 'Asia/Manila']);
        $this->travelTo(Carbon::parse('2026-12-16 15:00:00', 'UTC'));
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $member->id, 'code' => $copy->barcode, 'direction' => 'out'])
            ->assertSessionHas('success');
        $loan = Borrowing::sole();
        $requestUrl = "/user/borrowings/{$loan->id}/request-return";
        $receiptUrl = "/admin/borrowings/{$loan->id}/return";
        $this->travelTo(Carbon::parse($receivedAt, 'UTC')->subHour());

        $this->actingAs(User::factory()->create())->patch($requestUrl)->assertForbidden();
        $this->actingAs($member)->patch($receiptUrl)->assertForbidden();
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('recent.0.id', $loan->id)->where('recent.0.return_requested_at', null));
        $this->from('/user/dashboard')->patch($requestUrl)->assertRedirect('/user/dashboard')->assertSessionHas('success');
        $this->patch($requestUrl)->assertSessionHasErrors(['action' => 'A return has already been requested for this loan.']);
        $loan->refresh();
        $this->assertSame('borrowed', $loan->status);
        $this->assertNull($loan->returned_at);
        $this->assertSame(BookCopy::LOANED, $copy->fresh()->status);
        $this->assertSame(0, (int) $book->fresh()->available_quantity);
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('recent.0.return_requested_at', $loan->return_requested_at->toISOString()));
        $this->get('/user/borrowing-history')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->actingAs($admin)->get('/admin/borrowings?status=return_requested')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.id', $loan->id));

        $this->travelTo(Carbon::parse($receivedAt, 'UTC'));
        $this->patch($receiptUrl)->assertSessionHas('success');
        $this->travel(5)->minutes();
        $this->patch($receiptUrl)->assertSessionHasErrors('action');
        $this->assertSame(BookCopy::AVAILABLE, $copy->fresh()->status);
        $this->assertSame(1, (int) $book->fresh()->available_quantity);
        $this->assertSame($receivedAt, $loan->fresh()->returned_at->toDateTimeString());
        $this->get('/admin/borrowings?status=return_requested')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('stats.return_requested', 0)->where('oldestReturn', null));

        $assertHistory = fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.book.title', $book->title)
            ->where('records.data.0.borrowed_date', '2026-12-16')
            ->where('records.data.0.original_due_date', '2026-12-30')
            ->where('records.data.0.due_date', '2026-12-30')
            ->where('records.data.0.returned_date', $returnedDate)
            ->where('records.data.0.returned_at', Carbon::parse($receivedAt, 'UTC')->toISOString())
            ->where('records.data.0.return_status', $returnStatus);
        $this->get('/admin/borrowing-history?status=returned')->assertInertia($assertHistory);
        $export = $this->get('/admin/exports/borrowing-history')->assertDownload('borrowing-history.csv');
        $this->assertStringContainsString('2026-12-16 23:00:00', $export->streamedContent());
        $this->actingAs($member)->patch($requestUrl)->assertSessionHasErrors(['action' => 'Only an active loan can be returned.']);
        $this->get('/user/borrowing-history')->assertInertia($assertHistory);
        $this->get('/user/borrowings')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page->where('stats.loans', 0)->has('recent', 0));
    }

    public function test_admin_returns_card_and_queue_use_the_time_the_return_was_requested(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $newer = Borrowing::factory()->create([
            'status' => 'borrowed', 'request_date' => '2026-12-01', 'return_requested_at' => '2026-12-19 11:00:00',
        ]);
        $older = Borrowing::factory()->for($member)->for($book)->for($copy, 'copy')->create([
            'status' => 'borrowed', 'request_date' => '2026-12-02', 'return_requested_at' => '2026-12-18 10:00:00',
        ]);
        Borrowing::factory()->create(['status' => 'returned', 'return_requested_at' => '2026-12-17 09:00:00']);
        Borrowing::factory()->create(['status' => 'borrowed']);

        $this->actingAs($admin)->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('stats.return_requested', 2)->where('oldestReturn', '2026-12-18 10:00:00'));
        $this->get('/admin/borrowings?status=return_requested&sort=oldest')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 2)->where('records.data.0.id', $older->id)->where('records.data.1.id', $newer->id)
            ->where('records.data.0.book.title', $book->title)->where('records.data.0.user.name', $member->name)
            ->where('records.data.0.copy.barcode', $copy->barcode));
        $this->get('/admin/borrowings?status=return_requested&sort=newest')->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.id', $newer->id));
    }

    public function test_history_preserves_the_original_due_date_after_renewal(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 16:00:00', 'UTC'));
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $desk = ['member_id' => $member->id, 'code' => $book->isbn];
        $this->actingAs($admin)->post('/admin/desk', $desk + ['direction' => 'out'])->assertSessionHas('success');
        $this->assertDatabaseHas('reading_entries', ['user_id' => $member->id, 'book_id' => $book->id, 'status' => 'reading']);
        $loan = Borrowing::sole();
        $this->actingAs($member)->patch("/user/borrowings/{$loan->id}/renew")->assertSessionHas('success');
        $this->travelTo(Carbon::parse('2027-01-02 16:00:00', 'UTC'));
        $this->actingAs($admin)->post('/admin/desk', $desk + ['direction' => 'in'])->assertSessionHas('success');
        $this->assertDatabaseHas('reading_entries', ['user_id' => $member->id, 'book_id' => $book->id, 'status' => 'finished']);

        $this->actingAs($member)->get('/user/borrowing-history')->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.original_due_date', '2026-12-30')
            ->where('records.data.0.due_date', '2027-01-13')
            ->where('records.data.0.return_status', 'returned_early'));
    }

    public function test_member_can_cancel_only_their_own_pending_request(): void
    {
        $record = Borrowing::factory()->create();
        $url = "/user/borrowings/{$record->id}/cancel";

        $this->actingAs(User::factory()->create())->patch($url)->assertForbidden();
        $this->actingAs($record->user)->patch($url)->assertSessionHas('success');
        $this->patch($url)->assertSessionHasErrors('action');
        $this->assertSame('cancelled', $record->fresh()->status);
    }

    public function test_overdue_filter_is_scoped_to_current_member(): void
    {
        $member = User::factory()->create();
        $overdue = Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => today()->subDay()]);
        Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => today()]);
        Borrowing::factory()->create(['status' => 'borrowed', 'due_date' => today()->subDays(2)]);

        $this->actingAs($member)->get('/user/borrowings?status=overdue&sort=due')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $overdue->id));
    }
}
