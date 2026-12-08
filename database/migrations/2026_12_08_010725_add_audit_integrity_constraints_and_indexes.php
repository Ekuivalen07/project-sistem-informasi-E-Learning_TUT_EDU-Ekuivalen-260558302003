<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Bersihkan potensi duplikat enrollment sebelum memasang unique index
        $duplicateEnrollments = DB::table('enrollments')
            ->select('user_id', 'course_id', DB::raw('MIN(id) as keep_id'))
            ->groupBy('user_id', 'course_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateEnrollments as $row) {
            DB::table('enrollments')
                ->where('user_id', $row->user_id)
                ->where('course_id', $row->course_id)
                ->where('id', '!=', $row->keep_id)
                ->delete();
        }

        // Bersihkan potensi duplikat progress sebelum memasang unique index
        $duplicateProgress = DB::table('progress')
            ->select('user_id', 'lesson_id', DB::raw('MIN(id) as keep_id'))
            ->groupBy('user_id', 'lesson_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateProgress as $row) {
            DB::table('progress')
                ->where('user_id', $row->user_id)
                ->where('lesson_id', $row->lesson_id)
                ->where('id', '!=', $row->keep_id)
                ->delete();
        }

        Schema::table('categories', function (Blueprint $table): void {
            $table->unique('slug', 'categories_slug_unique');
        });

        Schema::table('enrollments', function (Blueprint $table): void {
            $table->unique(['user_id', 'course_id'], 'enrollments_user_course_unique');
            $table->index('enrolled_at', 'enrollments_enrolled_at_index');
        });

        Schema::table('progress', function (Blueprint $table): void {
            $table->unique(['user_id', 'lesson_id'], 'progress_user_lesson_unique');
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->index(['status', 'course_type'], 'courses_status_course_type_index');
            $table->index('level', 'courses_level_index');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->index(['course_id', 'status'], 'comments_course_status_index');
        });

        Schema::table('course_submissions', function (Blueprint $table): void {
            $table->index('status', 'course_submissions_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_submissions', function (Blueprint $table): void {
            $table->dropIndex('course_submissions_status_index');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropIndex('comments_course_status_index');
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->dropIndex('courses_status_course_type_index');
            $table->dropIndex('courses_level_index');
        });

        Schema::table('progress', function (Blueprint $table): void {
            $table->dropUnique('progress_user_lesson_unique');
        });

        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropUnique('enrollments_user_course_unique');
            $table->dropIndex('enrollments_enrolled_at_index');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropUnique('categories_slug_unique');
        });
    }
};
