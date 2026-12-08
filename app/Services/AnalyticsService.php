<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /** @var list<string> */
    public const ALLOWED_PERIODS = ['7d', '30d', '6m', '12m', 'all'];

    public function normalizePeriod(?string $period): string
    {
        $value = (string) ($period ?? '12m');

        return in_array($value, self::ALLOWED_PERIODS, true) ? $value : '12m';
    }

    /**
     * Susun data analitik platform lintas driver database (SQLite, MySQL, PostgreSQL).
     *
     * @return array<string, mixed>
     */
    public function buildReport(?string $period = '12m'): array
    {
        $normalizedPeriod = $this->normalizePeriod($period);

        $userAggregates = User::query()
            ->selectRaw("
                COUNT(*) as total_registered,
                SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) as total_users,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as total_admins
            ")
            ->first();

        $totalRegisteredUsers = (int) ($userAggregates->total_registered ?? 0);
        $totalUsers = (int) ($userAggregates->total_users ?? 0);
        $totalAdmins = (int) ($userAggregates->total_admins ?? 0);

        $courseAggregates = Course::query()
            ->selectRaw("
                COUNT(*) as total_courses,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as total_draft,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as total_pending,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as total_published,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as total_rejected,
                SUM(CASE WHEN status = 'published' AND course_type = 'official' THEN 1 ELSE 0 END) as published_official,
                SUM(CASE WHEN status = 'published' AND course_type = 'community' THEN 1 ELSE 0 END) as published_community,
                SUM(CASE WHEN status = 'pending' AND course_type = 'community' THEN 1 ELSE 0 END) as pending_review_queue
            ")
            ->first();

        $totalCourses = (int) ($courseAggregates->total_courses ?? 0);
        $totalDraft = (int) ($courseAggregates->total_draft ?? 0);
        $totalPending = (int) ($courseAggregates->total_pending ?? 0);
        $totalPublished = (int) ($courseAggregates->total_published ?? 0);
        $totalRejected = (int) ($courseAggregates->total_rejected ?? 0);
        $publishedOfficial = (int) ($courseAggregates->published_official ?? 0);
        $publishedCommunity = (int) ($courseAggregates->published_community ?? 0);
        $pendingReviewQueue = (int) ($courseAggregates->pending_review_queue ?? 0);

        $officialSharePercent = $totalPublished > 0
            ? (int) round(($publishedOfficial / $totalPublished) * 100)
            : 0;
        $communitySharePercent = $totalPublished > 0
            ? max(0, 100 - $officialSharePercent)
            : 0;

        $totalEnrollments = Enrollment::count();

        $endDate = Carbon::now();
        [$startDate, $phpFormat, $labelFormat, $isDaily] = $this->resolveWindow($normalizedPeriod, $endDate);

        $periods = $this->buildPeriodBuckets($startDate, $endDate, $phpFormat, $labelFormat, $isDaily);

        $userGrowthMap = $this->countByPeriod('users', 'created_at', $startDate, $endDate, $phpFormat);
        $courseGrowthMap = $this->countByPeriod('courses', 'created_at', $startDate, $endDate, $phpFormat);
        $enrollmentGrowthMap = $this->countByPeriod('enrollments', 'enrolled_at', $startDate, $endDate, $phpFormat);

        $growthData = $periods->map(function (array $item) use (
            $userGrowthMap,
            $courseGrowthMap,
            $enrollmentGrowthMap
        ): array {
            $key = $item['key'];

            return [
                'key' => $key,
                'label' => $item['label'],
                'users' => (int) ($userGrowthMap[$key] ?? 0),
                'courses' => (int) ($courseGrowthMap[$key] ?? 0),
                'enrollments' => (int) ($enrollmentGrowthMap[$key] ?? 0),
            ];
        });

        $courseStatuses = [
            'Draft' => $totalDraft,
            'Pending' => $totalPending,
            'Published' => $totalPublished,
            'Rejected' => $totalRejected,
        ];

        return [
            'period' => $normalizedPeriod,
            'totalRegisteredUsers' => $totalRegisteredUsers,
            'totalUsers' => $totalUsers,
            'totalAdmins' => $totalAdmins,
            'totalCourses' => $totalCourses,
            'totalDraft' => $totalDraft,
            'totalPending' => $totalPending,
            'totalPublished' => $totalPublished,
            'totalRejected' => $totalRejected,
            'publishedOfficial' => $publishedOfficial,
            'publishedCommunity' => $publishedCommunity,
            'pendingReviewQueue' => $pendingReviewQueue,
            'officialSharePercent' => $officialSharePercent,
            'communitySharePercent' => $communitySharePercent,
            'totalEnrollments' => $totalEnrollments,
            'courseStatuses' => $courseStatuses,
            'courseStatusLabels' => array_keys($courseStatuses),
            'courseStatusData' => array_values($courseStatuses),
            'growthData' => $growthData,
            'chartLabels' => $growthData->pluck('label')->all(),
            'userGrowth' => $growthData->pluck('users')->all(),
            'courseGrowth' => $growthData->pluck('courses')->all(),
            'enrollmentGrowth' => $growthData->pluck('enrollments')->all(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: string, 2: string, 3: bool}
     */
    private function resolveWindow(string $period, Carbon $endDate): array
    {
        if ($period === '7d') {
            return [$endDate->copy()->subDays(6)->startOfDay(), 'Y-m-d', 'd M', true];
        }

        if ($period === '30d') {
            return [$endDate->copy()->subDays(29)->startOfDay(), 'Y-m-d', 'd M', true];
        }

        if ($period === '6m') {
            return [$endDate->copy()->subMonths(5)->startOfMonth(), 'Y-m', 'M Y', false];
        }

        if ($period === '12m') {
            return [$endDate->copy()->subMonths(11)->startOfMonth(), 'Y-m', 'M Y', false];
        }

        $firstDates = collect([
            User::min('created_at'),
            Course::min('created_at'),
            Enrollment::min('enrolled_at'),
        ])->filter();

        $startDate = $firstDates->isNotEmpty()
            ? Carbon::parse($firstDates->min())->startOfMonth()
            : $endDate->copy()->startOfMonth();

        return [$startDate, 'Y-m', 'M Y', false];
    }

    /**
     * @return Collection<int, array{key: string, label: string}>
     */
    private function buildPeriodBuckets(
        Carbon $startDate,
        Carbon $endDate,
        string $phpFormat,
        string $labelFormat,
        bool $isDaily
    ): Collection {
        $buckets = collect();
        $cursor = $startDate->copy();

        while ($cursor->lte($endDate)) {
            $buckets->push([
                'key' => $cursor->format($phpFormat),
                'label' => $cursor->translatedFormat($labelFormat),
            ]);

            if ($isDaily) {
                $cursor->addDay();
            } else {
                $cursor->addMonth();
            }
        }

        return $buckets;
    }

    /**
     * Agregasi jumlah baris per periode di PHP agar kompatibel penuh dengan SQLite, MySQL, dan PostgreSQL.
     *
     * @return array<string, int>
     */
    private function countByPeriod(
        string $table,
        string $column,
        Carbon $startDate,
        Carbon $endDate,
        string $phpFormat
    ): array {
        $counts = [];

        $timestamps = DB::table($table)
            ->whereNotNull($column)
            ->whereBetween($column, [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
            ->pluck($column);

        foreach ($timestamps as $timestamp) {
            $key = Carbon::parse($timestamp)->format($phpFormat);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }
}
