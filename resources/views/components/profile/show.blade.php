<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Profil Pengguna | TUT.EDU')]
class extends Component {
    use WithPagination;

    #[Locked]
    public string $username;

    public function mount(string $username): void
    {
        $this->username = $username;

        User::query()
            ->where('username', $this->username)
            ->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', '!=', 'blocked');
            })
            ->firstOrFail();
    }

    public function render()
    {
        $profileUser = User::query()
            ->select([
                'id',
                'name',
                'username',
                'role',
                'status',
                'profile_photo',
                'bio',
                'show_progress',
                'show_learning',
                'created_at',
            ])
            ->where('username', $this->username)
            ->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', '!=', 'blocked');
            })
            ->firstOrFail();

        $photoUrl = null;
        if (filled($profileUser->profile_photo)) {
            $rawPhoto = trim((string) $profileUser->profile_photo);
            $isExternal = str_starts_with($rawPhoto, 'http://') || str_starts_with($rawPhoto, 'https://');
            $normalized = ltrim((string) preg_replace('~^/?storage/~', '', $rawPhoto), '/');
            $photoUrl = $isExternal ? $rawPhoto : asset('storage/' . $normalized);
        }

        $showLearningProgress = (bool) ($profileUser->show_progress ?? true);
        $showJoinedClasses = (bool) ($profileUser->show_learning ?? true);

        $learningAnalytics = $showLearningProgress
            ? $this->getLearningAnalytics($profileUser->id)
            : [
                'enrolledCoursesCount' => null,
                'completedCoursesCount' => null,
                'totalQuizAttempts' => null,
                'passedQuizAttempts' => null,
                'quizPassRate' => null,
            ];

        $joinedClasses = $showJoinedClasses
            ? $this->getJoinedClasses($profileUser->id)
            : null;

        $createdClasses = $this->getCreatedClasses($profileUser);

        $certificates = $profileUser->certificates()
            ->select(['id', 'user_id', 'title', 'issuer', 'file', 'issued_at', 'created_at'])
            ->latest('issued_at')
            ->latest('id')
            ->get();

        $portfolioLinks = $this->getSafePortfolioLinks($profileUser);

        return view('components.profile.show', [
            'profileUser' => $profileUser,
            'photoUrl' => $photoUrl,
            'initial' => strtoupper(mb_substr($profileUser->name, 0, 1)),
            'showLearningProgress' => $showLearningProgress,
            'showJoinedClasses' => $showJoinedClasses,
            'joinedClasses' => $joinedClasses,
            'createdClasses' => $createdClasses,
            'certificates' => $certificates,
            'portfolioLinks' => $portfolioLinks,
            ...$learningAnalytics,
        ]);
    }

    /**
     * Ambil tautan portofolio eksternal milik pengguna profil dengan filter protokol HTTP/HTTPS yang aman.
     *
     * @return Collection<int, array{platform: string, label: string, url: string}>
     */
    private function getSafePortfolioLinks(User $profileUser): Collection
    {
        $labels = [
            'github' => 'GitHub',
            'linkedin' => 'LinkedIn',
            'website' => 'Personal Website',
        ];

        $byPlatform = $profileUser->portfolioLinks()
            ->whereIn('platform', array_keys($labels))
            ->get(['id', 'user_id', 'platform', 'url'])
            ->keyBy('platform');

        $links = collect();

        foreach ($labels as $platform => $label) {
            $record = $byPlatform->get($platform);
            if ($record === null) {
                continue;
            }

            $url = trim((string) $record->url);
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));

            if (
                in_array($scheme, ['http', 'https'], true)
                && ! empty($parts['host'])
                && filter_var($url, FILTER_VALIDATE_URL) !== false
            ) {
                $links->push([
                    'platform' => $platform,
                    'label' => $label,
                    'url' => $url,
                ]);
            }
        }

        return $links;
    }

    /**
     * Ambil etalase kelas berstatus published yang dibuat oleh pengguna profil.
     */
    private function getCreatedClasses(User $profileUser): LengthAwarePaginator
    {
        return $profileUser->courses()
            ->where('status', 'published')
            ->with(['category:id,name'])
            ->withCount(['enrollments', 'ratings'])
            ->withAvg('ratings', 'rating')
            ->latest('id')
            ->paginate(6, pageName: 'createdPage');
    }

    /**
     * Ambil daftar kelas berstatus published yang diikuti pengguna melalui enrollment.
     */
    private function getJoinedClasses(int $userId): LengthAwarePaginator
    {
        return Course::query()
            ->select(['id', 'creator_id', 'category_id', 'title', 'slug', 'level', 'course_type', 'status'])
            ->where('status', 'published')
            ->whereHas('enrollments', fn ($query) => $query->where('user_id', $userId))
            ->with([
                'category:id,name',
                'creator:id,name,username,role',
            ])
            ->latest('id')
            ->paginate(6, pageName: 'joinedPage');
    }

    /**
     * Hitung ringkasan statistik belajar agregat milik pengguna profil.
     *
     * @return array{
     *     enrolledCoursesCount: int,
     *     completedCoursesCount: int,
     *     totalQuizAttempts: int,
     *     passedQuizAttempts: int,
     *     quizPassRate: int|null
     * }
     */
    private function getLearningAnalytics(int $userId): array
    {
        $enrolledCourseIds = Enrollment::query()
            ->where('user_id', $userId)
            ->distinct()
            ->pluck('course_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $enrolledCoursesCount = $enrolledCourseIds->count();
        $completedCoursesCount = 0;

        if ($enrolledCoursesCount > 0) {
            $lessonCountsByCourse = Lesson::query()
                ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
                ->whereIn('chapters.course_id', $enrolledCourseIds->all())
                ->groupBy('chapters.course_id')
                ->selectRaw('chapters.course_id as course_id, COUNT(DISTINCT lessons.id) as total_lessons')
                ->pluck('total_lessons', 'course_id');

            $completedLessonCountsByCourse = Progress::query()
                ->join('lessons', 'progress.lesson_id', '=', 'lessons.id')
                ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
                ->where('progress.user_id', $userId)
                ->where('progress.completed', true)
                ->whereIn('chapters.course_id', $enrolledCourseIds->all())
                ->whereColumn('progress.course_id', 'chapters.course_id')
                ->groupBy('chapters.course_id')
                ->selectRaw('chapters.course_id as course_id, COUNT(DISTINCT progress.lesson_id) as completed_lessons')
                ->pluck('completed_lessons', 'course_id');

            foreach ($enrolledCourseIds as $courseId) {
                $totalLessons = (int) ($lessonCountsByCourse[$courseId] ?? 0);
                $completedLessons = (int) ($completedLessonCountsByCourse[$courseId] ?? 0);

                if ($totalLessons > 0 && $completedLessons >= $totalLessons) {
                    $completedCoursesCount++;
                }
            }
        }

        $quizStats = QuizAttempt::query()
            ->join('quizzes', 'quiz_attempts.quiz_id', '=', 'quizzes.id')
            ->where('quiz_attempts.user_id', $userId)
            ->whereNotNull('quiz_attempts.completed_at')
            ->selectRaw('COUNT(*) as total_attempts, SUM(CASE WHEN quiz_attempts.score >= quizzes.passing_score THEN 1 ELSE 0 END) as passed_attempts')
            ->first();

        $totalQuizAttempts = (int) ($quizStats->total_attempts ?? 0);
        $passedQuizAttempts = (int) ($quizStats->passed_attempts ?? 0);
        $quizPassRate = $totalQuizAttempts > 0
            ? (int) round(($passedQuizAttempts / $totalQuizAttempts) * 100)
            : null;

        return [
            'enrolledCoursesCount' => $enrolledCoursesCount,
            'completedCoursesCount' => $completedCoursesCount,
            'totalQuizAttempts' => $totalQuizAttempts,
            'passedQuizAttempts' => $passedQuizAttempts,
            'quizPassRate' => $quizPassRate,
        ];
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    {{-- NAVBAR (ADAPTIF AUTH / GUEST) --}}
    @auth
        <x-user-navbar />
    @else
        <header class="sticky top-0 z-40 border-b border-tut-border bg-tut-surface/90 backdrop-blur-md">
            <div class="tut-container flex h-16 items-center justify-between gap-4">
                <a href="/" class="flex items-center gap-2.5">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-primary font-mono text-sm font-bold text-white shadow-tut-xs">
                        T<span class="text-tut-accent">.</span>
                    </div>
                    <div class="leading-none">
                        <div class="text-base font-bold tracking-tight text-tut-ink">
                            TUT<span class="text-tut-primary">.EDU</span>
                        </div>
                        <div class="mt-0.5 font-mono text-[10px] font-medium uppercase tracking-widest text-tut-muted">
                            Learn · Build · Share
                        </div>
                    </div>
                </a>

                <div class="flex items-center gap-2.5">
                    <a href="{{ route('login') }}" class="tut-btn-ghost">Masuk</a>
                    <a href="{{ route('register') }}" class="tut-btn-primary">Daftar Gratis</a>
                </div>
            </div>
        </header>
    @endauth

    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        {{-- BACK LINK --}}
        <div class="mb-5">
            <a
                href="{{ auth()->check() ? route('courses.index') : '/' }}"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
            >
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>{{ auth()->check() ? 'Kembali ke Katalog Kelas' : 'Kembali ke Beranda' }}</span>
            </a>
        </div>

        {{-- PUBLIC PROFILE HERO CARD --}}
        <section class="tut-card overflow-hidden">
            {{-- COVER BANNER --}}
            <div class="tut-hero-surface h-28 w-full sm:h-36"></div>

            <div class="px-6 pb-7 sm:px-8">
                <div class="-mt-12 flex flex-col justify-between gap-4 sm:-mt-14 sm:flex-row sm:items-end">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end">
                        @if ($photoUrl)
                            <img
                                src="{{ $photoUrl }}"
                                alt="Foto profil {{ $profileUser->name }}"
                                class="h-24 w-24 shrink-0 rounded-2xl bg-tut-surface object-cover shadow-tut-card ring-4 ring-tut-surface sm:h-28 sm:w-28"
                            >
                        @else
                            <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-2xl bg-tut-accent text-3xl font-bold text-tut-ink shadow-tut-card ring-4 ring-tut-surface sm:h-28 sm:w-28 sm:text-4xl">
                                {{ $initial }}
                            </div>
                        @endif

                        <div class="pb-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="tut-badge-primary font-mono text-[10px]">PUBLIC PROFILE</span>
                                <span class="tut-badge-accent text-[11px]">
                                    {{ $profileUser->role === 'admin' ? 'Admin TUT.EDU' : 'Anggota Komunitas' }}
                                </span>
                            </div>

                            <h1 class="mt-2 break-words text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                                {{ $profileUser->name }}
                            </h1>

                            <p class="mt-0.5 font-mono text-sm font-medium text-tut-primary">
                                {{ '@' . $profileUser->username }}
                            </p>
                        </div>
                    </div>

                    @auth
                        @if ((int) auth()->id() === (int) $profileUser->id)
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('profile.certificates') }}" class="tut-btn-secondary py-2 text-xs">
                                    Kelola Sertifikat
                                </a>
                                <a href="{{ route('profile.settings') }}" class="tut-btn-primary py-2 text-xs">
                                    Edit Profil
                                </a>
                            </div>
                        @endif
                    @endauth
                </div>

                @if (filled($profileUser->bio))
                    <div class="mt-6 rounded-xl border border-tut-border bg-tut-background p-4 sm:p-5">
                        <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-muted">Bio</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-tut-ink-soft">{{ $profileUser->bio }}</p>
                    </div>
                @endif

                <div class="mt-6 grid gap-3 border-t border-tut-border pt-5 sm:grid-cols-2">
                    <div class="flex items-center justify-between rounded-xl border border-tut-border bg-tut-background px-4 py-3 text-xs">
                        <span class="font-medium text-tut-muted">Username</span>
                        <span class="font-mono font-semibold text-tut-ink">{{ '@' . $profileUser->username }}</span>
                    </div>

                    <div class="flex items-center justify-between rounded-xl border border-tut-border bg-tut-background px-4 py-3 text-xs">
                        <span class="font-medium text-tut-muted">Bergabung Sejak</span>
                        <span class="font-semibold text-tut-ink">{{ $profileUser->created_at?->format('d M Y') ?? '-' }}</span>
                    </div>
                </div>
            </div>
        </section>

        {{-- LEARNING MILESTONES --}}
        @if ($showLearningProgress)
            <section class="tut-card mt-8 p-6 sm:p-8" aria-labelledby="learning-milestones-heading">
                <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                    <div>
                        <span class="tut-eyebrow">Learning Analytics</span>
                        <h2 id="learning-milestones-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                            Learning Milestones
                        </h2>
                    </div>
                    <p class="text-xs text-tut-muted">
                        Ringkasan pencapaian belajar {{ $profileUser->name }}
                    </p>
                </div>

                <div class="mt-6 grid gap-4 md:grid-cols-3">
                    <div class="rounded-xl border border-tut-border bg-tut-background p-5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                Total Kelas Terdaftar
                            </span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary" aria-hidden="true">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-4 font-mono text-3xl font-bold text-tut-ink">{{ $enrolledCoursesCount }}</p>
                        <p class="mt-1 text-xs text-tut-muted">Kelas unik yang diikuti</p>
                    </div>

                    <div class="rounded-xl border border-tut-border bg-tut-background p-5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                Kelas Tuntas
                            </span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-success-soft text-tut-success" aria-hidden="true">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                        </div>
                        <p class="mt-4 font-mono text-3xl font-bold text-tut-ink">{{ $completedCoursesCount }}</p>
                        <p class="mt-1 text-xs text-tut-muted">Seluruh lesson telah diselesaikan</p>
                    </div>

                    <div class="rounded-xl border border-tut-border bg-tut-background p-5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                Rasio Kelulusan Kuis
                            </span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-accent text-tut-ink" aria-hidden="true">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 013 3h-15a3 3 0 013-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 01-.982-3.172M9.497 14.25a7.454 7.454 0 00.981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 007.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 002.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 012.916.52 6.003 6.003 0 01-5.395 4.972m0 0a6.726 6.726 0 01-2.749 1.35m0 0a6.772 6.772 0 01-3.044 0" />
                                </svg>
                            </span>
                        </div>

                        @if ($quizPassRate !== null)
                            <p class="mt-4 font-mono text-3xl font-bold text-tut-ink">{{ $quizPassRate }}%</p>
                            <p class="mt-1 text-xs text-tut-muted">{{ $passedQuizAttempts }}/{{ $totalQuizAttempts }} percobaan lulus</p>
                        @else
                            <p class="mt-4 text-base font-bold text-tut-ink">Belum ada percobaan kuis</p>
                            <p class="mt-1 text-xs text-tut-muted">Statistik muncul setelah menyelesaikan kuis</p>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        {{-- JOINED CLASSES --}}
        @if ($showJoinedClasses)
            <section class="tut-card mt-8 p-6 sm:p-8" aria-labelledby="joined-classes-heading">
                <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                    <div>
                        <span class="tut-eyebrow">Joined Classes</span>
                        <h2 id="joined-classes-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                            Kelas yang Diikuti
                        </h2>
                    </div>
                    <span class="font-mono text-xs text-tut-muted">{{ $joinedClasses->total() }} kelas published</span>
                </div>

                @if ($joinedClasses->isNotEmpty())
                    <div class="mt-6 grid gap-4 md:grid-cols-2">
                        @foreach ($joinedClasses as $joinedCourse)
                            <article class="flex flex-col justify-between rounded-xl border border-tut-border bg-tut-background p-5 transition-colors hover:border-tut-primary/30">
                                <div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if ($joinedCourse->category)
                                            <span class="tut-badge-primary text-[11px]">
                                                {{ $joinedCourse->category->name }}
                                            </span>
                                        @endif

                                        <span class="tut-badge-neutral text-[11px] capitalize">
                                            {{ $joinedCourse->level }}
                                        </span>

                                        @if ($joinedCourse->course_type === 'official')
                                            <x-official-badge :course="$joinedCourse" />
                                        @else
                                            <span class="tut-badge-neutral text-[11px]">Community Creator</span>
                                        @endif
                                    </div>

                                    <h3 class="mt-3 text-base font-bold leading-snug text-tut-ink">
                                        {{ $joinedCourse->title }}
                                    </h3>

                                    <p class="mt-1 text-xs text-tut-muted">
                                        Oleh:
                                        <strong class="font-semibold text-tut-ink-soft">
                                            @if ($joinedCourse->course_type === 'official')
                                                TUT.EDU
                                            @else
                                                {{ $joinedCourse->creator?->name ?? 'Komunitas TUT.EDU' }}
                                            @endif
                                        </strong>
                                    </p>
                                </div>

                                <div class="mt-4 border-t border-tut-border pt-3.5">
                                    <a
                                        href="{{ route('courses.show', ['course' => $joinedCourse->id]) }}"
                                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-primary hover:underline"
                                    >
                                        <span>Lihat Kelas</span>
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                        </svg>
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    @if ($joinedClasses->hasPages())
                        <div class="mt-6 border-t border-tut-border pt-5">
                            {{ $joinedClasses->links() }}
                        </div>
                    @endif
                @else
                    <div class="mt-6 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-6 text-center text-sm text-tut-muted">
                        Belum ada kelas published yang diikuti.
                    </div>
                @endif
            </section>
        @endif

        {{-- CREATED CLASSES --}}
        <section class="tut-card mt-8 p-6 sm:p-8" aria-labelledby="created-classes-heading">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                <div>
                    <span class="tut-eyebrow">Created Classes</span>
                    <h2 id="created-classes-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                        Kelas yang Dibuat
                    </h2>
                </div>
                <span class="font-mono text-xs text-tut-muted">{{ $createdClasses->total() }} kelas dipublikasikan</span>
            </div>

            @if ($createdClasses->isEmpty())
                <div class="mt-6 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-8 text-center">
                    <p class="text-base font-bold text-tut-ink">Belum ada kelas yang dipublikasikan</p>
                    <p class="mt-1 text-xs text-tut-muted">
                        {{ $profileUser->name }} belum memublikasikan kelas di TUT.EDU.
                    </p>
                </div>
            @else
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($createdClasses as $createdCourse)
                        @php
                            $thumbnailUrl = null;
                            if (filled($createdCourse->thumbnail)) {
                                $rawThumb = trim((string) $createdCourse->thumbnail);
                                $isExternalThumb = str_starts_with($rawThumb, 'http://') || str_starts_with($rawThumb, 'https://');
                                $normalizedThumb = ltrim((string) preg_replace('~^/?storage/~', '', $rawThumb), '/');
                                $thumbnailUrl = $isExternalThumb ? $rawThumb : asset('storage/' . $normalizedThumb);
                            }
                        @endphp

                        <article
                            wire:key="created-course-{{ $createdCourse->id }}"
                            class="group flex flex-col overflow-hidden rounded-xl border border-tut-border bg-tut-background transition-all hover:-translate-y-0.5 hover:border-tut-primary/30 hover:shadow-tut-soft"
                        >
                            <a href="{{ route('courses.show', ['course' => $createdCourse->id]) }}" class="relative block aspect-[16/9] overflow-hidden bg-tut-primary-soft">
                                @if ($thumbnailUrl)
                                    <img
                                        src="{{ $thumbnailUrl }}"
                                        alt="{{ $createdCourse->title }}"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                    >
                                @else
                                    <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-3xl font-bold text-tut-accent">
                                        &lt;/&gt;
                                    </div>
                                @endif
                            </a>

                            <div class="flex flex-1 flex-col p-5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="tut-badge-primary text-[11px]">
                                        {{ $createdCourse->category?->name ?? 'Tanpa kategori' }}
                                    </span>
                                    <span class="tut-badge-neutral text-[11px] capitalize">
                                        {{ $createdCourse->level }}
                                    </span>
                                </div>

                                <h3 class="mt-3 line-clamp-2 text-base font-bold leading-snug text-tut-ink">
                                    <a href="{{ route('courses.show', ['course' => $createdCourse->id]) }}" class="hover:text-tut-primary">
                                        {{ $createdCourse->title }}
                                    </a>
                                </h3>

                                <p class="mt-2 flex-1 text-xs leading-relaxed text-tut-muted">
                                    {{ filled($createdCourse->description) ? Str::limit($createdCourse->description, 110) : 'Pelajari materi terstruktur di kelas ini.' }}
                                </p>

                                <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-tut-border pt-3 text-xs">
                                    <span class="font-medium text-tut-muted">
                                        {{ (int) $createdCourse->enrollments_count }} peserta
                                    </span>

                                    @if ((int) $createdCourse->ratings_count > 0 && $createdCourse->ratings_avg_rating !== null)
                                        <span class="inline-flex items-center gap-1 font-semibold text-tut-ink">
                                            <span class="text-amber-400">★</span>
                                            {{ number_format((float) $createdCourse->ratings_avg_rating, 1) }}
                                            <span class="font-normal text-tut-muted">({{ (int) $createdCourse->ratings_count }})</span>
                                        </span>
                                    @else
                                        <span class="text-tut-muted">Belum ada rating</span>
                                    @endif
                                </div>

                                <a
                                    href="{{ route('courses.show', ['course' => $createdCourse->id]) }}"
                                    class="tut-btn-secondary mt-4 w-full py-2 text-xs"
                                >
                                    Lihat Kelas &rarr;
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($createdClasses->hasPages())
                    <div class="mt-7 border-t border-tut-border pt-5">
                        {{ $createdClasses->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- CERTIFICATES & ACHIEVEMENTS --}}
        <section class="tut-card mt-8 p-6 sm:p-8" aria-labelledby="certificates-heading">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                <div>
                    <span class="tut-eyebrow">Certificates &amp; Achievements</span>
                    <h2 id="certificates-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                        Sertifikat &amp; Pencapaian
                    </h2>
                </div>
                <span class="font-mono text-xs text-tut-muted">{{ $certificates->count() }} sertifikat</span>
            </div>

            @if ($certificates->isEmpty())
                <div class="mt-6 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-8 text-center">
                    <p class="text-base font-bold text-tut-ink">Belum ada sertifikat yang ditambahkan</p>
                    <p class="mt-1 text-xs text-tut-muted">
                        {{ $profileUser->name }} belum menampilkan sertifikat kompetensi di profil ini.
                    </p>
                </div>
            @else
                <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($certificates as $certificate)
                        @php
                            $certExt = strtolower(pathinfo((string) $certificate->file, PATHINFO_EXTENSION));
                            $isCertImage = in_array($certExt, ['jpg', 'jpeg', 'png', 'webp'], true);
                            $certFileUrl = route('profile.certificates.file', [
                                'username' => $profileUser->username,
                                'certificate' => $certificate->id,
                            ]);
                        @endphp

                        <article
                            wire:key="public-cert-{{ $certificate->id }}"
                            class="flex flex-col justify-between overflow-hidden rounded-xl border border-tut-border bg-tut-background transition-all hover:border-tut-primary/30 hover:shadow-tut-soft"
                        >
                            <div class="flex aspect-[16/10] items-center justify-center overflow-hidden border-b border-tut-border bg-tut-surface">
                                @if ($isCertImage)
                                    <img
                                        src="{{ $certFileUrl }}"
                                        alt="{{ $certificate->title }}"
                                        class="h-full w-full object-cover"
                                    >
                                @else
                                    <div class="flex flex-col items-center justify-center gap-2 p-4 text-center">
                                        <span class="rounded-lg bg-tut-primary-soft px-3 py-1 font-mono text-xs font-bold uppercase text-tut-primary">
                                            {{ strtoupper($certExt ?: 'PDF') }}
                                        </span>
                                        <span class="text-xs text-tut-muted">Dokumen Sertifikat</span>
                                    </div>
                                @endif
                            </div>

                            <div class="flex flex-1 flex-col p-5">
                                <h3 class="text-base font-bold leading-snug text-tut-ink">
                                    {{ $certificate->title }}
                                </h3>

                                <p class="mt-1 text-xs font-semibold text-tut-primary">
                                    {{ $certificate->issuer ?? '-' }}
                                </p>

                                <p class="mt-1.5 flex-1 text-xs text-tut-muted">
                                    Diterbitkan: {{ $certificate->issued_at?->format('d M Y') ?? '-' }}
                                </p>

                                <a
                                    href="{{ $certFileUrl }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="tut-btn-secondary mt-4 w-full py-2 text-xs"
                                >
                                    <span>Lihat Dokumen</span>
                                    <svg class="h-3.5 w-3.5 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                                    </svg>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- EXTERNAL PORTFOLIO --}}
        <section class="tut-card mt-8 p-6 sm:p-8" aria-labelledby="external-portfolio-heading">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                <div>
                    <span class="tut-eyebrow">External Portfolio</span>
                    <h2 id="external-portfolio-heading" class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                        External Portfolio
                    </h2>
                </div>
                <span class="font-mono text-xs text-tut-muted">{{ $portfolioLinks->count() }} tautan terhubung</span>
            </div>

            @if ($portfolioLinks->isEmpty())
                <div class="mt-6 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-8 text-center">
                    <p class="text-base font-bold text-tut-ink">Belum ada tautan portofolio eksternal</p>
                    <p class="mt-1 text-xs text-tut-muted">
                        {{ $profileUser->name }} belum menambahkan tautan GitHub, LinkedIn, atau website pribadi.
                    </p>
                </div>
            @else
                <div class="mt-6 grid gap-4 md:grid-cols-3">
                    @foreach ($portfolioLinks as $link)
                        <a
                            href="{{ $link['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="group flex flex-col justify-between rounded-xl border border-tut-border bg-tut-background p-5 transition-all hover:-translate-y-0.5 hover:border-tut-primary/40 hover:bg-tut-surface hover:shadow-tut-soft"
                        >
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="tut-badge-primary text-[11px]">
                                        {{ $link['label'] }}
                                    </span>

                                    <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-tut-border bg-tut-surface text-tut-ink transition-colors group-hover:border-tut-primary/30 group-hover:text-tut-primary" aria-hidden="true">
                                        @if ($link['platform'] === 'github')
                                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                                <path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z" clip-rule="evenodd" />
                                            </svg>
                                        @elseif ($link['platform'] === 'linkedin')
                                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z" />
                                            </svg>
                                        @else
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418" />
                                            </svg>
                                        @endif
                                    </span>
                                </div>

                                <p class="mt-3 break-all font-mono text-xs text-tut-ink-soft">
                                    {{ $link['url'] }}
                                </p>
                            </div>

                            <span class="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-tut-primary">
                                <span>Kunjungi Tautan</span>
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                                </svg>
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </main>
</div>