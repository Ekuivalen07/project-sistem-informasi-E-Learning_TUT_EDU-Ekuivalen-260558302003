<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CourseApprovalService
{
    /**
     * Setujui kelas komunitas yang sedang pending dan langsung publikasikan secara atomik.
     *
     * @throws InvalidArgumentException|DomainException
     */
    public function approveAndPublish(int $courseId, int $adminId): Course
    {
        $admin = User::query()
            ->select(['id', 'role', 'status'])
            ->find($adminId);

        if ($admin === null || $admin->role !== 'admin') {
            throw new DomainException('Hanya Admin yang berwenang menyetujui dan memublikasikan kelas.');
        }

        return DB::transaction(function () use ($courseId, $admin): Course {
            $course = Course::query()
                ->whereKey($courseId)
                ->lockForUpdate()
                ->first();

            if ($course === null) {
                throw new InvalidArgumentException('Kelas tidak ditemukan.');
            }

            if ($course->course_type !== 'community') {
                throw new DomainException('Hanya kelas komunitas yang dapat dipublikasikan melalui Approval Engine.');
            }

            if ($course->status !== 'pending') {
                throw new DomainException('Kelas tidak berada dalam status pending review sehingga tidak dapat disetujui.');
            }

            if (! $course->creator()->exists()) {
                throw new DomainException('Identitas Creator pemilik kelas tidak ditemukan.');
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

            $readiness = $course->readinessCheck();
            if (! $readiness['isReady']) {
                throw new DomainException(
                    'Kelas belum memenuhi persyaratan kurikulum: ' . implode(', ', $readiness['missing']) . '.'
                );
            }

            $latestSubmission->update([
                'status' => 'approved',
                'reviewer_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $course->update([
                'status' => 'published',
                'rejection_reason' => null,
            ]);

            return $course->fresh();
        });
    }
}
