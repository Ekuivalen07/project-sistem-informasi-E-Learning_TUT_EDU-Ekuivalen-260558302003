<?php

namespace App\Exports;

use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;

class AnalyticsExport implements FromCollection
{
    public function __construct(
        protected string $period = '12m'
    ) {}

    public function collection(): Collection
    {
        $allowedPeriods = ['7d', '30d', '6m', '12m', 'all'];

        if (! in_array($this->period, $allowedPeriods, true)) {
            $this->period = '12m';
        }

        $totalUsers = User::where('role', 'user')->count();
        $totalAdmins = User::where('role', 'admin')->count();

        $totalCourses = Course::count();
        $totalDraft = Course::where('status', 'draft')->count();
        $totalPending = Course::where('status', 'pending')->count();
        $totalPublished = Course::where('status', 'published')->count();
        $totalRejected = Course::where('status', 'rejected')->count();

        $totalEnrollments = Enrollment::count();

        $endDate = Carbon::now();

        if ($this->period === '7d') {
            $startDate = $endDate->copy()->subDays(6)->startOfDay();
            $groupFormat = '%Y-%m-%d';
            $labelFormat = 'd M';
        } elseif ($this->period === '30d') {
            $startDate = $endDate->copy()->subDays(29)->startOfDay();
            $groupFormat = '%Y-%m-%d';
            $labelFormat = 'd M';
        } elseif ($this->period === '6m') {
            $startDate = $endDate->copy()->subMonths(5)->startOfMonth();
            $groupFormat = '%Y-%m';
            $labelFormat = 'M Y';
        } elseif ($this->period === '12m') {
            $startDate = $endDate->copy()->subMonths(11)->startOfMonth();
            $groupFormat = '%Y-%m';
            $labelFormat = 'M Y';
        } else {
            $firstDates = collect([
                User::min('created_at'),
                Course::min('created_at'),
                Enrollment::min('enrolled_at'),
            ])->filter();

            $startDate = $firstDates->isNotEmpty()
                ? Carbon::parse($firstDates->min())->startOfMonth()
                : $endDate->copy()->startOfMonth();

            $groupFormat = '%Y-%m';
            $labelFormat = 'M Y';
        }

        $periods = collect();
        $cursor = $startDate->copy();

        if (in_array($this->period, ['7d', '30d'], true)) {
            while ($cursor->lte($endDate)) {
                $periods->push([
                    'key' => $cursor->format('Y-m-d'),
                    'label' => $cursor->translatedFormat($labelFormat),
                ]);

                $cursor->addDay();
            }
        } else {
            while ($cursor->lte($endDate)) {
                $periods->push([
                    'key' => $cursor->format('Y-m'),
                    'label' => $cursor->translatedFormat($labelFormat),
                ]);

                $cursor->addMonth();
            }
        }

        $userData = DB::table('users')
            ->selectRaw("DATE_FORMAT(created_at, '{$groupFormat}') as period, COUNT(*) as total")
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->pluck('total', 'period');

        $courseData = DB::table('courses')
            ->selectRaw("DATE_FORMAT(created_at, '{$groupFormat}') as period, COUNT(*) as total")
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('period')
            ->pluck('total', 'period');

        $enrollmentData = DB::table('enrollments')
            ->selectRaw("DATE_FORMAT(enrolled_at, '{$groupFormat}') as period, COUNT(*) as total")
            ->whereBetween('enrolled_at', [$startDate, $endDate])
            ->groupBy('period')
            ->pluck('total', 'period');

        $rows = collect([
            ['TUT.EDU - ANALYTICS REPORT'],
            ['Periode', strtoupper($this->period)],
            ['Tanggal Export', now()->format('d-m-Y H:i:s')],
            [],
            ['RINGKASAN PLATFORM'],
            ['Metrik', 'Jumlah'],
            ['Total Pengguna', $totalUsers],
            ['Total Admin', $totalAdmins],
            ['Total Kelas', $totalCourses],
            ['Total Enrollment', $totalEnrollments],
            [],
            ['DISTRIBUSI STATUS KELAS'],
            ['Status', 'Jumlah'],
            ['Draft', $totalDraft],
            ['Pending', $totalPending],
            ['Published', $totalPublished],
            ['Rejected', $totalRejected],
            [],
            ['PERTUMBUHAN ANALYTICS'],
            ['Periode', 'Pengguna Baru', 'Kelas Baru', 'Enrollment Baru'],
        ]);

        foreach ($periods as $item) {
            $key = $item['key'];

            $rows->push([
                $item['label'],
                (int) ($userData[$key] ?? 0),
                (int) ($courseData[$key] ?? 0),
                (int) ($enrollmentData[$key] ?? 0),
            ]);
        }

        return $rows;
    }
}
