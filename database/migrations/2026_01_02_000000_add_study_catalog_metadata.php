<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('format', 16)->nullable()->index();
            $table->unsignedInteger('pages')->nullable();
            $table->string('call_number', 48)->nullable();
            $table->string('acquisition_source', 100)->nullable();
            $table->decimal('acquisition_price', 8, 2)->nullable();
            $table->string('tags', 250)->nullable();
            $table->text('librarian_notes')->nullable();
            $table->unsignedTinyInteger('catalog_rating')->nullable();
        });

        Schema::create('reading_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->date('started_on')->nullable();
            $table->date('finished_on')->nullable();
            $table->text('review')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'book_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_entries');
        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['format']);
            $table->dropColumn(['format', 'pages', 'call_number', 'acquisition_source',
                'acquisition_price', 'tags', 'librarian_notes', 'catalog_rating']);
        });
    }
};
