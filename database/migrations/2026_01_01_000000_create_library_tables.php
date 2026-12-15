<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('user');
            $table->boolean('is_active')->default(true);
            $table->index(['role', 'is_active']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title', 180)->index();
            $table->string('author', 160)->index();
            $table->string('isbn', 13)->unique();
            $table->text('description');
            $table->string('publisher', 160);
            $table->unsignedSmallInteger('publication_year');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('available_quantity');
            $table->string('cover_image')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'available_quantity']);
        });

        Schema::create('borrowings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('book_id')->constrained()->restrictOnDelete();
            $table->date('request_date');
            $table->date('approved_date')->nullable();
            $table->date('borrowed_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('returned_date')->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'book_id', 'status']);
            $table->index(['user_id', 'status', 'due_date']);
            $table->index(['status', 'request_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('borrowings');
        Schema::dropIfExists('books');
        Schema::dropIfExists('categories');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_active']);
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
