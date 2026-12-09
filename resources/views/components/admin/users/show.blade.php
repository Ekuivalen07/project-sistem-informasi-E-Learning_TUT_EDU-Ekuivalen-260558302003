<?php

use App\Models\Lesson;
use App\Models\Progress;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Detail Pengguna | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $userId;

    public function mount(int $user): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->userId = $user;
    }

    public function render()
    {
        $user = User::with([
            'courses.category',
            'enrollments.course.category',
            'certificates',
            'portfolioLinks',
        ])->findOrFail($this->userId);

        $enrolledCourseIds = $user->enrollments
            ->pluck('course_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $lessonCountsByCourse = $enrolledCourseIds->isNotEmpty()
            ? Lesson::query()
                ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
                ->whereIn('chapters.course_id', $enrolledCourseIds->all())
                ->groupBy('chapters.course_id')
                ->selectRaw('chapters.course_id as course_id, COUNT(DISTINCT lessons.id) as total_lessons')
                ->pluck('total_lessons', 'course_id')
            : collect();

        $completedLessonCountsByCourse = $enrolledCourseIds->isNotEmpty()
            ? Progress::query()
                ->join('lessons', 'progress.lesson_id', '=', 'lessons.id')
                ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
                ->where('progress.user_id', $user->id)
                ->where('progress.completed', true)
                ->whereIn('chapters.course_id', $enrolledCourseIds->all())
                ->whereColumn('progress.course_id', 'chapters.course_id')
                ->groupBy('chapters.course_id')
                ->selectRaw('chapters.course_id as course_id, COUNT(DISTINCT progress.lesson_id) as completed_lessons')
                ->pluck('completed_lessons', 'course_id')
            : collect();

        $enrollments = $user->enrollments->map(function ($enrollment) use ($lessonCountsByCourse, $completedLessonCountsByCourse) {
            $course = $enrollment->course;

            if (! $course) {
                return null;
            }

            $totalLessons = (int) ($lessonCountsByCourse[$course->id] ?? 0);
            $completedLessons = (int) ($completedLessonCountsByCourse[$course->id] ?? 0);

            $percentage = $totalLessons > 0
                ? (int) min(100, round(($completedLessons / $totalLessons) * 100))
                : 0;

            return [
                'course' => $course,
                'enrolled_at' => $enrollment->enrolled_at,
                'total_lessons' => $totalLessons,
                'completed_lessons' => $completedLessons,
                'percentage' => $percentage,
            ];
        })->filter();

        $completedCourses = $enrollments
            ->filter(fn (array $item) => $item['total_lessons'] > 0 && $item['percentage'] === 100)
            ->count();

        $safePortfolioLinks = $user->portfolioLinks
            ->filter(function ($link): bool {
                $url = trim((string) $link->url);
                $parts = parse_url($url);
                $scheme = strtolower((string) ($parts['scheme'] ?? ''));

                return in_array($scheme, ['http', 'https'], true)
                    && ! empty($parts['host'])
                    && filter_var($url, FILTER_VALIDATE_URL) !== false;
            })
            ->values();

        return view('components.admin.users.show', [
            'user' => $user,
            'enrollments' => $enrollments,
            'completedCourses' => $completedCourses,
            'safePortfolioLinks' => $safePortfolioLinks,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- BACK LINK --}}
    <a
        href="{{ route('admin.users.index') }}"
        class="mb-5 inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
    >
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
        </svg>
        <span>Kembali ke Users Governance</span>
    </a>

    {{-- HEADER --}}
    <header class="mb-6">
        <span class="tut-eyebrow">TUT.EDU Admin</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            Detail Pengguna
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Informasi profil, statistik belajar, kelas buatan, dan portofolio pengguna.
        </p>
    </header>

    {{-- PROFILE CARD --}}
    <section class="tut-card mb-6 p-6">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-tut-accent text-2xl font-bold text-tut-ink ring-1 ring-tut-ink/10">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-xl font-bold text-tut-ink">{{ $user->name }}</h2>

                    @if ($user->role === 'admin')
                        <span class="tut-badge-primary text-[10px] uppercase">ADMIN</span>
                    @else
                        <span class="tut-badge-neutral text-[10px] uppercase">USER</span>
                    @endif

                    @if (($user->status ?? 'active') === 'blocked')
                        <span class="inline-flex rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                            Blocked
                        </span>
                    @else
                        <span class="inline-flex rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                            Active
                        </span>
                    @endif
                </div>

                <p class="mt-1 text-sm text-tut-muted">
                    {{ $user->email }}
                    @if (filled($user->username))
                        <span class="ml-2 font-mono text-xs font-semibold text-tut-primary">{{ '@' . $user->username }}</span>
                    @endif
                </p>
            </div>

            @if (filled($user->username))
                <a
                    href="{{ route('profile.show', ['username' => $user->username]) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="tut-btn-secondary shrink-0 py-2 text-xs"
                >
                    Lihat Profil Publik ↗
                </a>
            @endif
        </div>

        <div class="mt-6 grid gap-3 border-t border-tut-border pt-5 sm:grid-cols-2">
            <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-muted">User ID</p>
                <p class="mt-0.5 font-mono text-sm font-bold text-tut-ink">#{{ $user->id }}</p>
            </div>

            <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-muted">Tanggal Bergabung</p>
                <p class="mt-0.5 text-sm font-semibold text-tut-ink">{{ $user->created_at?->format('d M Y') ?? '-' }}</p>
            </div>
        </div>
    </section>

    {{-- KPI STATS --}}
    <section class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Kelas Diikuti</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $enrollments->count() }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Kelas Dibuat</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-primary">{{ $user->courses->count() }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Kelas Selesai</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $completedCourses }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Sertifikat</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $user->certificates->count() }}</p>
        </div>
    </section>

    {{-- ENROLLED COURSES --}}
    <section class="mb-8">
        <h2 class="mb-4 text-lg font-bold text-tut-ink">Kelas yang Diikuti</h2>

        <div class="space-y-4">
            @forelse ($enrollments as $item)
                <article class="tut-card p-5">
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div>
                            <h3 class="text-base font-bold text-tut-ink">{{ $item['course']->title }}</h3>
                            <p class="mt-1 text-xs text-tut-muted">
                                {{ $item['course']->category?->name ?? 'Tanpa kategori' }}
                                · Bergabung:
                                <strong class="text-tut-ink-soft">
                                    {{ $item['enrolled_at']?->format('d M Y') ?? '-' }}
                                </strong>
                            </p>
                        </div>

                        <span class="shrink-0 font-mono text-xs font-semibold text-tut-primary">
                            {{ $item['completed_lessons'] }} / {{ $item['total_lessons'] }} Lesson
                        </span>
                    </div>

                    <div class="mt-4">
                        <div class="mb-1.5 flex items-center justify-between text-xs">
                            <span class="text-tut-muted">Progres Pembelajaran</span>
                            <span class="font-mono font-semibold text-tut-ink">{{ $item['percentage'] }}%</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                            <div
                                class="h-full rounded-full {{ $item['percentage'] === 100 ? 'bg-tut-success' : 'bg-tut-primary' }}"
                                style="width: {{ $item['percentage'] }}%"
                            ></div>
                        </div>
                    </div>

                    @if ($item['percentage'] === 100 && $item['total_lessons'] > 0)
                        <p class="mt-2.5 text-xs font-semibold text-tut-success">
                            ✓ Semua lesson telah diselesaikan.
                        </p>
                    @endif
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center">
                    <p class="text-sm font-bold text-tut-ink">Belum Mengikuti Kelas</p>
                    <p class="mt-1 text-xs text-tut-muted">Pengguna ini belum memiliki riwayat enrollment.</p>
                </div>
            @endforelse
        </div>
    </section>

    {{-- CREATED COURSES --}}
    <section class="mb-8">
        <h2 class="mb-4 text-lg font-bold text-tut-ink">Kelas yang Dibuat</h2>

        <div class="space-y-3">
            @forelse ($user->courses as $course)
                @php
                    $statusStyles = [
                        'draft' => 'bg-tut-primary-soft text-tut-primary',
                        'pending' => 'bg-tut-warning-soft text-tut-warning',
                        'published' => 'bg-tut-success-soft text-tut-success',
                        'rejected' => 'bg-tut-danger-soft text-tut-danger',
                        'archived' => 'bg-slate-800 text-white',
                    ];
                @endphp

                <article class="tut-card flex flex-col justify-between gap-3 p-5 sm:flex-row sm:items-center">
                    <div>
                        <h3 class="text-base font-bold text-tut-ink">{{ $course->title }}</h3>
                        <p class="mt-0.5 text-xs text-tut-muted">
                            {{ $course->category?->name ?? 'Tanpa kategori' }}
                        </p>
                    </div>

                    <span class="w-fit rounded-full px-3 py-1 text-[11px] font-semibold uppercase {{ $statusStyles[$course->status] ?? 'bg-tut-surface-subtle text-tut-ink-soft' }}">
                        {{ $course->status }}
                    </span>
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center">
                    <p class="text-sm font-bold text-tut-ink">Belum Membuat Kelas</p>
                    <p class="mt-1 text-xs text-tut-muted">Pengguna ini belum membuat kelas komunitas.</p>
                </div>
            @endforelse
        </div>
    </section>

    {{-- PORTFOLIO --}}
    <section class="tut-card p-6">
        <h2 class="text-lg font-bold text-tut-ink">Portofolio Pengguna</h2>
        <p class="mt-1 text-sm text-tut-muted">
            {{ $safePortfolioLinks->count() }} tautan portofolio terverifikasi terdaftar.
        </p>

        @if ($safePortfolioLinks->isNotEmpty())
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($safePortfolioLinks as $link)
                    <a
                        href="{{ $link->url }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="tut-btn-secondary py-1.5 text-xs capitalize"
                    >
                        <span>{{ $link->platform }}</span>
                        <span class="font-mono text-[11px] text-tut-muted">↗</span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</x-admin-shell>