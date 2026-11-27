@php
    use App\Models\User;
    use App\Models\Course;
    use App\Models\Enrollment;
    use Illuminate\Support\Facades\DB;
    use Carbon\Carbon;

    abort_unless(auth()->check() && auth()->user()->role === 'admin', 403);

    // ==========================================
    // STATISTIK PENGGUNA (AGREGASI TUNGGAL)
    // ==========================================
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

    // ==========================================
    // STATISTIK KELAS & ANTREAN REVIEW (AGREGASI TUNGGAL)
    // ==========================================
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

    // ==========================================
    // STATISTIK ENROLLMENT
    // ==========================================
    $totalEnrollments = Enrollment::count();

    // ==========================================
    // LIMA PENGGUNA TERBARU
    // ==========================================
    $recentUsers = User::latest()->take(5)->get();

    // ==========================================
    // FILTER PERIODE ANALYTICS
    // ==========================================
    $allowedPeriods = ['7d', '30d', '6m', '12m', 'all'];

    $period = request()->query('period', '12m');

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
        $firstUser = User::min('created_at');
        $firstCourse = Course::min('created_at');
        $firstEnrollment = Enrollment::min('enrolled_at');

        $firstDates = collect([
            $firstUser,
            $firstCourse,
            $firstEnrollment,
        ])->filter();

        $startDate = $firstDates->isNotEmpty()
            ? Carbon::parse($firstDates->min())->startOfMonth()
            : $endDate->copy()->startOfMonth();

        $groupFormat = '%Y-%m';
        $labelFormat = 'M Y';
    }

    // ==========================================
    // MEMBUAT LABEL PERIODE
    // ==========================================
    $months = collect();
    $cursor = $startDate->copy();

    if ($period === '7d' || $period === '30d') {
        while ($cursor->lte($endDate)) {
            $months->push([
                'key' => $cursor->format('Y-m-d'),
                'label' => $cursor->translatedFormat($labelFormat),
            ]);

            $cursor->addDay();
        }
    } else {
        while ($cursor->lte($endDate)) {
            $months->push([
                'key' => $cursor->format('Y-m'),
                'label' => $cursor->translatedFormat($labelFormat),
            ]);

            $cursor->addMonth();
        }
    }

    $chartLabels = $months->pluck('label')->all();

    $userGrowthData = DB::table('users')
        ->selectRaw("DATE_FORMAT(created_at, '{$groupFormat}') as period, COUNT(*) as total")
        ->whereBetween('created_at', [$startDate, $endDate])
        ->groupBy('period')
        ->pluck('total', 'period');

    $courseGrowthData = DB::table('courses')
        ->selectRaw("DATE_FORMAT(created_at, '{$groupFormat}') as period, COUNT(*) as total")
        ->whereBetween('created_at', [$startDate, $endDate])
        ->groupBy('period')
        ->pluck('total', 'period');

    $enrollmentGrowthData = DB::table('enrollments')
        ->selectRaw("DATE_FORMAT(enrolled_at, '{$groupFormat}') as period, COUNT(*) as total")
        ->whereBetween('enrolled_at', [$startDate, $endDate])
        ->groupBy('period')
        ->pluck('total', 'period');

    $userGrowth = $months->map(
        fn ($item) => (int) ($userGrowthData[$item['key']] ?? 0)
    )->all();

    $courseGrowth = $months->map(
        fn ($item) => (int) ($courseGrowthData[$item['key']] ?? 0)
    )->all();

    $enrollmentGrowth = $months->map(
        fn ($item) => (int) ($enrollmentGrowthData[$item['key']] ?? 0)
    )->all();

    $courseStatusLabels = [
        'Draft',
        'Pending',
        'Published',
        'Rejected',
    ];

    $courseStatusData = [
        $totalDraft,
        $totalPending,
        $totalPublished,
        $totalRejected,
    ];
@endphp

<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#FDFBF7">
    <title>Admin Dashboard | TUT.EDU</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="min-h-screen overflow-x-hidden bg-tut-background font-sans text-tut-ink antialiased">

<x-admin-shell>

    {{-- HERO HEADER --}}
    <header class="tut-hero-surface relative overflow-hidden rounded-tut-lg p-6 text-white shadow-tut-card sm:p-8">
        <div class="relative z-10 flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
            <div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-accent ring-1 ring-inset ring-white/20">
                    <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                    TUT.EDU Administration
                </span>

                <h1 class="mt-3.5 text-2xl font-bold tracking-tight sm:text-3xl lg:text-4xl">
                    Executive Dashboard
                </h1>

                <p class="mt-2 text-sm text-white/85">
                    Selamat datang, <strong class="font-semibold text-white">{{ auth()->user()->name }}</strong> — kelola operasional dan analitik TUT.EDU dari satu tempat.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('admin.analytics.export', ['period' => $period]) }}"
                    class="tut-btn-accent px-4 py-2.5 text-xs"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span>Export Excel</span>
                </a>

                <a
                    href="{{ route('admin.analytics.export-pdf', ['period' => $period]) }}"
                    class="inline-flex items-center gap-2 rounded-tut-md bg-white/15 px-4 py-2.5 text-xs font-semibold text-white ring-1 ring-inset ring-white/25 backdrop-blur-sm transition-colors hover:bg-white/25"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                    </svg>
                    <span>Export PDF</span>
                </a>
            </div>
        </div>
    </header>

    {{-- EXECUTIVE SUMMARY (4 KPI UTAMA) --}}
    <section class="mt-8" aria-labelledby="executive-summary-heading">
        <div class="mb-5">
            <span class="tut-eyebrow">Executive Analytics</span>
            <h2 id="executive-summary-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                Ringkasan Eksekutif Platform
            </h2>
            <p class="mt-1 text-xs text-tut-muted">
                Pemantauan utama pertumbuhan pengguna, kelas terpublikasi, komposisi Official vs Community, dan antrean review.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {{-- 1. TOTAL REGISTERED USERS --}}
            <article class="tut-card flex flex-col justify-between p-5">
                <div>
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Registered Users</p>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-tut-primary-soft text-tut-primary">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                            </svg>
                        </span>
                    </div>
                    <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">
                        {{ number_format($totalRegisteredUsers, 0, ',', '.') }}
                    </p>
                </div>

                <p class="mt-3 text-xs text-tut-muted">
                    @if ($totalRegisteredUsers > 0)
                        {{ number_format($totalUsers, 0, ',', '.') }} pengguna · {{ number_format($totalAdmins, 0, ',', '.') }} admin
                    @else
                        Belum ada akun terdaftar
                    @endif
                </p>
            </article>

            {{-- 2. TOTAL PUBLISHED CLASSES --}}
            <article class="tut-card flex flex-col justify-between p-5">
                <div>
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Published Classes</p>
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-tut-success-soft text-tut-success">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </span>
                    </div>
                    <p class="mt-3 font-mono text-3xl font-bold text-tut-primary">
                        {{ number_format($totalPublished, 0, ',', '.') }}
                    </p>
                </div>

                <p class="mt-3 text-xs text-tut-muted">
                    {{ $totalPublished > 0 ? 'Kelas aktif siap dipelajari di katalog' : 'Belum ada kelas yang dipublikasikan' }}
                </p>
            </article>

            {{-- 3. OFFICIAL VS COMMUNITY --}}
            <article class="tut-card flex flex-col justify-between p-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Official vs Community</p>
                    <div class="mt-3 flex items-baseline gap-2 font-mono">
                        <span class="text-3xl font-bold text-tut-primary">{{ number_format($publishedOfficial, 0, ',', '.') }}</span>
                        <span class="text-xs font-medium text-tut-muted">vs</span>
                        <span class="text-3xl font-bold text-tut-ink">{{ number_format($publishedCommunity, 0, ',', '.') }}</span>
                    </div>
                </div>

                <div class="mt-3">
                    @if ($totalPublished > 0)
                        <div class="flex h-2 w-full overflow-hidden rounded-full bg-tut-surface-subtle">
                            <div class="bg-tut-primary" style="width: {{ $officialSharePercent }}%" title="Official {{ $officialSharePercent }}%"></div>
                            <div class="bg-tut-accent" style="width: {{ $communitySharePercent }}%" title="Community {{ $communitySharePercent }}%"></div>
                        </div>
                        <p class="mt-1.5 text-[11px] text-tut-muted">
                            {{ $officialSharePercent }}% Official · {{ $communitySharePercent }}% Community
                        </p>
                    @else
                        <p class="text-xs text-tut-muted">Belum ada data perbandingan</p>
                    @endif
                </div>
            </article>

            {{-- 4. PENDING REVIEW QUEUE --}}
            <article class="tut-card flex flex-col justify-between p-5 {{ $pendingReviewQueue > 0 ? 'border-amber-300 bg-tut-warning-soft/50' : '' }}">
                <div>
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Review Queue</p>
                        <span class="h-2.5 w-2.5 rounded-full {{ $pendingReviewQueue > 0 ? 'bg-tut-warning animate-pulse' : 'bg-tut-success' }}"></span>
                    </div>
                    <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">
                        {{ number_format($pendingReviewQueue, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-tut-muted">
                        {{ $pendingReviewQueue > 0 ? 'Kelas komunitas menunggu review' : 'Antrean review kosong' }}
                    </p>
                </div>

                <div class="mt-3">
                    <a href="{{ route('admin.courses.review') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-tut-primary hover:underline">
                        <span>{{ $pendingReviewQueue > 0 ? 'Periksa Antrean' : 'Buka Review Queue' }}</span>
                        <span>&rarr;</span>
                    </a>
                </div>
            </article>
        </div>

        {{-- OFFICIAL VS COMMUNITY BAR BREAKDOWN --}}
        <div class="tut-card mt-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-tut-ink">
                    Perbandingan Kelas Dipublikasikan: Official Classes vs Community Classes
                </h3>
                <span class="font-mono text-xs text-tut-muted">
                    Total dipublikasikan: {{ number_format($totalPublished, 0, ',', '.') }} kelas
                </span>
            </div>

            @if ($totalPublished > 0)
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <div class="rounded-xl border border-tut-border bg-tut-background p-4">
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span class="text-tut-ink">Official Classes (TUT.EDU)</span>
                            <span class="font-mono text-tut-primary">{{ number_format($publishedOfficial, 0, ',', '.') }} ({{ $officialSharePercent }}%)</span>
                        </div>
                        <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-tut-surface-subtle">
                            <div class="h-full rounded-full bg-tut-primary" style="width: {{ $officialSharePercent }}%"></div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-tut-border bg-tut-background p-4">
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span class="text-tut-ink">Community Classes (Kreator)</span>
                            <span class="font-mono text-tut-ink">{{ number_format($publishedCommunity, 0, ',', '.') }} ({{ $communitySharePercent }}%)</span>
                        </div>
                        <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-tut-surface-subtle">
                            <div class="h-full rounded-full bg-tut-accent" style="width: {{ $communitySharePercent }}%"></div>
                        </div>
                    </div>
                </div>
            @else
                <div class="mt-4 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-4 text-center text-xs text-tut-muted">
                    Belum ada kelas berstatus published untuk dibandingkan antara Official dan Community.
                </div>
            @endif
        </div>
    </section>

    {{-- PLATFORM OVERVIEW & COURSE STATUS STRIP --}}
    <section class="mt-8 grid gap-4 lg:grid-cols-2">
        <div class="tut-card p-5">
            <span class="tut-eyebrow">Platform Overview</span>
            <h2 class="mt-1 text-base font-bold text-tut-ink">Total Entitas Sistem</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-tut-border bg-tut-background p-3.5">
                    <p class="text-[11px] font-medium text-tut-muted">Users</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $totalUsers }}</p>
                </div>
                <div class="rounded-xl border border-tut-border bg-tut-background p-3.5">
                    <p class="text-[11px] font-medium text-tut-muted">Admin</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $totalAdmins }}</p>
                </div>
                <div class="rounded-xl border border-tut-border bg-tut-background p-3.5">
                    <p class="text-[11px] font-medium text-tut-muted">Classes</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-primary">{{ $totalCourses }}</p>
                </div>
                <div class="rounded-xl border border-tut-border bg-tut-background p-3.5">
                    <p class="text-[11px] font-medium text-tut-muted">Enrollments</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $totalEnrollments }}</p>
                </div>
            </div>
        </div>

        <div class="tut-card p-5">
            <span class="tut-eyebrow">Course Statistics</span>
            <h2 class="mt-1 text-base font-bold text-tut-ink">Distribusi Status Kelas</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-tut-border bg-tut-surface-subtle/60 p-3.5">
                    <p class="text-[11px] font-medium text-tut-muted">Draft</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $totalDraft }}</p>
                </div>
                <div class="rounded-xl border border-amber-200 bg-tut-warning-soft/60 p-3.5">
                    <p class="text-[11px] font-medium text-tut-warning">Pending</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-warning">{{ $totalPending }}</p>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-tut-success-soft/60 p-3.5">
                    <p class="text-[11px] font-medium text-tut-success">Published</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-success">{{ $totalPublished }}</p>
                </div>
                <div class="rounded-xl border border-red-200 bg-tut-danger-soft/60 p-3.5">
                    <p class="text-[11px] font-medium text-tut-danger">Rejected</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-danger">{{ $totalRejected }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ANALYTICS CHARTS --}}
    <section class="mt-8">
        <div class="mb-5 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <span class="tut-eyebrow">Platform Analytics</span>
                <h2 class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                    Growth &amp; Performance
                </h2>
                <p class="mt-1 text-xs text-tut-muted">
                    Perkembangan pengguna, kelas, dan aktivitas pembelajaran berdasarkan periode pilihan.
                </p>
            </div>

            <form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2.5">
                <label for="period" class="text-xs font-semibold text-tut-muted">Periode:</label>
                <select
                    id="period"
                    name="period"
                    onchange="this.form.submit()"
                    class="tut-input w-40 py-2 text-xs font-semibold"
                >
                    <option value="7d" {{ $period === '7d' ? 'selected' : '' }}>7 Days</option>
                    <option value="30d" {{ $period === '30d' ? 'selected' : '' }}>30 Days</option>
                    <option value="6m" {{ $period === '6m' ? 'selected' : '' }}>6 Months</option>
                    <option value="12m" {{ $period === '12m' ? 'selected' : '' }}>12 Months</option>
                    <option value="all" {{ $period === 'all' ? 'selected' : '' }}>All Time</option>
                </select>
            </form>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <div class="tut-card p-5">
                <h3 class="text-sm font-bold text-tut-ink">User Growth</h3>
                <p class="mb-4 text-xs text-tut-muted">Jumlah pengguna baru pada periode terpilih.</p>
                <div class="relative h-64">
                    <canvas id="userGrowthChart"></canvas>
                </div>
            </div>

            <div class="tut-card p-5">
                <h3 class="text-sm font-bold text-tut-ink">Course Growth</h3>
                <p class="mb-4 text-xs text-tut-muted">Jumlah kelas baru yang dibuat pada periode terpilih.</p>
                <div class="relative h-64">
                    <canvas id="courseGrowthChart"></canvas>
                </div>
            </div>

            <div class="tut-card p-5">
                <h3 class="text-sm font-bold text-tut-ink">Enrollment Growth</h3>
                <p class="mb-4 text-xs text-tut-muted">Jumlah pendaftaran peserta kelas pada periode terpilih.</p>
                <div class="relative h-64">
                    <canvas id="enrollmentGrowthChart"></canvas>
                </div>
            </div>

            <div class="tut-card p-5">
                <h3 class="text-sm font-bold text-tut-ink">Course Status Distribution</h3>
                <p class="mb-4 text-xs text-tut-muted">Perbandingan status seluruh kelas di platform.</p>
                <div class="relative mx-auto h-64 max-w-xs">
                    <canvas id="courseStatusChart"></canvas>
                </div>
            </div>
        </div>
    </section>

    {{-- MANAGEMENT CENTER SHORTCUTS --}}
    <section class="mt-8">
        <div class="mb-5">
            <span class="tut-eyebrow">Administration</span>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                Management Center
            </h2>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <a href="{{ route('admin.users.index') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-primary text-[10px]">Governance</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Users Management</h3>
                <p class="mt-1 text-xs text-tut-muted">Kelola pengguna, role, serta pemblokiran dan aktivasi akun.</p>
            </a>

            <a href="{{ route('admin.courses.index') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-accent text-[10px]">Catalog</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Central Course Management</h3>
                <p class="mt-1 text-xs text-tut-muted">Kelola seluruh kelas, status publikasi, dan pengarsipan.</p>
            </a>

            <a href="{{ route('admin.courses.review') }}" class="tut-card-interactive p-5">
                <span class="inline-flex rounded-full bg-tut-warning-soft px-2.5 py-0.5 text-[10px] font-semibold text-tut-warning">
                    {{ $pendingReviewQueue }} Pending
                </span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Review Queue</h3>
                <p class="mt-1 text-xs text-tut-muted">Tinjau pengajuan kelas komunitas sebelum dipublikasikan.</p>
            </a>

            <a href="{{ route('admin.courses.history') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-neutral text-[10px]">Archive</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Review History</h3>
                <p class="mt-1 text-xs text-tut-muted">Riwayat keputusan kelas yang disetujui maupun ditolak.</p>
            </a>

            <a href="{{ route('admin.categories.index') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-neutral text-[10px]">Taxonomy</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Category Management</h3>
                <p class="mt-1 text-xs text-tut-muted">Kelola taksonomi dan kategori kelas teknologi.</p>
            </a>

            <a href="{{ route('admin.official-classes.index') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-primary text-[10px]">Official</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Official Class Studio</h3>
                <p class="mt-1 text-xs text-tut-muted">Buat dan publikasikan kurikulum resmi TUT.EDU.</p>
            </a>

            <a href="{{ route('admin.comments.index') }}" class="tut-card-interactive p-5">
                <span class="tut-badge-accent text-[10px]">Moderation</span>
                <h3 class="mt-3 text-base font-bold text-tut-ink">Community Content Moderation</h3>
                <p class="mt-1 text-xs text-tut-muted">Pantau, sembunyikan, dan pulihkan komentar diskusi kelas.</p>
            </a>
        </div>
    </section>

    {{-- RECENT USERS --}}
    <section class="mt-8">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <span class="tut-eyebrow">User Activity</span>
                <h2 class="mt-1 text-xl font-bold tracking-tight text-tut-ink">Recent Users</h2>
            </div>

            <a href="{{ route('admin.users.index') }}" class="text-xs font-semibold text-tut-primary hover:underline">
                Lihat Semua Pengguna &rarr;
            </a>
        </div>

        <div class="tut-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[600px] text-left text-sm">
                    <thead class="border-b border-tut-border bg-tut-surface-subtle/70 text-xs font-semibold uppercase tracking-wider text-tut-muted">
                        <tr>
                            <th class="px-5 py-3.5">Nama</th>
                            <th class="px-5 py-3.5">Email</th>
                            <th class="px-5 py-3.5">Role</th>
                            <th class="px-5 py-3.5">Tanggal Bergabung</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tut-border">
                        @forelse ($recentUsers as $user)
                            <tr class="transition-colors hover:bg-tut-background/70">
                                <td class="px-5 py-3.5 font-semibold text-tut-ink">
                                    <a href="{{ route('admin.users.show', ['user' => $user->id]) }}" class="hover:text-tut-primary">
                                        {{ $user->name }}
                                    </a>
                                </td>
                                <td class="px-5 py-3.5 text-xs text-tut-muted">{{ $user->email }}</td>
                                <td class="px-5 py-3.5">
                                    @if ($user->role === 'admin')
                                        <span class="tut-badge-primary text-[10px] uppercase">ADMIN</span>
                                    @else
                                        <span class="tut-badge-neutral text-[10px] uppercase">USER</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                    {{ $user->created_at?->format('d M Y') ?? '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-8 text-center text-sm text-tut-muted">
                                    Belum ada pengguna terdaftar.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

</x-admin-shell>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const chartLabels = @json($chartLabels);

        Chart.defaults.font.family = "'Instrument Sans', ui-sans-serif, system-ui, sans-serif";
        Chart.defaults.color = '#64748B';

        const commonOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#0F172A',
                    padding: 10,
                    cornerRadius: 8,
                    titleFont: { size: 12, weight: '600' },
                    bodyFont: { size: 12 }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    grid: { color: '#F1F5F9' },
                    border: { display: false }
                },
                x: {
                    grid: { display: false },
                    border: { display: false }
                }
            }
        };

        new Chart(document.getElementById('userGrowthChart'), {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Pengguna Baru',
                    data: @json($userGrowth),
                    borderColor: '#1E45FB',
                    backgroundColor: 'rgba(30, 69, 251, 0.10)',
                    borderWidth: 2.5,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#1E45FB'
                }]
            },
            options: commonOptions
        });

        new Chart(document.getElementById('courseGrowthChart'), {
            type: 'bar',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Kelas Dibuat',
                    data: @json($courseGrowth),
                    backgroundColor: '#1E45FB',
                    hoverBackgroundColor: '#1537DB',
                    borderRadius: 6,
                    borderSkipped: false
                }]
            },
            options: commonOptions
        });

        new Chart(document.getElementById('enrollmentGrowthChart'), {
            type: 'line',
            data: {
                labels: chartLabels,
                datasets: [{
                    label: 'Enrollment',
                    data: @json($enrollmentGrowth),
                    borderColor: '#16A34A',
                    backgroundColor: 'rgba(22, 163, 74, 0.10)',
                    borderWidth: 2.5,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#16A34A'
                }]
            },
            options: commonOptions
        });

        new Chart(document.getElementById('courseStatusChart'), {
            type: 'doughnut',
            data: {
                labels: @json($courseStatusLabels),
                datasets: [{
                    data: @json($courseStatusData),
                    backgroundColor: ['#CBD5E1', '#F59E0B', '#1E45FB', '#EF4444'],
                    borderColor: '#FFFFFF',
                    borderWidth: 3,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 16,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            font: { size: 12 }
                        }
                    }
                }
            }
        });
    });
</script>

</body>
</html>