<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CourseRejectionService
{
    /**
     * Tolak pengajuan kelas komunitas secara terstruktur dan sinkronkan status course & submission aktif.
     *
     * @param  array<int, string>  $improvementPoints
     *
     * @throws InvalidArgumentException|DomainException
     */
    public function rejectWithFeedback(
        int $courseId,
        int $adminId,
        string $reason,
        array $improvementPoints
    ): Course {
        $admin = User::query()
            ->select(['id', 'role'])
            ->find($adminId);

        if ($admin === null || $admin->role !== 'admin') {
            throw new DomainException('Hanya Admin yang berwenang menolak pengajuan kelas.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '' || mb_strlen($cleanReason) < 10 || mb_strlen($cleanReason) > 2000) {
            throw new InvalidArgumentException('Alasan penolakan wajib diisi secara objektif (10–2000 karakter).');
        }

        $cleanPoints = [];
        foreach ($improvementPoints as $point) {
            if (! is_string($point)) {
                throw new InvalidArgumentException('Format poin perbaikan tidak valid.');
            }

            $trimmedPoint = trim($point);
            if ($trimmedPoint === '') {
                throw new InvalidArgumentException('Setiap poin perbaikan wajib diisi dan tidak boleh kosong.');
            }

            if (mb_strlen($trimmedPoint) > 500) {
                throw new InvalidArgumentException('Setiap poin perbaikan maksimal 500 karakter.');
            }

            $cleanPoints[] = $trimmedPoint;
        }

        if ($cleanPoints === []) {
            throw new InvalidArgumentException('Minimal satu poin perbaikan wajib diberikan.');
        }

        $numberedPoints = [];
        foreach ($cleanPoints as $index => $point) {
            $numberedPoints[] = ($index + 1) . '. ' . $point;
        }

        $structuredFeedback = "Alasan Penolakan:\n{$cleanReason}\n\nPoin Perbaikan:\n" . implode("\n", $numberedPoints);

        return DB::transaction(function () use ($courseId, $admin, $cleanReason, $structuredFeedback): Course {
            $course = Course::query()
                ->whereKey($courseId)
                ->lockForUpdate()
                ->first();

            if ($course === null) {
                throw new InvalidArgumentException('Kelas tidak ditemukan.');
            }

            if ($course->course_type !== 'community') {
                throw new DomainException('Hanya kelas komunitas yang dapat ditolak melalui alur review.');
            }

            if ($course->status !== 'pending') {
                throw new DomainException('Kelas tidak berada dalam status pending review sehingga tidak dapat ditolak.');
            }

            $submissions = CourseSubmission::query()
                ->where('course_id', $course->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $latestSubmission = $submissions->first();

            if ($latestSubmission === null || $latestSubmission->status !== 'pending') {
                throw new DomainException('Tidak ditemukan pengajuan aktif (submission berstatus pending) yang valid untuk kelas ini.');
            }

            $latestSubmission->update([
                'status' => 'rejected',
                'reviewer_id' => $admin->id,
                'reviewed_at' => now(),
                'feedback' => $structuredFeedback,
            ]);

            $course->update([
                'status' => 'rejected',
                'rejection_reason' => $cleanReason,
            ]);

            return $course->fresh();
        });
    }
}
