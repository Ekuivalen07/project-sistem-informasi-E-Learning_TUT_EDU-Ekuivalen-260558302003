<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Lesson;
use App\Models\QuizAnswer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CourseSubmissionService
{
    /**
     * Ajukan kelas komunitas berstatus draft/rejected untuk ditinjau Admin.
     *
     * @return array{ok: bool, message: string}
     */
    public function submitForReview(Course $course, User $user): array
    {
        abort_unless((int) $course->creator_id === (int) $user->id, 403);

        if ($course->course_type !== 'community') {
            return [
                'ok' => false,
                'message' => 'Hanya kelas community yang dapat diajukan melalui Submission Engine.',
            ];
        }

        if (! in_array($course->status, ['draft', 'rejected'], true)) {
            return [
                'ok' => false,
                'message' => 'Kelas ini tidak dapat diajukan dalam status sekarang.',
            ];
        }

        $course->loadMissing(['category', 'chapters.lessons']);
        $readiness = $course->readinessCheck();

        if (! $readiness['isReady']) {
            return [
                'ok' => false,
                'message' => 'Kelas belum lengkap: '.implode(', ', $readiness['missing']).'.',
            ];
        }

        $submitted = DB::transaction(function () use ($course): bool {
            $lockedCourse = Course::whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedCourse->status, ['draft', 'rejected'], true)) {
                return false;
            }

            $hasPendingSubmission = CourseSubmission::where('course_id', $lockedCourse->id)
                ->where('status', 'pending')
                ->exists();

            if (! $hasPendingSubmission) {
                CourseSubmission::create([
                    'course_id' => $lockedCourse->id,
                    'status' => 'pending',
                ]);
            }

            $lockedCourse->update([
                'status' => 'pending',
                'rejection_reason' => null,
            ]);

            return true;
        });

        if (! $submitted) {
            return [
                'ok' => false,
                'message' => 'Kelas ini tidak dapat diajukan dalam status sekarang.',
            ];
        }

        return [
            'ok' => true,
            'message' => 'Kelas berhasil diajukan! Silakan tunggu proses review admin.',
        ];
    }

    /**
     * Batalkan pengajuan kelas yang masih pending agar kreator dapat mengedit kembali.
     *
     * @return array{ok: bool, message: string}
     */
    public function cancelSubmission(Course $course, User $user): array
    {
        abort_unless((int) $course->creator_id === (int) $user->id, 403);

        if ($course->course_type !== 'community' || $course->status !== 'pending') {
            return [
                'ok' => false,
                'message' => 'Hanya pengajuan kelas berstatus pending yang dapat dibatalkan.',
            ];
        }

        $cancelled = DB::transaction(function () use ($course): bool {
            $lockedCourse = Course::whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCourse->status !== 'pending') {
                return false;
            }

            CourseSubmission::where('course_id', $lockedCourse->id)
                ->where('status', 'pending')
                ->delete();

            $lockedCourse->update([
                'status' => 'draft',
            ]);

            return true;
        });

        if (! $cancelled) {
            return [
                'ok' => false,
                'message' => 'Pengajuan tidak dapat dibatalkan karena status kelas telah berubah.',
            ];
        }

        return [
            'ok' => true,
            'message' => 'Pengajuan review dibatalkan. Kelas kembali ke status draft untuk diedit.',
        ];
    }

    /**
     * Hapus draf kelas komunitas milik kreator secara aman beserta seluruh relasi turunannya.
     *
     * @return array{ok: bool, message: string}
     */
    public function deleteDraft(Course $course, User $user): array
    {
        abort_unless((int) $course->creator_id === (int) $user->id, 403);

        if ($course->course_type !== 'community' || $course->status !== 'draft') {
            return [
                'ok' => false,
                'message' => 'Hanya kelas komunitas berstatus draft yang dapat dihapus.',
            ];
        }

        $thumbnailPath = $course->thumbnail;
        $lessonImagePaths = [];

        $deleted = DB::transaction(function () use ($course, &$lessonImagePaths): bool {
            $lockedCourse = Course::whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCourse->status !== 'draft') {
                return false;
            }

            if ($lockedCourse->enrollments()->exists()) {
                return false;
            }

            $chapterIds = $lockedCourse->chapters()->pluck('id');
            if ($chapterIds->isNotEmpty()) {
                $lessonIds = Lesson::whereIn('chapter_id', $chapterIds)->pluck('id');
                $lessonImagePaths = Lesson::whereIn('chapter_id', $chapterIds)
                    ->whereNotNull('image')
                    ->pluck('image')
                    ->all();

                if ($lessonIds->isNotEmpty()) {
                    DB::table('progress')->whereIn('lesson_id', $lessonIds)->delete();
                }

                Lesson::whereIn('chapter_id', $chapterIds)->delete();
                $lockedCourse->chapters()->delete();
            }

            $quizIds = $lockedCourse->quizzes()->pluck('id');
            if ($quizIds->isNotEmpty()) {
                $questionIds = DB::table('quiz_questions')->whereIn('quiz_id', $quizIds)->pluck('id');
                if ($questionIds->isNotEmpty()) {
                    QuizAnswer::whereIn('question_id', $questionIds)->delete();
                    DB::table('quiz_questions')->whereIn('id', $questionIds)->delete();
                }

                DB::table('quiz_attempts')->whereIn('quiz_id', $quizIds)->delete();
                $lockedCourse->quizzes()->delete();
            }

            $lockedCourse->submissions()->delete();
            $lockedCourse->comments()->delete();
            $lockedCourse->ratings()->delete();
            $lockedCourse->progress()->delete();
            $lockedCourse->delete();

            return true;
        });

        if (! $deleted) {
            return [
                'ok' => false,
                'message' => 'Draft kelas tidak dapat dihapus.',
            ];
        }

        if ($thumbnailPath && ! Course::where('thumbnail', $thumbnailPath)->exists()) {
            $normalized = ltrim((string) preg_replace('~^/?storage/~', '', trim($thumbnailPath)), '/');
            if ($normalized !== '') {
                Storage::disk('public')->delete($normalized);
            }
        }

        foreach ($lessonImagePaths as $imagePath) {
            if (! $imagePath || str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
                continue;
            }

            if (Lesson::where('image', $imagePath)->exists()) {
                continue;
            }

            $normalized = ltrim((string) preg_replace('~^/?storage/~', '', trim($imagePath)), '/');
            if ($normalized !== '') {
                Storage::disk('public')->delete($normalized);
            }
        }

        return [
            'ok' => true,
            'message' => 'Draft kelas berhasil dihapus permanen.',
        ];
    }
}
