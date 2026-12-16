<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('display_name', 80)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('student_id', 64)->nullable();
            $table->text('bio')->nullable();
            $table->string('favorite_genre', 100)->nullable();
            $table->string('avatar_url')->nullable();
        });

        Schema::create('email_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 16);
            $table->string('email');
            $table->string('otp_code', 64)->nullable();
            $table->timestamp('otp_expires_at');
            $table->timestamp('resend_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unique(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_challenges');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'phone', 'student_id', 'bio', 'favorite_genre', 'avatar_url']);
        });
    }
};
