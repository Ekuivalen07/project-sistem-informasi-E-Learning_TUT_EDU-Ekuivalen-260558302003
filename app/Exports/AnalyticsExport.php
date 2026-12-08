<?php

namespace App\Exports;

use App\Services\AnalyticsService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;

class AnalyticsExport implements FromCollection
{
    public function __construct(
        protected string $period = '12m'
    ) {}

    public function collection(): Collection
    {
        $report = app(AnalyticsService::class)->buildReport($this->period);

        $rows = collect([
            ['TUT.EDU - ANALYTICS REPORT'],
            ['Periode', strtoupper((string) $report['period'])],
            ['Tanggal Export', now()->format('d-m-Y H:i:s')],
            [],
            ['RINGKASAN PLATFORM'],
            ['Metrik', 'Jumlah'],
            ['Total Pengguna', $report['totalUsers']],
            ['Total Admin', $report['totalAdmins']],
            ['Total Kelas', $report['totalCourses']],
            ['Total Enrollment', $report['totalEnrollments']],
            [],
            ['DISTRIBUSI STATUS KELAS'],
            ['Status', 'Jumlah'],
            ['Draft', $report['totalDraft']],
            ['Pending', $report['totalPending']],
            ['Published', $report['totalPublished']],
            ['Rejected', $report['totalRejected']],
            [],
            ['PERTUMBUHAN ANALYTICS'],
            ['Periode', 'Pengguna Baru', 'Kelas Baru', 'Enrollment Baru'],
        ]);

        foreach ($report['growthData'] as $item) {
            $rows->push([
                $item['label'],
                (int) $item['users'],
                (int) $item['courses'],
                (int) $item['enrollments'],
            ]);
        }

        return $rows;
    }
}
