<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Progress;
use Livewire\Component;
use Illuminate\Support\Facades\Auth;

new class extends Component
{
    public function logout()
    {
        Auth::logout();

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return $this->redirect('/login', navigate: true);
    }

    public function render()
    {
        $userId = Auth::id();

        $enrollments = Enrollment::query()
            ->where('user_id', $userId)
            ->orderByDesc('enrolled_at')
            ->get()
            ->unique('course_id')
            ->values();

        $courseIds = $enrollments->pluck('course_id')->all();

        $courses = Course::with([
            'category',
            'creator',
            'chapters' => fn ($query) => $query->orderBy('order'),
            'chapters.lessons' => fn ($query) => $query->orderBy('order'),
        ])
            ->where('status', 'published')
            ->whereIn('id', $courseIds)
            ->get()
            ->keyBy('id');

        $completedLessonIdsByCourse = $courses->isNotEmpty()
            ? Progress::query()
                ->where('user_id', $userId)
                ->whereIn('course_id', $courses->keys()->all())
                ->where('completed', true)
                ->get(['course_id', 'lesson_id'])
                ->groupBy('course_id')
                ->map(fn ($rows) => $rows->pluck('lesson_id')->map(fn ($id) => (int) $id)->unique())
            : collect();

        $myLearning = $enrollments->map(function ($enrollment) use ($courses, $completedLessonIdsByCourse) {
            $course = $courses->get($enrollment->course_id);

            if (! $course) {
                return null;
            }

            $lessonIds = $course->chapters
                ->flatMap(fn ($chapter) => $chapter->lessons->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $totalLessons = $lessonIds->count();
            $completedSet = $completedLessonIdsByCourse->get($course->id, collect());
            $completedLessons = $lessonIds->intersect($completedSet)->count();

            $progressPercent = $totalLessons > 0
                ? (int) floor(min(100, ($completedLessons / $totalLessons) * 100))
                : 0;

            $isCompleted = $totalLessons > 0 && $completedLessons >= $totalLessons;

            return [
                'course' => $course,
                'enrolled_at' => $enrollment->enrolled_at,
                'total_lessons' => $totalLessons,
                'completed_lessons' => $completedLessons,
                'progress' => $progressPercent,
                'is_completed' => $isCompleted,
                'status_label' => $isCompleted ? 'Completed' : 'In Progress',
            ];
        })->filter()->values();

        $inProgressCourses = $myLearning->where('is_completed', false)->values();
        $completedCourses = $myLearning->where('is_completed', true)->values();

        return view('components.dashboard', [
            'myLearning' => $myLearning,
            'inProgressCourses' => $inProgressCourses,
            'completedCourses' => $completedCourses,
            'enrolledCount' => $myLearning->count(),
            'inProgressCount' => $inProgressCourses->count(),
            'completedCount' => $completedCourses->count(),
            'overallProgress' => $myLearning->count() > 0
                ? (int) floor($myLearning->avg('progress'))
                : 0,
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-8 sm:py-10">

        <!-- WELCOME HERO -->
        @php
            $dashUser = Auth::user();
            $dashAvatarUrl = null;
            if (filled($dashUser?->profile_photo)) {
                $rawDashPhoto = trim((string) $dashUser->profile_photo);
                $isDashExternal = str_starts_with($rawDashPhoto, 'http://') || str_starts_with($rawDashPhoto, 'https://');
                $normalizedDashPhoto = ltrim((string) preg_replace('~^/?storage/~', '', $rawDashPhoto), '/');
                $dashAvatarUrl = $isDashExternal ? $rawDashPhoto : asset('storage/' . $normalizedDashPhoto);
            }
            $dashInitial = strtoupper(mb_substr((string) ($dashUser?->name ?? 'U'), 0, 1));
        @endphp

        <section id="overview" class="tut-hero-surface relative overflow-hidden rounded-tut-lg p-6 text-white shadow-tut-card sm:p-10">
            <div class="relative z-10 grid items-center gap-8 lg:grid-cols-12">
                <div class="lg:col-span-8">
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($dashAvatarUrl)
                            <img
                                src="{{ $dashAvatarUrl }}"
                                alt="Avatar {{ $dashUser?->name }}"
                                class="h-11 w-11 shrink-0 rounded-full object-cover ring-2 ring-white/40"
                            >
                        @else
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-tut-accent text-sm font-bold text-tut-ink ring-2 ring-white/30">
                                {{ $dashInitial }}
                            </div>
                        @endif

                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-accent ring-1 ring-inset ring-white/20 backdrop-blur-sm">
                            <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                            Your Learning Space
                        </span>
                    </div>

                    <h1 class="mt-5 text-3xl font-bold leading-tight tracking-tight sm:text-4xl">
                        Hey, {{ $dashUser?->name }}!
                        <span class="block text-tut-accent">Siap naik level hari ini?</span>
                    </h1>

                    <p class="mt-3 max-w-xl text-sm leading-relaxed text-white/85 sm:text-base">
                        Temukan skill IT baru, bangun kelas untuk komunitas, dan tunjukkan progres belajarmu di portofolio publik TUT.EDU.
                    </p>

                    <div class="mt-7 flex flex-wrap gap-3">
                        <a href="{{ route('courses.index') }}" class="tut-btn-accent px-5 py-2.5">
                            <span>Explore Classes</span>
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>

                        <a
                            href="{{ route('courses.my-classes') }}"
                            class="inline-flex items-center gap-2 rounded-tut-md bg-white/15 px-5 py-2.5 text-sm font-semibold text-white ring-1 ring-inset ring-white/25 backdrop-blur-sm transition-colors hover:bg-white/25"
                        >
                            <span>My Classes</span>
                        </a>

                        <a
                            href="{{ route('courses.create') }}"
                            class="inline-flex items-center gap-2 rounded-tut-md bg-white px-5 py-2.5 text-sm font-semibold text-tut-ink shadow-tut-xs transition-colors hover:bg-tut-surface-subtle"
                        >
                            <span>Create a Class</span>
                            <svg class="h-4 w-4 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Signature Identity Card (Modernized) -->
                <div class="hidden lg:col-span-4 lg:block">
                    <div class="rotate-2 rounded-2xl bg-tut-accent p-6 text-tut-ink shadow-xl ring-1 ring-black/5 transition-transform duration-300 hover:rotate-0">
                        <div class="flex items-center justify-between">
                            <span class="font-mono text-xs font-bold uppercase tracking-widest">TUT.EDU</span>
                            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-tut-ink text-tut-accent">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                                    <line x1="12" y1="4" x2="12" y2="20"></line>
                                    <line x1="5.07" y1="8" x2="18.93" y2="16"></line>
                                    <line x1="5.07" y1="16" x2="18.93" y2="8"></line>
                                </svg>
                            </span>
                        </div>

                        <div class="my-6 text-4xl font-bold leading-[1.05] tracking-tight">
                            LEARN.<br>BUILD.<br>SHARE.
                        </div>

                        <div class="border-t border-tut-ink/15 pt-3 text-xs font-medium text-tut-ink/80">
                            Your next skill starts here.
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- OVERVIEW & STATISTICS -->
        <section id="learning" class="mt-10">
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-end">
                <div>
                    <span class="tut-eyebrow">Your Overview</span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                        Learning at a glance
                    </h2>
                </div>
                <p class="text-sm text-tut-muted">
                    Ringkasan progres belajarmu di TUT.EDU.
                </p>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
                <!-- Enrolled -->
                <article class="tut-card p-6">
                    <div class="flex items-center justify-between">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                            </svg>
                        </div>
                        <span class="font-mono text-xs font-medium text-tut-muted">01</span>
                    </div>

                    <p class="mt-5 text-xs font-semibold uppercase tracking-wider text-tut-muted">Enrolled Classes</p>
                    <div class="mt-1.5 text-3xl font-bold tracking-tight text-tut-ink">{{ $enrolledCount }}</div>
                    <p class="mt-2 text-xs text-tut-muted">Total kelas aktif yang kamu ikuti.</p>
                </article>

                <!-- Overall Progress -->
                <article class="tut-card p-6">
                    <div class="flex items-center justify-between">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-tut-accent text-tut-ink">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" />
                            </svg>
                        </div>
                        <span class="font-mono text-xs font-medium text-tut-muted">02</span>
                    </div>

                    <p class="mt-5 text-xs font-semibold uppercase tracking-wider text-tut-muted">Learning Progress</p>
                    <div class="mt-1.5 flex items-baseline justify-between">
                        <span class="text-3xl font-bold tracking-tight text-tut-ink">{{ $overallProgress }}%</span>
                        <span class="text-xs font-medium text-tut-primary">Rata-rata</span>
                    </div>

                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                        <div class="h-full rounded-full bg-tut-primary transition-all duration-300" style="width: {{ $overallProgress }}%"></div>
                    </div>
                </article>

                <!-- Completed -->
                <article class="tut-card p-6 sm:col-span-2 xl:col-span-1">
                    <div class="flex items-center justify-between">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-tut-success-soft text-tut-success">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <span class="font-mono text-xs font-medium text-tut-muted">03</span>
                    </div>

                    <p class="mt-5 text-xs font-semibold uppercase tracking-wider text-tut-muted">Completed Classes</p>
                    <div class="mt-1.5 text-3xl font-bold tracking-tight text-tut-ink">{{ $completedCount }}</div>
                    <p class="mt-2 text-xs text-tut-muted">Kelas yang sudah berhasil kamu tuntaskan.</p>
                </article>
            </div>
        </section>

        <!-- QUICK ACCESS -->
        <section class="mt-12">
            <div>
                <span class="tut-eyebrow">Quick Access</span>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                    Mau mulai dari mana?
                </h2>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
                <!-- Explore -->
                <article id="explore" class="tut-card-interactive flex flex-col justify-between p-6">
                    <div>
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                                </svg>
                            </div>
                            <span class="tut-badge-primary">Learn</span>
                        </div>

                        <h3 class="mt-5 text-lg font-bold text-tut-ink">Explore IT Classes</h3>
                        <p class="mt-2 text-sm leading-relaxed text-tut-muted">
                            Jelajahi kelas pemrograman, web development, database, UI/UX, hingga AI dari Official dan komunitas.
                        </p>
                    </div>

                    <a href="{{ route('courses.index') }}" class="tut-btn-primary mt-6 w-full">
                        <span>Cari Kelas Baru</span>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                        </svg>
                    </a>
                </article>

                <!-- Create -->
                <article id="create" class="tut-card-interactive flex flex-col justify-between p-6">
                    <div>
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-accent text-tut-ink">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                                </svg>
                            </div>
                            <span class="tut-badge-accent">Build &amp; Share</span>
                        </div>

                        <h3 class="mt-5 text-lg font-bold text-tut-ink">Share Your Knowledge</h3>
                        <p class="mt-2 text-sm leading-relaxed text-tut-muted">
                            Ubah pengalaman belajarmu menjadi kelas terstruktur dan ajukan untuk direview Admin sebelum dipublikasikan.
                        </p>
                    </div>

                    <a href="{{ route('courses.create') }}" class="tut-btn-secondary mt-6 w-full">
                        <span>Mulai Membuat Kelas</span>
                        <svg class="h-4 w-4 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                        </svg>
                    </a>
                </article>

                <!-- TUT AI -->
                <article id="tut-ai-card" class="flex flex-col justify-between rounded-tut-card bg-slate-950 p-6 text-white shadow-tut-card transition-transform duration-200 hover:-translate-y-0.5">
                    <div>
                        <div class="flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-accent text-tut-ink">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                                </svg>
                            </div>
                            <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-xs font-semibold text-tut-accent ring-1 ring-white/15">
                                AI Assistant
                            </span>
                        </div>

                        <h3 class="mt-5 text-lg font-bold">TUT AI Learning Assistant</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-300">
                            Tanyakan konsep pemrograman, analisis pesan error, dan dapatkan saran debugging kode kapan saja.
                        </p>
                    </div>

                    <a href="{{ route('learning.ai') }}" class="tut-btn-accent mt-6 w-full">
                        <span>Buka TUT AI</span>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                        </svg>
                    </a>
                </article>
            </div>
        </section>

        <!-- MY LEARNING -->
        <section id="my-learning" class="mt-14">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <span class="tut-eyebrow">Keep Learning</span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                        My Learning
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Lanjutkan kelas dan pantau perjalanan belajarmu.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <span class="tut-badge-accent px-3 py-1">
                        In Progress: {{ $inProgressCount }}
                    </span>
                    <span class="tut-badge-primary px-3 py-1">
                        Completed: {{ $completedCount }}
                    </span>
                </div>
            </div>

            @if ($myLearning->isEmpty())
                <div class="mt-6 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-10 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tut-primary-soft text-tut-primary">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-bold text-tut-ink">Belum ada kelas yang diikuti</h3>
                    <p class="mx-auto mt-1 max-w-md text-sm text-tut-muted">
                        Pilih kelas pertamamu di halaman Explore Classes untuk mulai melacak progres belajar.
                    </p>
                    <a href="{{ route('courses.index') }}" class="tut-btn-primary mt-5">
                        Jelajahi Kelas
                    </a>
                </div>
            @else
                <div class="mt-8 space-y-12">
                    <!-- IN PROGRESS -->
                    <div id="in-progress-courses">
                        <div class="mb-5 flex items-center justify-between border-b border-tut-border pb-3">
                            <div class="flex items-center gap-2.5">
                                <span class="h-2.5 w-2.5 rounded-full bg-tut-accent ring-2 ring-tut-ink/15"></span>
                                <h3 class="text-lg font-bold text-tut-ink">Kelas Sedang Dipelajari</h3>
                            </div>
                            <span class="font-mono text-xs font-medium text-tut-muted">{{ $inProgressCount }} Kelas</span>
                        </div>

                        @if ($inProgressCourses->isEmpty())
                            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-6 text-center sm:text-left sm:flex sm:items-center sm:justify-between sm:gap-4">
                                <div>
                                    <h4 class="text-base font-semibold text-tut-ink">Tidak ada kelas yang sedang berjalan</h4>
                                    <p class="mt-1 text-sm text-tut-muted">
                                        Semua kelasmu sudah selesai, atau kamu bisa mulai mengikuti kelas baru.
                                    </p>
                                </div>
                                <a href="{{ route('courses.index') }}" class="tut-btn-secondary mt-4 shrink-0 sm:mt-0">
                                    Cari Kelas Baru
                                </a>
                            </div>
                        @else
                            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                                @foreach ($inProgressCourses as $item)
                                    <article wire:key="in-progress-{{ $item['course']->id }}" class="tut-card-interactive flex flex-col overflow-hidden">
                                        <div class="relative aspect-[16/9] overflow-hidden bg-tut-primary-soft">
                                            @if ($item['course']->thumbnail)
                                                <img
                                                    src="{{ asset('storage/' . $item['course']->thumbnail) }}"
                                                    alt="Thumbnail {{ $item['course']->title }}"
                                                    class="h-full w-full object-cover"
                                                >
                                            @else
                                                <div class="flex h-full w-full items-center justify-center bg-tut-hero-surface font-mono text-3xl font-bold text-tut-accent">
                                                    &lt;/&gt;
                                                </div>
                                            @endif

                                            <span class="absolute top-3 right-3 rounded-full bg-tut-accent px-2.5 py-1 text-[11px] font-semibold text-tut-ink shadow-sm">
                                                In Progress
                                            </span>
                                        </div>

                                        <div class="flex flex-1 flex-col p-5">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="tut-badge-primary">
                                                    {{ $item['course']->category?->name ?? 'IT Class' }}
                                                </span>
                                                <span class="tut-badge-neutral">
                                                    {{ ucfirst($item['course']->level) }}
                                                </span>
                                            </div>

                                            <h4 class="mt-3 line-clamp-2 text-base font-bold text-tut-ink">
                                                {{ $item['course']->title }}
                                            </h4>

                                            <div class="mt-3">
                                                <x-creator-attribution :course="$item['course']" variant="card" />
                                            </div>

                                            <div class="mt-auto pt-5">
                                                <div class="flex items-center justify-between text-xs">
                                                    <span class="text-tut-muted">{{ $item['completed_lessons'] }} / {{ $item['total_lessons'] }} lesson</span>
                                                    <span class="font-mono font-semibold text-tut-primary">{{ $item['progress'] }}%</span>
                                                </div>

                                                <div class="mt-2 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                                                    <div class="h-full rounded-full bg-tut-primary transition-all duration-300" style="width: {{ $item['progress'] }}%"></div>
                                                </div>

                                                <a
                                                    href="{{ route('learning.show', ['course' => $item['course']->id]) }}"
                                                    class="tut-btn-primary mt-4 w-full"
                                                >
                                                    <span>Continue Learning</span>
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                                    </svg>
                                                </a>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <!-- COMPLETED -->
                    <div id="completed-courses">
                        <div class="mb-5 flex items-center justify-between border-b border-tut-border pb-3">
                            <div class="flex items-center gap-2.5">
                                <span class="h-2.5 w-2.5 rounded-full bg-tut-success"></span>
                                <h3 class="text-lg font-bold text-tut-ink">Kelas Telah Diselesaikan</h3>
                            </div>
                            <span class="font-mono text-xs font-medium text-tut-muted">{{ $completedCount }} Kelas</span>
                        </div>

                        @if ($completedCourses->isEmpty())
                            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-6">
                                <h4 class="text-base font-semibold text-tut-ink">Belum ada kelas yang diselesaikan</h4>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Selesaikan seluruh lesson pada kelas yang sedang kamu pelajari untuk melihat pencapaianmu di sini.
                                </p>
                            </div>
                        @else
                            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                                @foreach ($completedCourses as $item)
                                    <article wire:key="completed-{{ $item['course']->id }}" class="tut-card-interactive flex flex-col overflow-hidden">
                                        <div class="relative aspect-[16/9] overflow-hidden bg-tut-primary-soft">
                                            @if ($item['course']->thumbnail)
                                                <img
                                                    src="{{ asset('storage/' . $item['course']->thumbnail) }}"
                                                    alt="Thumbnail {{ $item['course']->title }}"
                                                    class="h-full w-full object-cover"
                                                >
                                            @else
                                                <div class="flex h-full w-full items-center justify-center bg-tut-hero-surface font-mono text-3xl font-bold text-tut-accent">
                                                    &lt;/&gt;
                                                </div>
                                            @endif

                                            <span class="absolute top-3 right-3 inline-flex items-center gap-1 rounded-full bg-tut-success px-2.5 py-1 text-[11px] font-semibold text-white shadow-sm">
                                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                </svg>
                                                Completed
                                            </span>
                                        </div>

                                        <div class="flex flex-1 flex-col p-5">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="tut-badge-primary">
                                                    {{ $item['course']->category?->name ?? 'IT Class' }}
                                                </span>
                                                <span class="tut-badge-neutral">
                                                    {{ ucfirst($item['course']->level) }}
                                                </span>
                                            </div>

                                            <h4 class="mt-3 line-clamp-2 text-base font-bold text-tut-ink">
                                                {{ $item['course']->title }}
                                            </h4>

                                            <div class="mt-3">
                                                <x-creator-attribution :course="$item['course']" variant="card" />
                                            </div>

                                            <div class="mt-auto pt-5">
                                                <div class="flex items-center justify-between text-xs">
                                                    <span class="text-tut-muted">{{ $item['completed_lessons'] }} / {{ $item['total_lessons'] }} lesson</span>
                                                    <span class="font-mono font-semibold text-tut-success">{{ $item['progress'] }}%</span>
                                                </div>

                                                <div class="mt-2 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                                                    <div class="h-full rounded-full bg-tut-success" style="width: {{ $item['progress'] }}%"></div>
                                                </div>

                                                <a
                                                    href="{{ route('learning.show', ['course' => $item['course']->id]) }}"
                                                    class="tut-btn-secondary mt-4 w-full"
                                                >
                                                    <span>Review Learning</span>
                                                    <svg class="h-4 w-4 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                                                    </svg>
                                                </a>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </section>

        <!-- FOOTER -->
        <footer class="mt-16 border-t border-tut-border pt-6">
            <div class="flex flex-col items-center justify-between gap-2 text-xs text-tut-muted sm:flex-row">
                <span class="font-semibold text-tut-ink">TUT<span class="text-tut-primary">.EDU</span></span>
                <p>&copy; {{ date('Y') }} TUT.EDU — Learn. Build. Share.</p>
            </div>
        </footer>

    </main>
</div>