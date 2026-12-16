<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StocktakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_reviews_scanned_and_unscanned_copies_and_exports_the_completed_stocktake(): void
    {
        $book = Book::factory()->create(['title' => '=Stocktake Title', 'quantity' => 6, 'available_quantity' => 3]);
        [$found, $absent, $misplaced, $loan, $hold, $repair] = $book->copies()->orderBy('id')->get()->all();
        foreach ([$found, $absent, $loan, $hold, $repair] as $copy) {
            $copy->update(['shelf_location' => 'A-1']);
        }
        $misplaced->update(['shelf_location' => 'B-2']);
        $loan->update(['status' => BookCopy::LOANED]);
        $hold->update(['status' => BookCopy::HELD]);
        $repair->update(['condition' => 'Repair']);

        $this->actingAs(User::factory()->create())->post('/admin/stocktakes', ['shelf_location' => 'A-1'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/admin/stocktakes', ['shelf_location' => 'A-1'])->assertRedirect();
        $id = DB::table('stocktakes')->sole()->id;
        $url = "/admin/stocktakes/{$id}";
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('counts.not_seen', 2)->where('counts.excluded', 3)->has('items.data', 5));
        $this->post($url.'/scan', ['barcode' => 'UNKNOWN'])->assertSessionHasErrors('barcode');
        $this->post($url.'/scan', ['barcode' => strtolower($found->barcode)])->assertSessionHas('success');
        $this->post($url.'/scan', ['barcode' => $found->barcode])->assertSessionHas('success');
        $this->post($url.'/scan', ['barcode' => $misplaced->barcode])->assertSessionHas('success');
        $this->get($url.'?finding=misplaced')->assertInertia(fn (Assert $page) => $page
            ->where('counts.found', 1)->where('counts.not_seen', 1)->where('counts.misplaced', 1)
            ->has('items.data', 1)->where('items.data.0.catalog_shelf', 'B-2'));
        $this->assertSame(3, (int) $book->fresh()->available_quantity);
        $this->assertSame('B-2', $misplaced->fresh()->shelf_location);

        $items = DB::table('stocktake_items')->where('stocktake_id', $id)->pluck('id', 'book_copy_id');
        $this->from($url)->patch($url.'/items/'.$items[$hold->id], ['resolution' => 'missing'])->assertSessionHasErrors('action');
        $this->patch($url.'/items/'.$items[$absent->id], ['resolution' => 'missing'])->assertSessionHas('success');
        $this->patch($url.'/items/'.$items[$absent->id], ['resolution' => 'missing'])->assertSessionHasErrors('action');
        $this->patch($url.'/items/'.$items[$misplaced->id], ['resolution' => 'shelf_updated'])->assertSessionHas('success');
        $this->assertSame(BookCopy::MISSING, $absent->fresh()->status);
        $this->assertSame('A-1', $misplaced->fresh()->shelf_location);
        $this->assertSame(2, (int) $book->fresh()->available_quantity);
        $this->patch($url.'/finish')->assertSessionHas('success');
        $this->post($url.'/scan', ['barcode' => $found->barcode])->assertSessionHasErrors('action');
        $this->patch($url.'/items/'.$items[$found->id], ['resolution' => 'missing'])->assertSessionHasErrors('action');

        $export = $this->get($url.'/export')->assertDownload("stocktake-{$id}.csv");
        $body = $export->streamedContent();
        $this->assertStringContainsString("'=Stocktake Title", $body);
        $this->assertStringContainsString('Marked missing', $body);
        $this->assertStringContainsString('Shelf updated', $body);
        $this->assertStringContainsString('On Loan', $body);
    }

    public function test_stocktake_cannot_mark_a_copy_missing_after_checkout_or_update_another_reports_item(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create();
        $book = Book::factory()->create(['quantity' => 1, 'available_quantity' => 1]);
        $copy = $book->copies()->sole();
        $this->actingAs($admin)->post('/admin/stocktakes', ['shelf_location' => null])->assertRedirect();
        $item = DB::table('stocktake_items')->sole();
        $url = '/admin/stocktakes/'.$item->stocktake_id;
        $this->post('/admin/stocktakes', ['shelf_location' => 'Other shelf'])->assertRedirect();
        $other = DB::table('stocktakes')->where('shelf_location', 'Other shelf')->sole()->id;

        $this->patch("/admin/stocktakes/{$other}/items/{$item->id}", ['resolution' => 'missing'])->assertNotFound();
        $this->post('/admin/desk', ['member_id' => $member->id, 'code' => $copy->barcode, 'direction' => 'out'])->assertSessionHas('success');
        $this->from($url)->patch($url.'/items/'.$item->id, ['resolution' => 'missing'])->assertSessionHasErrors('action');
        $this->assertSame(BookCopy::LOANED, $copy->fresh()->status);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->where('items.data.0.resolution', null));
    }
}
