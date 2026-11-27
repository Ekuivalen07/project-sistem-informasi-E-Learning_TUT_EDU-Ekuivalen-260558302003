<?php

use App\Http\Controllers\CertificateFileController;
use Illuminate\Support\Facades\Route;
use App\Exports\AnalyticsExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\User;
use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

Route::view('/', 'welcome');

Route::livewire('/register', 'auth.register')
    ->name('register');

Route::livewire('/login', 'auth.login')
    ->name('login');

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::livewire('/dashboard', 'dashboard')
    ->middleware('auth')
    ->name('dashboard');

Route::livewire('/courses', 'courses.index')
    ->middleware('auth')
    ->name('courses.index');

Route::livewire('/courses/{course}', 'courses.show')
    ->name('courses.show');

Route::livewire('/profile/{username}', 'profile.show')
    ->name('profile.show');

Route::get('/profile/{username}/certificates/{certificate}', CertificateFileController::class)
    ->name('profile.certificates.file');

Route::livewire('/settings/profile', 'profile.settings')
    ->middleware('auth')
    ->name('profile.settings');

Route::livewire('/settings/certificates', 'profile.certificates')
    ->middleware('auth')
    ->name('profile.certificates');

Route::livewire('/my-classes', 'courses.my-classes')
    ->middleware('auth')
    ->name('courses.my-classes');

Route::livewire('/my-classes/{course}/curriculum', 'courses.curriculum')
    ->middleware('auth')
    ->name('courses.curriculum');

Route::livewire('/my-classes/{course}/quizzes', 'courses.quizzes')
    ->middleware('auth')
    ->name('courses.quizzes');

Route::livewire('/create-course', 'courses.create')
    ->middleware('auth')
    ->name('courses.create');

Route::livewire('/learn/{course}/quiz/{quiz}/history', 'learning.quiz-history')
    ->middleware('auth')
    ->name('learning.quiz-history');

Route::livewire('/learn/{course}/quiz/{quiz}/review/{attempt}', 'learning.quiz-review')
    ->middleware('auth')
    ->name('learning.quiz-review');

Route::livewire('/learn/{course}/{lesson?}', 'learning.show')
    ->middleware('auth')
    ->name('learning.show');

Route::livewire('/learn/{course}/quiz/{quiz}', 'learning.quiz')
    ->middleware('auth')
    ->name('learning.quiz');

Route::livewire('/tut-ai', 'learning.tut-ai')
    ->middleware('auth')
    ->name('learning.ai');

// Halaman khusus Admin
Route::view('/admin', 'admin.dashboard')
    ->middleware(['auth', 'admin'])
    ->name('admin.dashboard');

Route::livewire('/admin/courses', 'admin.courses.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.index');

Route::livewire('/admin/courses/review', 'admin.courses.review')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.review');

Route::livewire('/admin/courses/history', 'admin.courses.history')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.history');

Route::livewire('/admin/courses/{course}/review', 'admin.courses.show-review')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.show-review');

Route::livewire('/admin/courses/{course}/curriculum', 'admin.courses.curriculum')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.curriculum');

Route::livewire('/admin/courses/{course}/quizzes', 'admin.courses.quizzes.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.quizzes.index');

Route::livewire('/admin/courses/{course}/quizzes/{quiz}/builder', 'admin.courses.quizzes.builder')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.quizzes.builder');

Route::livewire('/admin/courses/{course}/quizzes/{quiz}/preview', 'admin.courses.quizzes.preview')
    ->middleware(['auth', 'admin'])
    ->name('admin.courses.quizzes.preview');

Route::livewire('/admin/users', 'admin.users.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.users.index');

Route::livewire('/admin/users/{user}', 'admin.users.show')
    ->middleware(['auth', 'admin'])
    ->name('admin.users.show');

Route::livewire('/admin/categories', 'admin.categories.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.categories.index');

Route::livewire('/admin/official-classes', 'admin.official-classes.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.official-classes.index');

Route::livewire('/admin/comments', 'admin.comments.index')
    ->middleware(['auth', 'admin'])
    ->name('admin.comments.index');

Route::get('/admin/analytics/export', function (Request $request) {
    $period = $request->query('period', '12m');

    return Excel::download(
        new AnalyticsExport($period),
        'TUT-EDU-Analytics-' . now()->format('Y-m-d-His') . '.xlsx'
    );
})
    ->middleware(['auth', 'admin'])
    ->name('admin.analytics.export');

Route::get('/admin/analytics/export-pdf', function (Request $request) {
    $allowedPeriods = ['7d', '30d', '6m', '12m', 'all'];

    $period = $request->query('period', '12m');

    if (! in_array($period, $allowedPeriods, true)) {
        $period = '12m';
    }

    $endDate = Carbon::now();

    if ($period === '7d') {
        $startDate = $endDate->copy()->subDays(6)->startOfDay();
        $groupFormat = '%Y-%m-%d';
        $labelFormat = 'd M';
    } elseif ($period === '30d') {
        $startDate = $endDate->copy()->subDays(29)->startOfDay();
        $groupFormat = '%Y-%m-%d';
        $labelFormat = 'd M';
    } elseif ($period === '6m') {
        $startDate = $endDate->copy()->subMonths(5)->startOfMonth();
        $groupFormat = '%Y-%m';
        $labelFormat = 'M Y';
    } elseif ($period === '12m') {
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

    // Membuat label periode
    $periods = collect();
    $cursor = $startDate->copy();

    if (in_array($period, ['7d', '30d'], true)) {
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

    // Data pertumbuhan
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

    $growthData = $periods->map(function ($item) use (
        $userData,
        $courseData,
        $enrollmentData
    ) {
        $key = $item['key'];

        return [
            'label' => $item['label'],
            'users' => (int) ($userData[$key] ?? 0),
            'courses' => (int) ($courseData[$key] ?? 0),
            'enrollments' => (int) ($enrollmentData[$key] ?? 0),
        ];
    });

    // Ringkasan platform
    $totalUsers = User::where('role', 'user')->count();
    $totalAdmins = User::where('role', 'admin')->count();
    $totalCourses = Course::count();
    $totalEnrollments = Enrollment::count();

    // Status kelas
    $courseStatuses = [
        'Draft' => Course::where('status', 'draft')->count(),
        'Pending' => Course::where('status', 'pending')->count(),
        'Published' => Course::where('status', 'published')->count(),
        'Rejected' => Course::where('status', 'rejected')->count(),
    ];

    $pdf = Pdf::loadView('admin.reports.analytics-pdf', [
        'period' => $period,
        'exportDate' => now()->format('d-m-Y H:i:s'),
        'totalUsers' => $totalUsers,
        'totalAdmins' => $totalAdmins,
        'totalCourses' => $totalCourses,
        'totalEnrollments' => $totalEnrollments,
        'courseStatuses' => $courseStatuses,
        'growthData' => $growthData,
    ])->setPaper('a4', 'landscape');

    return $pdf->download(
        'TUT-EDU-Analytics-' . now()->format('Y-m-d-His') . '.pdf'
    );
})
    ->middleware(['auth', 'admin'])
    ->name('admin.analytics.export-pdf');
