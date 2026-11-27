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
        Schema::create('courses', function (Blueprint $table) {
            $table->id();

            // Relasi ke pembuat kelas dan kategori
            $table->foreignId('creator_id')->constrained('users');
            $table->foreignId('category_id')->constrained('categories');

            // Informasi kelas
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->text('description');
            $table->string('thumbnail')->nullable();

            // Tingkat dan jenis kelas
            $table->string('level', 20);
            $table->string('course_type', 20);

            // Status publikasi kelas
            $table->string('status', 20);
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
