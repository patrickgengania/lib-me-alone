<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LibraryOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_dashboard_prioritizes_overdue_and_upcoming_loans_and_shows_the_members_fine_balance(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 12:00:00', 'UTC'));
        [$member, $other] = User::factory()->count(2)->create()->all();
        $overdue = Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => '2026-12-16']);
        $renewable = Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => '2026-12-18']);
        $held = Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => '2026-12-19']);
        $held->book->holds()->create(['user_id' => $other->id]);
        Borrowing::factory()->for($member)->create(['status' => 'returned', 'fine_amount' => '1.50']);
        Borrowing::factory()->for($member)->create(['status' => 'borrowed', 'due_date' => '2026-12-25']);
        Borrowing::factory()->for($other)->create(['status' => 'borrowed', 'due_date' => '2026-12-10']);

        $this->actingAs($member)->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('needsAttention.overdue', 1)->where('needsAttention.overdue.0.id', $overdue->id)
            ->where('needsAttention.overdue.0.overdue_days', 2)
            ->has('needsAttention.dueSoon', 2)->where('needsAttention.dueSoon.0.id', $renewable->id)
            ->where('needsAttention.dueSoon.0.can_renew', true)
            ->where('needsAttention.dueSoon.1.id', $held->id)->where('needsAttention.dueSoon.1.can_renew', false)
            ->where('needsAttention.fineBalance', 200));
        $this->from('/user/dashboard')->patch("/user/borrowings/{$renewable->id}/renew")->assertRedirect('/user/dashboard')->assertSessionHas('success');
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('needsAttention.dueSoon', 1)->where('needsAttention.dueSoon.0.id', $held->id));
    }

    public function test_quick_desk_previews_and_confirms_the_same_copy_and_due_date(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'admin']);
        [$member, $other] = User::factory()->count(2)->create()->all();
        $book = Book::factory()->create(['quantity' => 2, 'available_quantity' => 2]);
        [$first, $second] = $book->copies()->orderBy('id')->get()->all();
        $checkout = ['member_id' => strtolower($member->libraryCardNumber()), 'code' => $book->isbn, 'direction' => 'out'];
        $previewUrl = '/admin/desk/preview?'.http_build_query($checkout);
        $this->actingAs($member)->getJson($previewUrl)->assertForbidden();

        $preview = $this->actingAs($admin)->getJson($previewUrl)->assertOk()
            ->assertJsonPath('member_name', $member->name)->assertJsonPath('book_title', $book->title)
            ->assertJsonPath('library_card_number', $member->libraryCardNumber())
            ->assertJsonPath('barcode', $first->barcode)->assertJsonPath('due_date', today()->addDays(14)->toDateString())->json();
        $this->getJson('/admin/desk/preview?'.http_build_query(['member_id' => $admin->libraryCardNumber()] + $checkout))
            ->assertUnprocessable()->assertJsonValidationErrors('member_id');
        $this->assertDatabaseEmpty('borrowings');
        $this->assertSame(2, (int) $book->fresh()->available_quantity);

        $this->post('/admin/desk', ['member_id' => $other->id, 'code' => $first->barcode, 'direction' => 'out'])->assertSessionHas('success');
        $previewFields = ['copy_id', 'barcode', 'due_date', 'loan_id'];
        $this->post('/admin/desk', $checkout + ['preview' => array_intersect_key($preview, array_flip($previewFields))])
            ->assertSessionHasErrors(['action' => 'This copy is already on loan.'])
            ->assertSessionHas('checkoutResolution.url', "/admin/books/{$book->id}#physical-copies");
        $this->assertSame(BookCopy::AVAILABLE, $second->fresh()->status);
        $this->assertDatabaseMissing('borrowings', ['user_id' => $member->id]);

        $preview = $this->getJson($previewUrl)->assertOk()->assertJsonPath('barcode', $second->barcode)->json();
        $this->post('/admin/desk', $checkout + ['preview' => array_intersect_key($preview, array_flip($previewFields))])->assertSessionHas('success');
        $loan = Borrowing::where('user_id', $member->id)->sole();
        $this->assertSame($second->id, $loan->book_copy_id);
        $this->get('/admin/borrowings?q='.$member->libraryCardNumber())
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.data.0.id', $loan->id));

        $checkin = array_replace($checkout, ['direction' => 'in']);
        $checkinUrl = '/admin/desk/preview?'.http_build_query($checkin);
        $preview = $this->getJson($checkinUrl)->assertOk()->assertJsonPath('barcode', $second->barcode)
            ->assertJsonPath('due_date', $loan->due_date->toDateString())->assertJsonPath('loan_id', $loan->id)->json();
        $this->assertSame('borrowed', $loan->fresh()->status);
        $this->actingAs($member)->patch("/user/borrowings/{$loan->id}/renew")->assertSessionHas('success');
        $this->actingAs($admin)->post('/admin/desk', $checkin + ['preview' => array_intersect_key($preview, array_flip($previewFields))])
            ->assertSessionHasErrors('action');
        $preview = $this->getJson($checkinUrl)->assertOk()->json();
        $this->post('/admin/desk', $checkin + ['preview' => array_intersect_key($preview, array_flip($previewFields))])
            ->assertSessionHas('success')->assertSessionHas('checkinResult.destination', 'Assign a shelf location before reshelving.');
        $this->assertSame('returned', $loan->fresh()->status);
    }

    public function test_quick_desk_sends_a_damaged_return_to_condition_review(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $desk = ['member_id' => $member->id, 'code' => $copy->barcode];
        $this->actingAs($admin)->post('/admin/desk', $desk + ['direction' => 'out'])->assertSessionHas('success');
        $copy->update(['condition' => 'Damaged', 'shelf_location' => 'Bay 12']);

        $this->post('/admin/desk', $desk + ['direction' => 'in'])->assertSessionHas('success')
            ->assertSessionHas('checkinResult.destination', 'Set aside for condition review.');
        $this->assertSame(0, (int) $book->fresh()->available_quantity);
    }

    public function test_quick_desk_preview_resolves_copy_priority_without_saving_hold_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        [$waiting, $other] = User::factory()->count(2)->create()->all();
        $book = Book::factory()->create(['quantity' => 0, 'available_quantity' => 0]);
        $this->actingAs($waiting)->post("/user/books/{$book->id}/hold")->assertSessionHas('success');
        $book->addCopies(1);
        $copy = $book->copies()->sole();
        $params = ['code' => $book->isbn, 'direction' => 'out'];

        $this->actingAs($admin)->getJson('/admin/desk/preview?'.http_build_query([
            'code' => $copy->barcode, 'direction' => 'out', 'member_id' => $other->id,
        ]))->assertUnprocessable()->assertJsonPath('errors.action.0', 'This copy is reserved for another member.')
            ->assertJsonPath('resolution.url', "/admin/books/{$book->id}#book-holds");
        $this->getJson('/admin/desk/preview?'.http_build_query($params + ['member_id' => $waiting->id]))
            ->assertOk()->assertJsonPath('barcode', $copy->barcode);
        $this->assertDatabaseHas('book_holds', ['user_id' => $waiting->id, 'book_copy_id' => null]);
        $this->assertDatabaseEmpty('library_notifications');
        $this->assertDatabaseEmpty('borrowings');
        $this->assertSame(BookCopy::AVAILABLE, $copy->fresh()->status);
    }

    public function test_quick_desk_links_to_the_copy_record_when_a_scanned_copy_is_in_repair(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $copy->update(['condition' => 'Repair']);

        $this->actingAs($admin)->getJson('/admin/desk/preview?'.http_build_query([
            'code' => $copy->barcode, 'direction' => 'out', 'member_id' => $member->id,
        ]))->assertUnprocessable()->assertJsonPath('errors.action.0', 'This copy is in repair.')
            ->assertJsonPath('resolution.url', "/admin/books/{$book->id}#physical-copies");
    }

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
            ->assertSessionHas('checkinResult.destination', 'Set aside at the pickup desk for the waiting member.');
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

    public function test_members_manage_only_their_reservations_and_cancelling_a_pickup_advances_the_queue(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'admin']);
        [$borrower, $first, $second] = User::factory()->count(3)->create()->all();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $reserve = "/user/books/{$book->id}/hold";
        $desk = ['member_id' => $borrower->id, 'code' => $copy->barcode];
        $this->get('/user/reservations')->assertRedirect('/login');
        $this->actingAs($admin)->get('/user/reservations')->assertForbidden();
        $this->post('/admin/desk', $desk + ['direction' => 'out'])->assertSessionHas('success');

        $this->actingAs($first)->post($reserve)->assertSessionHas('success');
        $this->post($reserve)->assertSessionHas('success');
        $this->actingAs($second)->post($reserve)->assertSessionHas('success');
        $this->get('/user/reservations')->assertInertia(fn (Assert $page) => $page->component('Reservations')
            ->has('reservations.data', 1)->where('reservations.data.0.book.id', $book->id)
            ->where('reservations.data.0.position', 2)->where('reservations.data.0.status', 'waiting'));
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page->has('readyPickups', 0));
        $this->actingAs($borrower)->delete($reserve);
        $this->assertDatabaseCount('book_holds', 2);
        $this->actingAs($admin)->post('/admin/desk', $desk + ['direction' => 'in'])->assertSessionHas('success');
        $this->actingAs($first)->get('/user/reservations')->assertInertia(fn (Assert $page) => $page
            ->where('reservations.data.0.status', 'ready')->where('reservations.data.0.pickup_deadline', now()->addHours(48)->toIso8601String()));
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page
            ->has('readyPickups', 1)->where('readyPickups.0.book.title', $book->title)
            ->where('readyPickups.0.pickup_deadline', now()->addHours(48)->toIso8601String()));
        $this->actingAs($second)->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page->has('readyPickups', 0));

        $this->actingAs($first)->from('/user/reservations')->delete($reserve)->assertRedirect('/user/reservations')->assertSessionHas('success');
        $this->get('/user/reservations')->assertInertia(fn (Assert $page) => $page->has('reservations.data', 0));
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page->has('readyPickups', 0));
        $this->assertDatabaseHas('book_holds', ['user_id' => $second->id, 'book_copy_id' => $copy->id]);
        $this->actingAs($second)->get('/notifications')->assertInertia(fn (Assert $page) => $page->has('notifications.data', 1)
            ->where('notifications.data.0.message', "{$book->title} is ready for pickup."));
        $this->travel(48)->hours();
        $this->get('/user/reservations')->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.status', 'expired'));
        $this->get('/user/dashboard')->assertInertia(fn (Assert $page) => $page->has('readyPickups', 0));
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
