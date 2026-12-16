<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->string('barcode', 80)->unique();
            $table->string('shelf_location', 100)->nullable();
            $table->string('condition', 16)->default('Good');
            $table->string('status', 16)->default('Available');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['book_id', 'status', 'condition'], 'copies_availability');
        });

        Schema::table('borrowings', function (Blueprint $table) {
            $table->foreignId('book_copy_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->unsignedSmallInteger('renewals')->default(0);
            $table->decimal('fine_amount', 10, 2)->nullable();
            $table->timestamp('fine_waived_at')->nullable();
            $table->index(['status', 'due_date']);
        });

        Schema::create('book_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_copy_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamp('pickup_deadline')->nullable()->index();
            $table->timestamps();
            $table->unique(['book_id', 'user_id']);
        });

        Schema::create('library_settings', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->string('value');
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description');
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('library_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 120);
            $table->string('message');
            $table->string('url');
            $table->timestamp('created_at');
            $table->timestamp('read_at')->nullable();
            $table->unique(['user_id', 'event_key']);
            $table->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::create('member_books', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->boolean('favorite')->default(false);
            $table->boolean('reading_list')->default(false);
            $table->boolean('availability_alert')->default(false);
            $table->primary(['user_id', 'book_id']);
        });

        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('filters');
            $table->unique(['user_id', 'name']);
        });

        DB::table('borrowings')->update(['requested_at' => DB::raw('COALESCE(created_at, request_date)')]);
        DB::table('books')->orderBy('id')->chunkById(100, function ($books) {
            foreach ($books as $book) {
                $loans = DB::table('borrowings')->where('book_id', $book->id)
                    ->where('status', 'borrowed')->orderBy('id')->pluck('id');
                for ($number = 1; $number <= max($book->quantity, $loans->count()); $number++) {
                    $loan = $loans->get($number - 1);
                    $copy = DB::table('book_copies')->insertGetId([
                        'book_id' => $book->id,
                        'barcode' => "COPY-{$book->id}-{$number}",
                        'status' => $loan ? 'On Loan' : 'Available',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($loan) {
                        DB::table('borrowings')->where('id', $loan)->update(['book_copy_id' => $copy]);
                    }
                }

                DB::table('books')->where('id', $book->id)->update([
                    'quantity' => max($book->quantity, $loans->count()),
                    'available_quantity' => max(0, $book->quantity - $loans->count()),
                ]);
            }
        });
    }

    public function down(): void
    {
        foreach (['saved_searches', 'member_books', 'library_notifications', 'activity_logs', 'library_settings', 'book_holds'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('borrowings', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_date']);
            $table->dropConstrainedForeignId('book_copy_id');
            $table->dropColumn(['requested_at', 'renewals', 'fine_amount', 'fine_waived_at']);
        });

        Schema::dropIfExists('book_copies');
    }
};
