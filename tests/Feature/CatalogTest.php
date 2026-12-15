<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_edit_view_and_delete_a_book_with_a_cover(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $image = UploadedFile::fake()->createWithContent('cover.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jF5sAAAAASUVORK5CYII='));
        $details = [
            'title' => 'Local History', 'author' => 'Zora Bell', 'isbn' => '978-0-306-40615-7',
            'description' => 'An account of the town archives.', 'publisher' => 'Folio Press',
            'category_id' => Category::factory()->create()->id,
            'publication_year' => 2024, 'quantity' => 4, 'status' => 'active',
        ];

        $this->post('/admin/books', $details + ['cover_image' => $image])->assertRedirect('/admin/books');
        $book = Book::firstOrFail();
        $this->assertSame('9780306406157', $book->isbn);
        $this->assertEquals(4, $book->available_quantity);
        Storage::disk('public')->assertExists($book->cover_image);

        $this->post("/admin/books/{$book->id}", ['_method' => 'patch', 'title' => 'A Town History', 'quantity' => 6] + $details)
            ->assertRedirect("/admin/books/{$book->id}");
        $this->get("/admin/books/{$book->id}")->assertInertia(fn (Assert $page) => $page
            ->component('BookDetails')->where('book.title', 'A Town History')->where('book.available_quantity', 6));

        $this->delete("/admin/books/{$book->id}")->assertRedirect('/admin/books');
        $this->assertSoftDeleted($book);
        $this->get("/admin/books/{$book->id}")->assertNotFound();
    }

    public function test_book_validation_rejects_negative_stock_invalid_isbn_and_unsafe_upload(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->from('/admin/books/create')->post('/admin/books', [
            'isbn' => 'wrong', 'quantity' => -2, 'cover_image' => UploadedFile::fake()->create('cover.svg', 1, 'image/svg+xml'),
        ])->assertRedirect('/admin/books/create')->assertSessionHasErrors(['title', 'quantity', 'isbn', 'cover_image', 'category_id']);

        $this->assertDatabaseCount('books', 0);
    }

    public function test_member_search_filters_sorting_and_pagination(): void
    {
        $science = Category::factory()->create(['name' => 'Science']);
        $novels = Category::factory()->create(['name' => 'Novels']);
        Book::factory()->count(33)->create(['title' => 'Science volume', 'category_id' => $science->id]);
        $out = Book::factory()->create(['title' => 'A new angle', 'author' => 'Zora Bell', 'isbn' => '9780306406157',
            'category_id' => $science->id, 'quantity' => 0, 'available_quantity' => 0]);
        Book::factory()->create(['title' => 'Hidden science', 'category_id' => $science->id, 'status' => 'inactive']);
        Book::factory()->create(['title' => 'Unrelated book', 'category_id' => $novels->id]);

        $this->actingAs(User::factory()->create());
        $this->get("/user/books?q=Science&category={$science->id}&availability=available&sort=title&page=2")
            ->assertInertia(fn (Assert $page) => $page->component('Books')->has('books.data', 1)
                ->where('books.total', 33)->where('books.current_page', 2));
        foreach (['Zora Bell', '978-0-306-40615-7', 'new angle'] as $search) {
            $this->get('/user/books?'.http_build_query(['q' => $search, 'availability' => 'unavailable']))
                ->assertInertia(fn (Assert $page) => $page->has('books.data', 1)->where('books.data.0.id', $out->id));
        }
        $this->get('/user/books?sort=title')->assertInertia(fn (Assert $page) => $page->where('books.data.0.title', 'A new angle'));
    }

    public function test_category_crud_keeps_linked_categories_intact(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/admin/categories', ['name' => 'Archives'])->assertSessionHas('success');
        $category = Category::firstOrFail();
        $url = "/admin/categories/{$category->id}";
        $this->patch($url, ['name' => 'Local Archives'])->assertSessionHas('success');
        Book::factory()->create(['category_id' => $category->id]);
        $this->delete($url)->assertSessionHasErrors('action');
        $unused = Category::factory()->create();
        $this->delete("/admin/categories/{$unused->id}")->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }
}
