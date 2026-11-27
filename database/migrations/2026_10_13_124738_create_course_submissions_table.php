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
        Schema::create('course_submissions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('course_id')->constrained('courses');

            $table->foreignId('reviewer_id')->nullable()->constrained('users');

            $table->string('status', 20)->default('pending');
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_submissions');
    }
};
