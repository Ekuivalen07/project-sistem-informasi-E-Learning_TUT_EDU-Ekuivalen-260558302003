<?php

namespace App\Http\Controllers;

use App\Exports\AnalyticsExport;
use App\Models\User;
use App\Services\AnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analyticsService
    ) {}

    public function dashboard(Request $request): View
    {
        $report = $this->analyticsService->buildReport(
            $request->query('period', '12m')
        );

        $recentUsers = User::query()
            ->select(['id', 'name', 'email', 'role', 'created_at'])
            ->latest()
            ->take(5)
            ->get();

        return view('admin.dashboard', [
            ...$report,
            'recentUsers' => $recentUsers,
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $period = $this->analyticsService->normalizePeriod(
            $request->query('period', '12m')
        );

        return Excel::download(
            new AnalyticsExport($period),
            'TUT-EDU-Analytics-'.now()->format('Y-m-d-His').'.xlsx'
        );
    }

    public function exportPdf(Request $request): Response
    {
        $report = $this->analyticsService->buildReport(
            $request->query('period', '12m')
        );

        $pdf = Pdf::loadView('admin.reports.analytics-pdf', [
            'period' => $report['period'],
            'exportDate' => now()->format('d-m-Y H:i:s'),
            'totalUsers' => $report['totalUsers'],
            'totalAdmins' => $report['totalAdmins'],
            'totalCourses' => $report['totalCourses'],
            'totalEnrollments' => $report['totalEnrollments'],
            'courseStatuses' => $report['courseStatuses'],
            'growthData' => $report['growthData'],
        ])->setPaper('a4', 'landscape');

        return $pdf->download(
            'TUT-EDU-Analytics-'.now()->format('Y-m-d-His').'.pdf'
        );
    }
}
