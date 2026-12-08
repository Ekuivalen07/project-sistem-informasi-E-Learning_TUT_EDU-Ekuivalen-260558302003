<?php

use App\Models\Comment;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Progress;
use App\Models\Rating;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Detail Kelas | TUT.EDU')]
class extends Component {
    use WithPagination;

    #[Locked]
    public int $courseId;

    public mixed $selectedRating = null;

    public string $comment = '';

    public function mount(int $course): void
    {
        $this->courseId = $course;

        $courseModel = $this->getCourse();

        if (! Auth::check() && $courseModel->status === 'published') {
            session()->put('url.intended', route('courses.show', ['course' => $courseModel->id]));
        }

        if (Auth::check()) {
            $existingRating = Rating::query()
                ->where('user_id', Auth::id())
                ->where('course_id', $courseModel->id)
                ->value('rating');

            if ($existingRating !== null) {
                $this->selectedRating = (int) $existingRating;
            }
        }
    }

    private function getCourse(): Course
    {
        $course = Course::with([
            'category',
            'creator',
            'chapters' => fn ($query) => $query->orderBy('order'),
            'chapters.lessons' => fn ($query) => $query->orderBy('order'),
        ])
            ->withCount(['enrollments', 'ratings', 'quizzes'])
            ->withAvg('ratings', 'rating')
            ->findOrFail($this->courseId);

        if ($course->status !== 'published') {
            $user = Auth::user();
            $canPreview = $user && (
                (int) $course->creator_id === (int) $user->id
                || $user->role === 'admin'
            );

            abort_unless($canPreview, 403);
        }

        return $course;
    }

    private function getCourseProgressStats(Course $course, ?int $userId): array
    {
        $validLessonIds = $course->chapters
            ->flatMap(fn ($chapter) => $chapter->lessons)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $totalLessons = $validLessonIds->count();

        if (! $userId) {
            return [
                'isEnrolled' => false,
                'enrollment' => null,
                'totalLessons' => $totalLessons,
                'completedLessonsCount' => 0,
                'progressPercent' => 0,
                'isCourseCompleted' => false,
                'canRate' => false,
            ];
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $userId)
            ->where('course_id', $course->id)
            ->first();

        $isEnrolled = $enrollment !== null;

        $completedLessonsCount = ($isEnrolled && $totalLessons > 0)
            ? Progress::query()
                ->where('user_id', $userId)
                ->where('course_id', $course->id)
                ->whereIn('lesson_id', $validLessonIds->all())
                ->where('completed', true)
                ->pluck('lesson_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->count()
            : 0;

        $progressPercent = $totalLessons > 0
            ? (int) floor(min(100, ($completedLessonsCount / $totalLessons) * 100))
            : 0;

        $isCourseCompleted = $isEnrolled
            && $course->status === 'published'
            && $totalLessons > 0
            && $completedLessonsCount >= $totalLessons;

        return [
            'isEnrolled' => $isEnrolled,
            'enrollment' => $enrollment,
            'totalLessons' => $totalLessons,
            'completedLessonsCount' => $completedLessonsCount,
            'progressPercent' => $progressPercent,
            'isCourseCompleted' => $isCourseCompleted,
            'canRate' => $isCourseCompleted,
        ];
    }

    public function selectRating(int $rating): void
    {
        abort_unless(Auth::check(), 403);

        $course = Course::with('chapters.lessons')->findOrFail($this->courseId);
        $stats = $this->getCourseProgressStats($course, (int) Auth::id());

        abort_unless($stats['canRate'], 403);

        $this->selectedRating = $rating;
        $this->resetErrorBag('selectedRating');
    }

    public function submitRating(mixed $rating = null): void
    {
        abort_unless(Auth::check(), 403);

        $course = Course::with('chapters.lessons')->findOrFail($this->courseId);
        $userId = (int) Auth::id();
        $stats = $this->getCourseProgressStats($course, $userId);

        abort_unless($stats['canRate'], 403);

        if ($rating !== null) {
            $this->selectedRating = $rating;
        }

        if (
            is_bool($this->selectedRating)
            || is_array($this->selectedRating)
            || (is_float($this->selectedRating) && floor($this->selectedRating) != $this->selectedRating)
        ) {
            $this->addError('selectedRating', 'Rating harus berupa bilangan bulat antara 1 sampai 5.');

            return;
        }

        $validated = $this->validate(
            [
                'selectedRating' => ['required', 'integer', 'between:1,5'],
            ],
            [
                'selectedRating.required' => 'Silakan pilih nilai rating antara 1 sampai 5 bintang.',
                'selectedRating.integer' => 'Rating harus berupa bilangan bulat antara 1 sampai 5.',
                'selectedRating.between' => 'Nilai rating harus berada di rentang 1 sampai 5 bintang.',
            ]
        );

        $ratingValue = (int) $validated['selectedRating'];
        $wasExisting = false;

        DB::transaction(function () use ($userId, $course, $ratingValue, &$wasExisting) {
            $existing = Rating::query()
                ->where('user_id', $userId)
                ->where('course_id', $course->id)
                ->first();

            if ($existing) {
                $wasExisting = true;
                $existing->update([
                    'rating' => $ratingValue,
                ]);

                return;
            }

            Rating::create([
                'user_id' => $userId,
                'course_id' => $course->id,
                'rating' => $ratingValue,
            ]);
        });

        $this->selectedRating = $ratingValue;

        session()->flash(
            'rating_success',
            $wasExisting
                ? 'Rating kelas berhasil diperbarui!'
                : 'Terima kasih! Rating kelas berhasil dikirim.'
        );
    }

    public function submitComment(?string $commentInput = null): void
    {
        abort_unless(Auth::check(), 403);

        $course = Course::findOrFail($this->courseId);

        abort_unless($course->status === 'published', 403);

        $isEnrolled = Enrollment::query()
            ->where('user_id', Auth::id())
            ->where('course_id', $course->id)
            ->exists();

        abort_unless($isEnrolled, 403);

        if ($commentInput !== null) {
            $this->comment = $commentInput;
        }

        $this->comment = trim($this->comment);

        $validated = $this->validate(
            [
                'comment' => ['required', 'string', 'min:1', 'max:2000'],
            ],
            [
                'comment.required' => 'Komentar tidak boleh kosong.',
                'comment.string' => 'Format komentar tidak valid.',
                'comment.min' => 'Komentar tidak boleh kosong.',
                'comment.max' => 'Komentar maksimal terdiri dari 2000 karakter.',
            ]
        );

        Comment::create([
            'user_id' => (int) Auth::id(),
            'course_id' => (int) $course->id,
            'comment' => $validated['comment'],
            'status' => 'visible',
        ]);

        $this->reset('comment');
        $this->resetErrorBag('comment');
        $this->resetPage('commentsPage');

        session()->flash('comment_success', 'Komentar berhasil dikirim ke diskusi kelas!');
    }

    public function enroll(): void
    {
        if (! Auth::check()) {
            session()->put('url.intended', route('courses.show', ['course' => $this->courseId]));

            $this->redirectRoute('login', navigate: true);

            return;
        }

        $course = Course::findOrFail($this->courseId);

        abort_unless($course->status === 'published', 403);

        $enrollment = DB::transaction(function () use ($course) {
            return Enrollment::firstOrCreate(
                [
                    'user_id' => Auth::id(),
                    'course_id' => $course->id,
                ],
                [
                    'enrolled_at' => now(),
                ]
            );
        });

        if ($enrollment->wasRecentlyCreated) {
            session()->flash('success', 'Kamu berhasil mengikuti kelas ini!');
        }

        $this->redirectRoute('learning.show', ['course' => $course->id], navigate: true);
    }

    public function render()
    {
        $course = $this->getCourse();
        $userId = Auth::check() ? (int) Auth::id() : null;
        $stats = $this->getCourseProgressStats($course, $userId);

        $userRatingRecord = $userId
            ? Rating::query()
                ->where('user_id', $userId)
                ->where('course_id', $course->id)
                ->first()
            : null;

        if ($userRatingRecord && $this->selectedRating === null) {
            $this->selectedRating = (int) $userRatingRecord->rating;
        }

        $comments = Comment::query()
            ->with('user')
            ->where('course_id', $course->id)
            ->where('status', 'visible')
            ->latest('created_at')
            ->latest('id')
            ->paginate(10, pageName: 'commentsPage');

        return view('components.courses.show', [
            'course' => $course,
            'totalLessons' => $stats['totalLessons'],
            'enrollment' => $stats['enrollment'],
            'isEnrolled' => $stats['isEnrolled'],
            'completedLessonsCount' => $stats['completedLessonsCount'],
            'progressPercent' => $stats['progressPercent'],
            'isCourseCompleted' => $stats['isCourseCompleted'],
            'canRate' => $stats['canRate'],
            'userRatingRecord' => $userRatingRecord,
            'canComment' => $stats['isEnrolled'] && $course->status === 'published',
            'comments' => $comments,
        ]);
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

    <main class="tut-container py-6 sm:py-8">
        {{-- BREADCRUMB --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <nav class="flex items-center gap-2 text-xs font-medium text-tut-muted" aria-label="Breadcrumb">
                <a href="{{ auth()->check() ? route('courses.index') : '/' }}" class="inline-flex items-center gap-1.5 transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>{{ auth()->check() ? 'Kembali ke Explore' : 'Beranda' }}</span>
                </a>
                <span class="text-tut-border-strong">/</span>
                <span class="truncate text-tut-ink-soft">{{ $course->category?->name ?? 'Umum' }}</span>
            </nav>

            @if ($isEnrolled)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-success-soft px-3 py-1 text-xs font-semibold text-tut-success">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                    Sudah Terdaftar
                </span>
            @endif
        </div>

        {{-- PREVIEW MODE ALERT --}}
        @if ($course->status !== 'published')
            <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-tut-card border border-amber-200 bg-tut-warning-soft px-5 py-4">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-tut-warning">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-tut-warning">
                            Mode Pratinjau · Status {{ strtoupper($course->status) }}
                        </p>
                        <p class="mt-0.5 text-sm text-tut-ink-soft">
                            Kelas ini belum dipublikasikan dan hanya dapat dilihat oleh Pembuat Kelas serta Administrator.
                        </p>
                    </div>
                </div>

                @if (auth()->id() === $course->creator_id)
                    <a href="{{ route('courses.curriculum', ['course' => $course->id]) }}" class="tut-btn-secondary py-2 text-xs">
                        Kelola Kurikulum &rarr;
                    </a>
                @endif
            </div>
        @endif

        {{-- HERO COURSE HEADER --}}
        <section class="tut-hero-surface relative overflow-hidden rounded-tut-lg p-6 text-white shadow-tut-card sm:p-8 lg:p-10">
            <div class="relative z-10">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-tut-accent px-3 py-1 text-xs font-semibold capitalize text-tut-ink">
                        {{ $course->level }}
                    </span>

                    <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-medium text-white ring-1 ring-inset ring-white/25 backdrop-blur-sm">
                        {{ $course->category?->name ?? 'Umum' }}
                    </span>

                    <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white/90 ring-1 ring-inset ring-white/20">
                        {{ $course->course_type === 'official' ? 'Official TUT.EDU Class' : 'Community Class' }}
                    </span>

                    <span class="rounded-full bg-white/10 px-3 py-1 font-mono text-xs font-semibold text-tut-accent ring-1 ring-inset ring-white/20">
                        Gratis
                    </span>
                </div>

                <h1 class="mt-5 max-w-4xl text-3xl font-bold leading-tight tracking-tight sm:text-4xl lg:text-[2.6rem]">
                    {{ $course->title }}
                </h1>

                <p class="mt-4 max-w-3xl whitespace-pre-line text-sm leading-relaxed text-white/85 sm:text-base">
                    {{ $course->description }}
                </p>

                <div class="mt-7 flex flex-wrap items-center gap-5 border-t border-white/20 pt-6">
                    <x-creator-attribution :course="$course" variant="detail" />

                    <div class="flex flex-wrap items-center gap-3 sm:ml-auto">
                        <div class="rounded-xl bg-white/10 px-4 py-2.5 ring-1 ring-inset ring-white/20 backdrop-blur-sm">
                            <p class="text-[11px] font-medium text-white/75">Rating Kelas</p>
                            @if ($course->ratings_count > 0)
                                <p class="mt-0.5 flex items-center gap-1 text-sm font-bold text-white">
                                    <span class="text-tut-accent">★</span>
                                    <span>{{ number_format((float) $course->ratings_avg_rating, 1) }} / 5</span>
                                    <span class="text-xs font-normal text-white/75">({{ $course->ratings_count }} ulasan)</span>
                                </p>
                            @else
                                <p class="mt-0.5 text-xs font-medium text-white/80">Belum ada rating</p>
                            @endif
                        </div>

                        <div class="rounded-xl bg-white/10 px-4 py-2.5 ring-1 ring-inset ring-white/20 backdrop-blur-sm">
                            <p class="text-[11px] font-medium text-white/75">Peserta Terdaftar</p>
                            <p class="mt-0.5 text-sm font-bold text-white">{{ $course->enrollments_count }} Peserta</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- MAIN 2-COLUMN BODY --}}
        <div class="mt-8 grid items-start gap-8 lg:grid-cols-12">

            {{-- LEFT COLUMN: CURRICULUM, RATING, DISCUSSION --}}
            <div class="space-y-10 lg:col-span-8">

                {{-- COURSE CURRICULUM --}}
                <section>
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <span class="tut-eyebrow">Course Curriculum</span>
                            <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                                Materi Pembelajaran
                            </h2>
                        </div>

                        <div class="inline-flex items-center gap-2 rounded-full border border-tut-border bg-tut-surface px-3.5 py-1.5 font-mono text-xs font-medium text-tut-ink-soft shadow-tut-xs">
                            <span>{{ $course->chapters->count() }} Chapter</span>
                            <span class="text-tut-border-strong">·</span>
                            <span>{{ $totalLessons }} Lesson</span>
                            @if ($course->quizzes_count > 0)
                                <span class="text-tut-border-strong">·</span>
                                <span>{{ $course->quizzes_count }} Quiz</span>
                            @endif
                        </div>
                    </div>

                    @if ($course->chapters->isEmpty())
                        <div class="mt-5 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center">
                            <h3 class="text-base font-bold text-tut-ink">Materi sedang disiapkan</h3>
                            <p class="mt-1 text-sm text-tut-muted">
                                Belum ada chapter yang ditambahkan ke kelas ini.
                            </p>
                        </div>
                    @else
                        <div class="mt-5 space-y-4">
                            @foreach ($course->chapters as $chapter)
                                <article wire:key="chapter-{{ $chapter->id }}" class="tut-card overflow-hidden">
                                    {{-- CHAPTER HEADER --}}
                                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-tut-border bg-tut-surface-subtle/70 px-5 py-4">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-2">
                                                <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[11px] font-semibold text-tut-primary">
                                                    Chapter {{ $loop->iteration }}
                                                </span>
                                                <h3 class="text-base font-bold text-tut-ink">
                                                    {{ $chapter->title }}
                                                </h3>
                                            </div>

                                            @if ($chapter->description)
                                                <p class="mt-1.5 text-xs leading-relaxed text-tut-muted">
                                                    {{ $chapter->description }}
                                                </p>
                                            @endif
                                        </div>

                                        <span class="shrink-0 rounded-full border border-tut-border bg-tut-surface px-2.5 py-0.5 font-mono text-[11px] font-medium text-tut-muted">
                                            {{ $chapter->lessons->count() }} Lesson
                                        </span>
                                    </div>

                                    {{-- LESSONS LIST --}}
                                    <div class="divide-y divide-tut-border">
                                        @forelse ($chapter->lessons as $lesson)
                                            <div wire:key="lesson-{{ $lesson->id }}" class="flex items-start gap-3.5 px-5 py-4 transition-colors hover:bg-tut-background/60">
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-tut-primary-soft font-mono text-xs font-semibold text-tut-primary">
                                                    {{ $loop->parent->iteration }}.{{ $loop->iteration }}
                                                </span>

                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                                        <h4 class="text-sm font-semibold text-tut-ink">
                                                            {{ $lesson->title }}
                                                        </h4>

                                                        <div class="flex flex-wrap gap-1.5">
                                                            @if ($lesson->content)
                                                                <span class="rounded-md border border-tut-border bg-tut-surface-subtle px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-tut-ink-soft">
                                                                    Teks
                                                                </span>
                                                            @endif

                                                            @if ($lesson->video_url)
                                                                <span class="rounded-md bg-tut-accent-soft px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-tut-ink ring-1 ring-inset ring-tut-ink/10">
                                                                    Video
                                                                </span>
                                                            @endif

                                                            @if ($lesson->image)
                                                                <span class="rounded-md border border-tut-border bg-tut-surface px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-tut-muted">
                                                                    Gambar
                                                                </span>
                                                            @endif

                                                            @if ($lesson->code)
                                                                <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[10px] font-semibold uppercase tracking-wide text-tut-primary">
                                                                    Kode
                                                                </span>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    @if ($lesson->content)
                                                        <p class="mt-1 line-clamp-2 text-xs leading-relaxed text-tut-muted">
                                                            {{ \Illuminate\Support\Str::limit(strip_tags($lesson->content), 120) }}
                                                        </p>
                                                    @endif
                                                </div>
                                            </div>
                                        @empty
                                            <p class="px-5 py-4 text-sm text-tut-muted">
                                                Belum ada lesson di chapter ini.
                                            </p>
                                        @endforelse
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>

                {{-- COURSE RATING ENGINE --}}
                <section id="course-rating-section" class="border-t border-tut-border pt-10">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <span class="tut-eyebrow">Course Rating</span>
                            <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                                Penilaian Kelas
                            </h2>
                        </div>

                        <div class="inline-flex items-center gap-2 rounded-full border border-tut-border bg-tut-surface px-4 py-1.5 shadow-tut-xs">
                            @if ($course->ratings_count > 0)
                                <svg class="h-4 w-4 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M10.868 2.884c-.321-.772-1.415-.772-1.736 0l-1.83 4.401-4.753.381c-.833.067-1.171 1.107-.536 1.651l3.62 3.102-1.106 4.637c-.194.813.691 1.456 1.405 1.02L10 15.591l4.069 2.485c.713.436 1.598-.207 1.404-1.02l-1.106-4.637 3.62-3.102c.635-.544.297-1.584-.536-1.65l-4.752-.382-1.831-4.401z" clip-rule="evenodd" />
                                </svg>
                                <span class="text-sm font-bold text-tut-ink">{{ number_format((float) $course->ratings_avg_rating, 1) }}</span>
                                <span class="text-xs text-tut-muted">/ 5 ({{ $course->ratings_count }} rating)</span>
                            @else
                                <span class="text-xs font-medium text-tut-muted">Belum ada rating (0 rating)</span>
                            @endif
                        </div>
                    </div>

                    <div class="tut-card mt-5 p-6">
                        @if ($canRate)
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border pb-4">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-success-soft px-3 py-1 text-xs font-semibold text-tut-success">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                    Seluruh Materi Selesai (100%)
                                </span>

                                @if ($userRatingRecord)
                                    <span class="tut-badge-primary px-3 py-1">
                                        Rating Kamu Saat Ini: ★ {{ $userRatingRecord->rating }} / 5
                                    </span>
                                @endif
                            </div>

                            @if (session('rating_success'))
                                <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                                    {{ session('rating_success') }}
                                </div>
                            @endif

                            <form wire:submit="submitRating" id="course-rating-form" class="mt-5">
                                <p class="text-base font-semibold text-tut-ink">
                                    {{ $userRatingRecord ? 'Perbarui Penilaianmu untuk Kelas Ini' : 'Berikan Penilaianmu untuk Kelas Ini' }}
                                </p>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Pilih bintang 1 sampai 5 sesuai pengalaman belajarmu di kelas ini.
                                </p>

                                <div class="mt-4 flex flex-wrap gap-2.5" role="radiogroup" aria-label="Pilih bintang 1 sampai 5">
                                    @for ($star = 1; $star <= 5; $star++)
                                        @php
                                            $isSelected = is_numeric($selectedRating) && (int) $selectedRating >= $star;
                                            $isExact = is_numeric($selectedRating) && (int) $selectedRating === $star;
                                        @endphp
                                        <button
                                            type="button"
                                            wire:key="rating-star-{{ $star }}"
                                            wire:click="selectRating({{ $star }})"
                                            aria-pressed="{{ $isExact ? 'true' : 'false' }}"
                                            class="inline-flex items-center gap-1.5 rounded-tut-md border px-4 py-2 text-sm font-semibold transition-all {{ $isSelected ? 'border-tut-primary/30 bg-tut-accent text-tut-ink shadow-tut-xs' : 'border-tut-border bg-tut-surface text-tut-ink-soft hover:border-tut-border-strong hover:bg-tut-surface-subtle' }}"
                                        >
                                            <span class="text-base {{ $isSelected ? 'text-amber-600' : 'text-tut-muted/60' }}">★</span>
                                            <span>{{ $star }}</span>
                                        </button>
                                    @endfor
                                </div>

                                @error('selectedRating')
                                    <p class="mt-3 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror

                                <div class="mt-5 flex flex-wrap items-center gap-4">
                                    <button
                                        type="submit"
                                        wire:loading.attr="disabled"
                                        class="tut-btn-primary px-5"
                                    >
                                        <span wire:loading.remove wire:target="submitRating">
                                            {{ $userRatingRecord ? 'Perbarui Rating' : 'Kirim Rating' }}
                                        </span>
                                        <span wire:loading wire:target="submitRating">
                                            Menyimpan Rating...
                                        </span>
                                    </button>

                                    @if (is_numeric($selectedRating) && (int) $selectedRating >= 1 && (int) $selectedRating <= 5)
                                        <span class="text-xs text-tut-muted">
                                            Pilihanmu: <strong class="text-tut-ink">{{ (int) $selectedRating }} dari 5 bintang</strong>
                                        </span>
                                    @endif
                                </div>
                            </form>
                        @else
                            <div class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-surface-subtle px-3 py-1 text-xs font-semibold text-tut-ink-soft">
                                        <svg class="h-3.5 w-3.5 text-tut-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                        </svg>
                                        Formulir Rating Terkunci
                                    </span>

                                    @if ($isEnrolled && $totalLessons > 0)
                                        <span class="font-mono text-xs font-semibold text-tut-primary">
                                            {{ $completedLessonsCount }}/{{ $totalLessons }} Lesson ({{ $progressPercent }}%)
                                        </span>
                                    @endif
                                </div>

                                <p class="mt-3 text-sm font-semibold text-tut-ink">
                                    Rating baru tersedia setelah seluruh materi diselesaikan.
                                </p>

                                @if ($totalLessons === 0)
                                    <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                        Kelas ini belum memiliki lesson sehingga belum memenuhi syarat penyelesaian untuk diberi rating.
                                    </p>
                                @elseif (! auth()->check())
                                    <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                        Silakan login, daftar ke kelas ini, dan selesaikan seluruh {{ $totalLessons }} lesson (progres 100%) untuk memberikan rating.
                                    </p>
                                @elseif (! $isEnrolled)
                                    <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                        Daftar ke kelas ini terlebih dahulu dan selesaikan seluruh {{ $totalLessons }} lesson (progres 100%) untuk memberikan rating.
                                    </p>
                                @else
                                    <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                        Kamu telah menyelesaikan {{ $completedLessonsCount }} dari {{ $totalLessons }} lesson ({{ $progressPercent }}%). Selesaikan seluruh materi hingga 100% untuk membuka formulir penilaian.
                                    </p>
                                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                                        <div class="h-full rounded-full bg-tut-primary" style="width: {{ $progressPercent }}%"></div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>

                {{-- COMMUNITY DISCUSSION & REVIEWS --}}
                <section id="course-discussion-section" class="border-t border-tut-border pt-10">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <span class="tut-eyebrow">Community Discussion &amp; Reviews</span>
                            <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                                Diskusi &amp; Ulasan Kelas
                            </h2>
                        </div>

                        <span class="tut-badge-neutral px-3 py-1 font-mono">
                            {{ $comments->total() }} Komentar
                        </span>
                    </div>

                    {{-- COMPOSER / ACCESS GATE --}}
                    <div class="tut-card mt-5 p-6">
                        @if ($canComment)
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-9 w-9 items-center justify-center rounded-full bg-tut-accent text-xs font-bold text-tut-ink">
                                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="text-[11px] font-medium text-tut-muted">Berdiskusi sebagai</p>
                                        <p class="text-sm font-semibold text-tut-ink">{{ auth()->user()->name }}</p>
                                    </div>
                                </div>

                                <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-1 text-xs font-semibold text-tut-success">
                                    ✓ Peserta Terdaftar
                                </span>
                            </div>

                            @if (session('comment_success'))
                                <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                                    {{ session('comment_success') }}
                                </div>
                            @endif

                            <form wire:submit="submitComment" id="course-comment-form" class="mt-4">
                                <label for="course-comment-input" class="tut-label">
                                    Tulis Tanggapan atau Pertanyaan
                                </label>

                                <textarea
                                    id="course-comment-input"
                                    wire:model="comment"
                                    rows="4"
                                    maxlength="2000"
                                    placeholder="Bagikan pengalaman belajar, ulasan, atau tanyakan materi kepada peserta lain..."
                                    class="tut-input resize-y leading-relaxed"
                                ></textarea>

                                @error('comment')
                                    <p class="mt-2 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror

                                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                                    <span class="text-xs text-tut-muted">Maksimal 2000 karakter.</span>

                                    <button
                                        type="submit"
                                        wire:loading.attr="disabled"
                                        class="tut-btn-primary px-5"
                                    >
                                        <span wire:loading.remove wire:target="submitComment">Kirim Komentar</span>
                                        <span wire:loading wire:target="submitComment">Mengirim...</span>
                                    </button>
                                </div>
                            </form>
                        @elseif (! auth()->check())
                            <div class="flex flex-col justify-between gap-4 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-5 sm:flex-row sm:items-center">
                                <div>
                                    <p class="text-sm font-semibold text-tut-ink">
                                        Silakan login terlebih dahulu untuk berpartisipasi dalam diskusi kelas.
                                    </p>
                                    <p class="mt-1 text-xs text-tut-muted">
                                        Setelah login dan mendaftar ke kelas gratis ini, kamu dapat langsung mengirim komentar dan berdiskusi.
                                    </p>
                                </div>

                                <a href="{{ route('login') }}" class="tut-btn-primary shrink-0">
                                    Login untuk Berdiskusi
                                </a>
                            </div>
                        @else
                            <div class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-5">
                                <p class="text-sm font-semibold text-tut-ink">
                                    Khusus peserta terdaftar
                                </p>
                                <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                    Kamu harus mendaftar kelas ini sebelum dapat mengirim komentar diskusi. Klik tombol <strong class="text-tut-ink">Daftar Kelas &amp; Mulai Belajar</strong> di panel kanan untuk bergabung gratis.
                                </p>
                            </div>
                        @endif
                    </div>

                    {{-- COMMENTS LIST --}}
                    <div id="course-comments-list" class="mt-5 space-y-4">
                        @forelse ($comments as $commentItem)
                            @php
                                $commentAvatarUrl = null;
                                if (filled($commentItem->user?->profile_photo)) {
                                    $rawCommentPhoto = trim((string) $commentItem->user->profile_photo);
                                    $isExternalCommentPhoto = str_starts_with($rawCommentPhoto, 'http://') || str_starts_with($rawCommentPhoto, 'https://');
                                    $normalizedCommentPhoto = ltrim((string) preg_replace('~^/?storage/~', '', $rawCommentPhoto), '/');
                                    $commentAvatarUrl = $isExternalCommentPhoto ? $rawCommentPhoto : asset('storage/' . $normalizedCommentPhoto);
                                }
                            @endphp
                            <article wire:key="course-comment-{{ $commentItem->id }}" class="tut-card p-5">
                                <div class="flex items-start gap-3.5">
                                    @if ($commentAvatarUrl)
                                        <img
                                            src="{{ $commentAvatarUrl }}"
                                            alt="Avatar {{ $commentItem->user->name }}"
                                            class="h-10 w-10 shrink-0 rounded-full object-cover ring-1 ring-tut-border"
                                        >
                                    @else
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-tut-primary-soft text-sm font-bold text-tut-primary">
                                            {{ strtoupper(substr($commentItem->user?->name ?? 'U', 0, 1)) }}
                                        </div>
                                    @endif

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-sm font-semibold text-tut-ink">
                                                {{ $commentItem->user?->name ?? 'Pengguna TUT.EDU' }}
                                            </h3>

                                            @if ((int) $commentItem->user_id === (int) $course->creator_id)
                                                <span class="tut-badge-accent text-[10px]">
                                                    Creator Kelas
                                                </span>
                                            @endif
                                        </div>

                                        <p class="mt-0.5 text-xs text-tut-muted">
                                            {{ $commentItem->created_at?->diffForHumans() ?? 'Baru saja' }}
                                            @if ($commentItem->created_at)
                                                · {{ $commentItem->created_at->format('d M Y, H:i') }}
                                            @endif
                                        </p>

                                        <p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-tut-ink-soft">{{ $commentItem->comment }}</p>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center">
                                <h3 class="text-base font-bold text-tut-ink">
                                    Belum ada diskusi pada kelas ini
                                </h3>
                                <p class="mt-1 text-sm text-tut-muted">
                                    Jadilah peserta pertama yang memberikan tanggapan atau berbagi pendapat.
                                </p>
                            </div>
                        @endforelse

                        @if ($comments->hasPages())
                            <div class="pt-2">
                                {{ $comments->links() }}
                            </div>
                        @endif
                    </div>
                </section>
            </div>

            {{-- RIGHT STICKY SIDEBAR: THUMBNAIL, CTA, SUMMARY --}}
            <aside class="lg:sticky lg:top-24 lg:col-span-4">
                <div class="tut-card overflow-hidden">
                    {{-- THUMBNAIL --}}
                    <div class="aspect-[16/9] overflow-hidden bg-tut-primary-soft">
                        @if ($course->thumbnail)
                            <img
                                src="{{ asset('storage/' . $course->thumbnail) }}"
                                alt="Thumbnail {{ $course->title }}"
                                class="h-full w-full object-cover"
                            >
                        @else
                            <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-4xl font-bold text-tut-accent">
                                &lt;/&gt;
                            </div>
                        @endif
                    </div>

                    <div class="p-6">
                        {{-- ENROLLMENT / ACTION BLOCK (PRIORITY AT TOP) --}}
                        <div>
                            @if ($course->status !== 'published')
                                <div class="rounded-xl border border-tut-border bg-tut-surface-subtle px-3.5 py-2.5 text-xs font-semibold text-tut-ink-soft">
                                    Status Pendaftaran: Belum Dibuka ({{ strtoupper($course->status) }})
                                </div>

                                <p class="mt-2.5 text-xs leading-relaxed text-tut-muted">
                                    Kelas ini belum berstatus PUBLISHED. Pendaftaran peserta tidak tersedia pada mode pratinjau.
                                </p>

                                <button
                                    type="button"
                                    disabled
                                    class="tut-btn-secondary mt-4 w-full cursor-not-allowed opacity-60"
                                >
                                    Pendaftaran Belum Tersedia
                                </button>
                            @elseif (! auth()->check())
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-tut-muted">Akses Kelas</span>
                                    <span class="tut-badge-accent">100% Gratis</span>
                                </div>

                                <button
                                    type="button"
                                    wire:click="enroll"
                                    wire:loading.attr="disabled"
                                    class="tut-btn-primary mt-4 w-full py-3"
                                >
                                    <span wire:loading.remove wire:target="enroll">
                                        Login untuk Mendaftar Kelas
                                    </span>
                                    <span wire:loading wire:target="enroll">
                                        Mengarahkan ke Login...
                                    </span>
                                </button>

                                <p class="mt-3 text-center text-xs text-tut-muted">
                                    <a href="{{ route('login') }}" class="font-semibold text-tut-primary hover:underline">Login</a>
                                    ·
                                    <a href="{{ route('register') }}" class="font-semibold text-tut-primary hover:underline">Daftar Akun</a>
                                </p>
                            @elseif ($isEnrolled)
                                <div class="flex items-center justify-between rounded-xl bg-tut-success-soft px-3.5 py-2 text-xs font-semibold text-tut-success">
                                    <span>✓ Sudah Terdaftar</span>
                                    @if ($enrollment?->enrolled_at)
                                        <span class="font-mono text-[11px]">{{ $enrollment->enrolled_at->format('d M Y') }}</span>
                                    @endif
                                </div>

                                @if ($totalLessons > 0)
                                    <div class="mt-4">
                                        <div class="flex items-center justify-between text-xs">
                                            <span class="text-tut-muted">Progres Belajarmu</span>
                                            <span class="font-mono font-semibold text-tut-primary">{{ $progressPercent }}%</span>
                                        </div>
                                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                                            <div class="h-full rounded-full bg-tut-primary" style="width: {{ $progressPercent }}%"></div>
                                        </div>
                                    </div>
                                @endif

                                <button
                                    type="button"
                                    wire:click="enroll"
                                    wire:loading.attr="disabled"
                                    class="tut-btn-primary mt-4 w-full py-3"
                                >
                                    <span wire:loading.remove wire:target="enroll">Lanjutkan Belajar &rarr;</span>
                                    <span wire:loading wire:target="enroll">Membuka Ruang Belajar...</span>
                                </button>
                            @else
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-tut-muted">Pendaftaran Sekali Klik</span>
                                    <span class="tut-badge-accent">100% Gratis</span>
                                </div>

                                <p class="mt-2 text-xs leading-relaxed text-tut-muted">
                                    Siap menambah keterampilan baru? Daftar sekali klik dan langsung mulai belajar.
                                </p>

                                <button
                                    type="button"
                                    wire:click="enroll"
                                    wire:loading.attr="disabled"
                                    class="tut-btn-primary mt-4 w-full py-3"
                                >
                                    <span wire:loading.remove wire:target="enroll">Daftar Kelas &amp; Mulai Belajar &rarr;</span>
                                    <span wire:loading wire:target="enroll">Mendaftarkan...</span>
                                </button>
                            @endif
                        </div>

                        {{-- COURSE METADATA --}}
                        <div class="mt-6 border-t border-tut-border pt-5">
                            <h2 class="text-sm font-bold text-tut-ink">Tentang Kelas Ini</h2>

                            <dl class="mt-3 divide-y divide-tut-border text-xs">
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Tipe Kelas</dt>
                                    <dd class="font-semibold text-tut-ink">{{ $course->course_type === 'official' ? 'Official TUT.EDU' : 'Community' }}</dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Kategori</dt>
                                    <dd class="font-semibold text-tut-ink">{{ $course->category?->name ?? 'Umum' }}</dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Tingkat</dt>
                                    <dd class="font-semibold capitalize text-tut-ink">{{ $course->level }}</dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Pengajar</dt>
                                    <dd class="font-semibold text-tut-ink">
                                        @if ($course->course_type === 'official')
                                            TUT.EDU
                                        @elseif (filled($course->creator?->username))
                                            <a href="{{ route('profile.show', ['username' => $course->creator->username]) }}" class="text-tut-primary hover:underline">
                                                {{ $course->creator->name }}
                                            </a>
                                        @else
                                            {{ $course->creator?->name ?? 'Kreator Komunitas' }}
                                        @endif
                                    </dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Peserta</dt>
                                    <dd class="font-semibold text-tut-ink">{{ $course->enrollments_count }} peserta</dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Rating</dt>
                                    <dd class="font-semibold text-tut-ink">
                                        @if ($course->ratings_count > 0)
                                            ★ {{ number_format((float) $course->ratings_avg_rating, 1) }} / 5 ({{ $course->ratings_count }})
                                        @else
                                            Belum ada rating
                                        @endif
                                    </dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Struktur</dt>
                                    <dd class="font-mono font-semibold text-tut-ink">{{ $course->chapters->count() }} Ch · {{ $totalLessons }} Lesson</dd>
                                </div>

                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-tut-muted">Kuis Evaluasi</dt>
                                    <dd class="font-semibold text-tut-ink">{{ $course->quizzes_count }} kuis</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        {{-- FOOTER --}}
        <footer class="mt-16 border-t border-tut-border pt-6">
            <div class="flex flex-col items-center justify-between gap-2 text-xs text-tut-muted sm:flex-row">
                <span class="font-semibold text-tut-ink">TUT<span class="text-tut-primary">.EDU</span></span>
                <p>&copy; {{ date('Y') }} TUT.EDU — Learn. Build. Share.</p>
            </div>
        </footer>
    </main>
</div>