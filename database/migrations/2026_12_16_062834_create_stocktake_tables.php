<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->string('shelf_location', 100)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('completed_at')->nullable();
        });

        Schema::create('stocktake_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_copy_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('barcode', 80);
            $table->string('catalog_shelf', 100)->nullable();
            $table->string('copy_status', 16);
            $table->string('condition', 16);
            $table->string('finding', 16);
            $table->dateTime('scanned_at')->nullable();
            $table->string('resolution', 16)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->unique(['stocktake_id', 'book_copy_id']);
            $table->index(['stocktake_id', 'finding', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');
    }
};
