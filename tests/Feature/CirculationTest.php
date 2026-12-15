<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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
