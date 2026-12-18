<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\FinePayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CopyAndFineOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_mark_copies_missing_retire_an_exact_barcode_and_recover_a_lost_loan_copy(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['quantity' => 2, 'available_quantity' => 2]);
        [$first, $second] = $book->copies()->orderBy('id')->get()->all();

        $this->actingAs($member)->patch($this->copyPath($first), ['status' => 'Missing', 'reason' => 'Shelf count'])
            ->assertForbidden();
        $this->actingAs($admin)->patch($this->copyPath($first), ['status' => 'Missing', 'reason' => 'Shelf count'])
            ->assertSessionHas('success');
        $this->assertEquals(1, $book->fresh()->available_quantity);
        $this->assertSame(BookCopy::AVAILABLE, $second->fresh()->status);
        $this->post('/admin/desk', ['member_id' => $member->id, 'code' => $first->barcode, 'direction' => 'out'])
            ->assertSessionHasErrors('action');

        $this->patch($this->copyPath($second), ['status' => 'Retired', 'reason' => 'Outdated edition'])
            ->assertSessionHas('success');
        $this->assertSame(BookCopy::RETIRED, $second->fresh()->status);
        $this->assertSame(BookCopy::MISSING, $first->fresh()->status);
        $this->assertEquals(1, $book->fresh()->quantity);
        $this->assertEquals(0, $book->fresh()->available_quantity);
        $this->get("/admin/books/{$book->id}?q=".urlencode($second->barcode))
            ->assertInertia(fn (Assert $page) => $page->has('copies.data', 1)->where('copies.data.0.status', 'Retired'));
        $metadata = $book->only(['title', 'author', 'isbn', 'description', 'category_id', 'publisher', 'publication_year', 'status']);
        $this->patch("/admin/books/{$book->id}", $metadata + ['quantity' => 3, 'expected_quantity' => 2])->assertSessionHasErrors('quantity');
        $this->patch("/admin/books/{$book->id}", $metadata)->assertSessionHas('success');
        $this->assertEquals(1, $book->fresh()->quantity);
        $this->assertDatabaseCount('book_copies', 2);

        $this->patch($this->copyPath($first), ['status' => 'Available', 'reason' => 'Found on another shelf'])
            ->assertSessionHas('success');
        $this->checkOut($member, $first->barcode);
        $this->travel(16)->days();
        $this->patch($this->copyPath($first), ['status' => 'Retired', 'reason' => 'Still on loan'])
            ->assertSessionHasErrors('action');
        $this->patch($this->copyPath($first), ['status' => 'Lost', 'reason' => 'Reported by member'])
            ->assertSessionHas('success');

        $loan = Borrowing::sole();
        $this->assertSame('lost', $loan->status);
        $this->assertSame('0.50', $loan->fine_amount);
        $this->assertNull($loan->returned_date);
        $this->assertSame(BookCopy::LOST, $first->fresh()->status);
        $this->actingAs($member)->get('/user/borrowing-history?status=lost')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.status', 'lost'));

        $this->actingAs($admin)->patch($this->copyPath($first), ['status' => 'Available', 'reason' => 'Found by borrower'])
            ->assertSessionHas('success');
        $this->assertEquals(1, $book->fresh()->available_quantity);
        $this->assertSame('lost', $loan->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $admin->id, 'description' => "Copy {$first->barcode}: Lost to Available. Found by borrower"]);
    }

    public function test_a_missing_pickup_copy_keeps_the_member_in_line_and_can_be_reallocated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$borrower, $waiting] = User::factory()->count(2)->create()->all();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $this->actingAs($admin);
        $this->checkOut($borrower, $copy->barcode);
        $this->actingAs($waiting)->post("/user/books/{$book->id}/hold")->assertSessionHas('success');
        $hold = $book->holds()->sole();

        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $borrower->id, 'code' => $copy->barcode, 'direction' => 'in'])
            ->assertSessionHas('success');
        $this->assertSame($copy->id, $hold->fresh()->book_copy_id);
        $this->patch($this->copyPath($copy), ['status' => 'Missing', 'reason' => 'Absent from pickup desk'])
            ->assertSessionHas('success');
        $this->assertNull($hold->fresh()->book_copy_id);
        $this->assertNull($hold->fresh()->pickup_deadline);
        $this->patch($this->copyPath($copy), ['status' => 'Available', 'reason' => 'Located at the desk'])
            ->assertSessionHas('success');
        $this->assertSame($copy->id, $hold->fresh()->book_copy_id);
        $this->assertEquals(0, $book->fresh()->available_quantity);
    }

    public function test_a_member_at_the_loan_limit_cannot_check_out_through_either_staff_entry_point(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        [$first, $second, $third] = Book::factory()->count(3)->create()->all();
        $this->actingAs($admin);
        $this->saveLimits(1, '10.00');
        $this->checkOut($member, $first->isbn);
        $loan = Borrowing::sole();
        $this->actingAs($member)->post("/user/books/{$second->id}/borrow")->assertSessionHas('success');
        $request = Borrowing::where('book_id', $second->id)->sole();

        $this->actingAs($admin)->patch("/admin/borrowings/{$request->id}/approve")
            ->assertSessionHasErrors(['action' => 'This member has reached the limit of 1 active loans.']);
        $this->post('/admin/desk', ['member_id' => $member->id, 'code' => $third->isbn, 'direction' => 'out'])
            ->assertSessionHasErrors('action');
        $this->assertDatabaseCount('borrowings', 2);
        $this->assertSame('pending', $request->fresh()->status);

        $this->patch("/admin/borrowings/{$loan->id}/return")->assertSessionHas('success');
        $this->patch("/admin/borrowings/{$request->id}/approve")->assertSessionHas('success');
    }

    public function test_staff_record_partial_payments_once_and_members_see_private_receipts_and_balances(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'admin']);
        [$member, $other] = User::factory()->count(2)->create()->all();
        [$first, $second] = Book::factory()->count(2)->create()->all();
        $this->actingAs($admin);
        $this->saveLimits(5, '1.00');
        $this->checkOut($member, $first->isbn);
        $loan = Borrowing::sole();
        $this->travel(16)->days();

        $this->actingAs($member)->get('/user/fines')->assertInertia(fn (Assert $page) => $page->where('balance', 200));
        $data = ['amount' => '1.01', 'method' => 'cash', 'reference' => 'Desk slip', 'submission_key' => (string) Str::uuid()];
        $path = "/admin/borrowings/{$loan->id}/payments";
        $this->post($path, $data)->assertForbidden();
        $this->actingAs($admin)->post('/admin/desk', ['member_id' => $member->id, 'code' => $second->isbn, 'direction' => 'out'])
            ->assertSessionHasErrors(['action' => 'This member owes ₱2.00. The checkout limit is ₱1.00.'])
            ->assertSessionHas('checkoutResolution.url', "/admin/users/{$member->id}#member-loans");
        $this->getJson('/admin/desk/preview?'.http_build_query(['member_id' => $member->id, 'code' => $second->isbn, 'direction' => 'out']))
            ->assertUnprocessable()->assertJsonPath('errors.action.0', 'This member owes ₱2.00. The checkout limit is ₱1.00.')
            ->assertJsonPath('resolution.url', "/admin/users/{$member->id}#member-loans");

        $this->post($path, ['amount' => '2.01'] + $data)->assertSessionHasErrors('amount');
        $this->post($path, $data)->assertSessionHas('success');
        $payment = FinePayment::sole();
        $receipt = "/fine-receipts/{$payment->id}";
        $this->post($path, $data)->assertRedirect($receipt);
        $this->assertDatabaseCount('fine_payments', 1);
        $this->assertSame(101, $payment->amount_cents);
        $this->assertSame(99, $payment->balance_after_cents);
        $this->checkOut($member, $second->isbn);

        $this->actingAs($other)->get($receipt)->assertNotFound();
        $this->actingAs($member)->get($receipt)->assertInertia(fn (Assert $page) => $page->where('receipt.amount_cents', 101)->missing('receipt.submission_key'));
        $this->get('/user/fines')->assertInertia(fn (Assert $page) => $page->where('balance', 99)
            ->where('loans.data.0.fine_payments.0.id', $payment->id));

        $this->actingAs($admin)->patch("/admin/borrowings/{$loan->id}/waive")->assertSessionHas('success');
        $this->get("/admin/users/{$member->id}")->assertInertia(fn (Assert $page) => $page->where('balance', 0));
        $this->assertDatabaseCount('fine_payments', 1);
        $this->assertSame(99, $loan->fresh()->fine_waived_cents);

        $this->saveLimits(5, '1.00', '8.00');
        $this->travel(1)->day();
        $this->actingAs($member)->get('/user/fines')->assertInertia(fn (Assert $page) => $page->where('balance', 100));
    }

    private function saveLimits(int $loans, string $balance, string $rate = '1.00'): void
    {
        $this->patch('/admin/settings', [
            'loan_days' => 14, 'max_renewals' => 2, 'hold_pickup_hours' => 48, 'daily_fine_rate' => $rate,
            'max_active_loans' => $loans, 'max_outstanding_fine' => $balance,
        ])->assertSessionHas('success');
    }

    private function checkOut(User $member, string $code): void
    {
        $this->post('/admin/desk', ['member_id' => $member->id, 'code' => $code, 'direction' => 'out'])
            ->assertSessionHas('success');
    }

    private function copyPath(BookCopy $copy): string
    {
        return "/admin/books/{$copy->book_id}/copies/{$copy->id}/status";
    }
}
