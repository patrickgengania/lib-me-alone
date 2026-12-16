<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_copies', function (Blueprint $table) {
            $table->string('status_reason', 250)->nullable();
        });

        Schema::table('borrowings', function (Blueprint $table) {
            $table->date('lost_date')->nullable();
            $table->unsignedInteger('daily_fine_cents')->nullable();
            $table->unsignedInteger('fine_waived_cents')->nullable();
        });

        Schema::create('fine_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->uuid('submission_key')->unique();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('balance_after_cents');
            $table->string('method', 16);
            $table->string('reference', 100)->nullable();
            $table->timestamps();
        });

        $rate = DB::table('library_settings')->where('name', 'daily_fine_rate')->value('value') ?? '0.25';
        DB::table('borrowings')->whereIn('status', ['borrowed', 'returned'])
            ->update(['daily_fine_cents' => (int) round((float) $rate * 100)]);
    }

    public function down(): void
    {
        if (DB::table('fine_payments')->exists()
            || DB::table('book_copies')->whereIn('status', ['Missing', 'Lost', 'Retired'])->exists()
            || DB::table('borrowings')->where('status', 'lost')->orWhereNotNull('fine_waived_cents')->exists()) {
            throw new RuntimeException('Preserve copy dispositions, payments, and waivers before rolling back this migration.');
        }

        Schema::dropIfExists('fine_payments');
        Schema::table('borrowings', fn (Blueprint $table) => $table->dropColumn(['lost_date', 'daily_fine_cents', 'fine_waived_cents']));
        Schema::table('book_copies', fn (Blueprint $table) => $table->dropColumn('status_reason'));
    }
};
