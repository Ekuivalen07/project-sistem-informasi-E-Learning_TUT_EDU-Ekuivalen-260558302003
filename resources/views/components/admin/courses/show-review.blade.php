<?php

use App\Models\Course;
use App\Services\CourseApprovalService;
use App\Services\CourseRejectionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Curated Class Review Desk | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    public bool $showRejectionForm = false;

    public bool $confirmingRejection = false;

    public string $rejectionReason = '';

    /** @var array<int, string> */
    public array $improvementPoints = [''];

    public function mount(int $course): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->courseId = $course;

        $this->pendingCourse();
    }

    private function pendingCourse(): Course
    {
        return Course::with([
            'creator:id,name,username,role',
            'category:id,name',
            'submissions' => fn ($query) => $query->where('status', 'pending')->latest('id'),
            'chapters' => fn ($query) => $query->orderBy('order')->orderBy('id'),
            'chapters.lessons' => fn ($query) => $query->orderBy('order')->orderBy('id'),
            'quizzes' => fn ($query) => $query->orderBy('id'),
            'quizzes.questions' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'quizzes.questions.answers' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
        ])
            ->whereKey($this->courseId)
            ->where('course_type', 'community')
            ->where('status', 'pending')
            ->firstOrFail();
    }

    private function youtubeEmbedUrl(?string $url): ?string
    {
        if (! filled($url)) {
            return null;
        }

        $trimmed = trim((string) $url);

        if (! preg_match(
            '~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([a-zA-Z0-9_-]{11})(?:[?&#/].*)?$~i',
            $trimmed,
            $matches
        )) {
            return null;
        }

        return 'https://www.youtube.com/embed/' . $matches[1];
    }

    /**
     * @return array{hasImage: bool, isAvailable: bool, url: ?string}
     */
    private function resolveLessonImage(?string $image): array
    {
        if (! filled($image)) {
            return ['hasImage' => false, 'isAvailable' => false, 'url' => null];
        }

        $raw = trim((string) $image);
        $isExternal = str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://');

        if ($isExternal) {
            $valid = filter_var($raw, FILTER_VALIDATE_URL) !== false;

            return [
                'hasImage' => true,
                'isAvailable' => $valid,
                'url' => $valid ? $raw : null,
            ];
        }

        $normalized = ltrim((string) preg_replace('~^/?storage/~', '', $raw), '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            return ['hasImage' => true, 'isAvailable' => false, 'url' => null];
        }

        $exists = Storage::disk('public')->exists($normalized);

        return [
            'hasImage' => true,
            'isAvailable' => $exists,
            'url' => $exists ? asset('storage/' . $normalized) : null,
        ];
    }

    public function approve(CourseApprovalService $approvalService): void
    {
        $admin = Auth::user();
        abort_unless($admin?->role === 'admin', 403);

        try {
            $approvedCourse = $approvalService->approveAndPublish($this->courseId, (int) $admin->id);
        } catch (\DomainException | \InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());

            return;
        } catch (\Throwable) {
            session()->flash('error', 'Terjadi kesalahan saat menyetujui kelas. Seluruh perubahan dibatalkan.');

            return;
        }

        session()->flash(
            'success',
            "Kelas \"{$approvedCourse->title}\" berhasil disetujui dan langsung dipublikasikan ke katalog."
        );

        $this->redirectRoute('admin.courses.review', navigate: true);
    }

    public function openRejectionForm(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->resetValidation();
        $this->showRejectionForm = true;
        $this->confirmingRejection = false;

        if ($this->improvementPoints === []) {
            $this->improvementPoints = [''];
        }
    }

    public function cancelRejectionForm(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->resetValidation();
        $this->showRejectionForm = false;
        $this->confirmingRejection = false;
        $this->rejectionReason = '';
        $this->improvementPoints = [''];
    }

    public function addImprovementPoint(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (count($this->improvementPoints) >= 20) {
            return;
        }

        $this->improvementPoints[] = '';
    }

    public function removeImprovementPoint(int $index): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (count($this->improvementPoints) <= 1 || ! array_key_exists($index, $this->improvementPoints)) {
            return;
        }

        unset($this->improvementPoints[$index]);
        $this->improvementPoints = array_values($this->improvementPoints);
        $this->resetValidation();
    }

    public function prepareRejectConfirmation(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->validateStructuredRejectionInput();
        $this->confirmingRejection = true;
    }

    public function cancelRejectConfirmation(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->confirmingRejection = false;
    }

    /**
     * @return array{reason: string, points: array<int, string>}
     */
    private function validateStructuredRejectionInput(): array
    {
        $this->rejectionReason = trim($this->rejectionReason);

        if (! is_array($this->improvementPoints) || $this->improvementPoints === []) {
            $this->improvementPoints = [''];
        }

        $normalizedPoints = [];
        foreach (array_values($this->improvementPoints) as $point) {
            $normalizedPoints[] = is_string($point) ? trim($point) : '';
        }
        $this->improvementPoints = $normalizedPoints;

        $validated = $this->validate(
            [
                'rejectionReason' => ['required', 'string', 'min:10', 'max:2000'],
                'improvementPoints' => ['required', 'array', 'min:1', 'max:20'],
                'improvementPoints.*' => ['required', 'string', 'min:3', 'max:500'],
            ],
            [
                'rejectionReason.required' => 'Alasan penolakan wajib diisi dan tidak boleh kosong.',
                'rejectionReason.min' => 'Alasan penolakan harus spesifik (minimal 10 karakter).',
                'rejectionReason.max' => 'Alasan penolakan maksimal 2000 karakter.',
                'improvementPoints.required' => 'Minimal satu poin perbaikan wajib diberikan.',
                'improvementPoints.min' => 'Minimal satu poin perbaikan wajib diberikan.',
                'improvementPoints.*.required' => 'Setiap poin perbaikan wajib diisi dan tidak boleh kosong.',
                'improvementPoints.*.min' => 'Setiap poin perbaikan minimal 3 karakter.',
                'improvementPoints.*.max' => 'Setiap poin perbaikan maksimal 500 karakter.',
            ]
        );

        return [
            'reason' => $validated['rejectionReason'],
            'points' => array_values($validated['improvementPoints']),
        ];
    }

    public function reject(CourseRejectionService $rejectionService): void
    {
        $admin = Auth::user();
        abort_unless($admin?->role === 'admin', 403);

        $validated = $this->validateStructuredRejectionInput();

        try {
            $rejectedCourse = $rejectionService->rejectWithFeedback(
                $this->courseId,
                (int) $admin->id,
                $validated['reason'],
                $validated['points']
            );
        } catch (\DomainException | \InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());

            return;
        } catch (\Throwable) {
            session()->flash('error', 'Terjadi kesalahan saat menolak pengajuan kelas. Seluruh perubahan dibatalkan.');

            return;
        }

        session()->flash(
            'success',
            "Pengajuan kelas \"{$rejectedCourse->title}\" ditolak dengan feedback terstruktur."
        );

        $this->redirectRoute('admin.courses.review', navigate: true);
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $course = $this->pendingCourse();

        $chaptersWithoutLessonsCount = 0;
        $emptyLessonsCount = 0;
        $invalidVideoCount = 0;
        $missingImageCount = 0;

        foreach ($course->chapters as $chapter) {
            if ($chapter->lessons->isEmpty()) {
                $chaptersWithoutLessonsCount++;
            }

            foreach ($chapter->lessons as $lesson) {
                $embedUrl = $this->youtubeEmbedUrl($lesson->video_url);
                $imageMeta = $this->resolveLessonImage($lesson->image);

                $lesson->youtube_embed_url = $embedUrl;
                $lesson->has_invalid_video = filled($lesson->video_url) && $embedUrl === null;
                $lesson->resolved_image = $imageMeta;

                if ($lesson->has_invalid_video) {
                    $invalidVideoCount++;
                }

                if ($imageMeta['hasImage'] && ! $imageMeta['isAvailable']) {
                    $missingImageCount++;
                }

                if (! filled($lesson->content) && ! filled($lesson->video_url) && ! filled($lesson->image) && ! filled($lesson->code)) {
                    $emptyLessonsCount++;
                }
            }
        }

        $quizzesWithoutQuestionsCount = 0;
        $questionsWithoutAnswersCount = 0;
        $questionsWithoutCorrectAnswerCount = 0;

        foreach ($course->quizzes as $quiz) {
            if ($quiz->questions->isEmpty()) {
                $quizzesWithoutQuestionsCount++;
            }

            foreach ($quiz->questions as $question) {
                if ($question->answers->isEmpty()) {
                    $questionsWithoutAnswersCount++;
                } elseif (! $question->answers->contains(fn ($ans) => (bool) $ans->is_correct)) {
                    $questionsWithoutCorrectAnswerCount++;
                }
            }
        }

        $latestSubmission = $course->submissions->first();

        return view('components.admin.courses.show-review', [
            'course' => $course,
            'submittedAt' => $latestSubmission?->created_at ?? $course->updated_at,
            'completeness' => [
                'chaptersWithoutLessons' => $chaptersWithoutLessonsCount,
                'emptyLessons' => $emptyLessonsCount,
                'invalidVideos' => $invalidVideoCount,
                'missingImages' => $missingImageCount,
                'quizzesWithoutQuestions' => $quizzesWithoutQuestionsCount,
                'questionsWithoutAnswers' => $questionsWithoutAnswersCount,
                'questionsWithoutCorrectAnswer' => $questionsWithoutCorrectAnswerCount,
            ],
        ]);
    }
};
?>

<x-admin-shell>
    {{-- BACK LINK --}}
    <a
        href="{{ route('admin.courses.review') }}"
        class="mb-5 inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
    >
        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
        </svg>
        <span>Kembali ke Review Queue</span>
    </a>

    {{-- HEADER --}}
    <header class="mb-6">
        <span class="tut-eyebrow">TUT.EDU Admin · Curated Class Review Desk</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            Inspeksi &amp; Review Kelas
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Periksa kelengkapan informasi dasar, struktur chapter &amp; lesson, media pembelajaran, serta kuis sebelum mengambil keputusan.
        </p>
    </header>

    {{-- FLASH ALERTS --}}
    @if (session('error'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-sm font-medium text-tut-danger">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if (session('success'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- COURSE OVERVIEW CARD --}}
    <section class="tut-card mb-6 p-6 sm:p-7">
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex rounded-full bg-tut-warning-soft px-3 py-1 text-[11px] font-semibold uppercase text-tut-warning">
                Pending Review
            </span>
            <span class="tut-badge-primary text-[11px]">
                {{ $course->category?->name ?? 'Tanpa kategori' }}
            </span>
            <span class="tut-badge-neutral text-[11px] capitalize">
                {{ $course->level }}
            </span>
        </div>

        <h2 class="mt-3 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            {{ $course->title }}
        </h2>

        <dl class="mt-5 grid gap-3 rounded-xl border border-tut-border bg-tut-background p-4 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-tut-muted">Pembuat</dt>
                <dd class="mt-0.5 font-semibold text-tut-ink">
                    @if ($course->creator && filled($course->creator->username))
                        <a href="{{ route('profile.show', ['username' => $course->creator->username]) }}" class="text-tut-primary hover:underline">
                            {{ $course->creator->name }}
                        </a>
                    @else
                        {{ $course->creator?->name ?? 'Pengguna tidak ditemukan' }}
                    @endif
                </dd>
            </div>

            <div>
                <dt class="text-tut-muted">Jenis Kelas</dt>
                <dd class="mt-0.5 font-semibold capitalize text-tut-ink">{{ $course->course_type }}</dd>
            </div>

            <div>
                <dt class="text-tut-muted">Tanggal Dibuat</dt>
                <dd class="mt-0.5 font-mono font-medium text-tut-ink">{{ $course->created_at?->format('d M Y, H:i') ?? '-' }}</dd>
            </div>

            <div>
                <dt class="text-tut-muted">Tanggal Pengajuan</dt>
                <dd class="mt-0.5 font-mono font-medium text-tut-ink">{{ $submittedAt?->format('d M Y, H:i') ?? '-' }}</dd>
            </div>

            <div>
                <dt class="text-tut-muted">Struktur Materi</dt>
                <dd class="mt-0.5 font-mono font-semibold text-tut-ink">
                    {{ $course->chapters->count() }} Ch · {{ $course->chapters->sum(fn ($c) => $c->lessons->count()) }} Lesson · {{ $course->quizzes->count() }} Kuis
                </dd>
            </div>
        </dl>

        <div class="mt-5 border-t border-tut-border pt-5">
            <h3 class="text-xs font-bold uppercase tracking-wider text-tut-muted">Deskripsi Kelas</h3>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-tut-ink-soft">{{ $course->description }}</p>
        </div>

        @if ($course->thumbnail)
            <div class="mt-5 overflow-hidden rounded-xl border border-tut-border bg-tut-background">
                <img
                    src="{{ asset('storage/' . $course->thumbnail) }}"
                    alt="Thumbnail {{ $course->title }}"
                    class="max-h-80 w-full object-cover"
                >
            </div>
        @endif
    </section>

    {{-- QUALITY & COMPLETENESS AUDIT --}}
    @php
        $hasCompletenessWarnings = array_sum($completeness) > 0;
    @endphp
    <section class="tut-card mb-8 p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <span class="tut-eyebrow">Inspeksi Kelengkapan</span>
                <h2 class="mt-1 text-lg font-bold text-tut-ink">
                    Indikator Kualitas &amp; Kelengkapan Materi
                </h2>
            </div>

            @if ($hasCompletenessWarnings)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-warning-soft px-3 py-1 text-xs font-semibold text-tut-warning">
                    Perlu Perhatian ({{ array_sum($completeness) }} temuan)
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-success-soft px-3 py-1 text-xs font-semibold text-tut-success">
                    ✓ Struktur Lengkap
                </span>
            @endif
        </div>

        <div class="mt-4 flex flex-wrap gap-2 text-xs font-semibold">
            @if ($completeness['chaptersWithoutLessons'] > 0)
                <span class="rounded-full bg-tut-danger-soft px-3 py-1 text-tut-danger">
                    {{ $completeness['chaptersWithoutLessons'] }} Chapter tanpa lesson
                </span>
            @endif
            @if ($completeness['emptyLessons'] > 0)
                <span class="rounded-full bg-tut-danger-soft px-3 py-1 text-tut-danger">
                    {{ $completeness['emptyLessons'] }} Lesson tanpa konten
                </span>
            @endif
            @if ($completeness['invalidVideos'] > 0)
                <span class="rounded-full bg-tut-warning-soft px-3 py-1 text-tut-warning">
                    {{ $completeness['invalidVideos'] }} URL video tidak valid
                </span>
            @endif
            @if ($completeness['missingImages'] > 0)
                <span class="rounded-full bg-tut-warning-soft px-3 py-1 text-tut-warning">
                    {{ $completeness['missingImages'] }} Gambar tidak tersedia di storage
                </span>
            @endif
            @if ($completeness['quizzesWithoutQuestions'] > 0)
                <span class="rounded-full bg-tut-danger-soft px-3 py-1 text-tut-danger">
                    {{ $completeness['quizzesWithoutQuestions'] }} Kuis tanpa pertanyaan
                </span>
            @endif
            @if ($completeness['questionsWithoutAnswers'] > 0)
                <span class="rounded-full bg-tut-danger-soft px-3 py-1 text-tut-danger">
                    {{ $completeness['questionsWithoutAnswers'] }} Pertanyaan tanpa opsi jawaban
                </span>
            @endif
            @if ($completeness['questionsWithoutCorrectAnswer'] > 0)
                <span class="rounded-full bg-tut-danger-soft px-3 py-1 text-tut-danger">
                    {{ $completeness['questionsWithoutCorrectAnswer'] }} Pertanyaan tanpa kunci jawaban benar
                </span>
            @endif
            @if (! $hasCompletenessWarnings)
                <span class="rounded-full bg-tut-success-soft px-3 py-1 text-tut-success">
                    Seluruh chapter, lesson, media, dan kuis memenuhi kelengkapan pemeriksaan.
                </span>
            @endif
        </div>

        @if ($course->chapters->isNotEmpty() || $course->quizzes->isNotEmpty())
            <div class="mt-5 border-t border-tut-border pt-4">
                <p class="mb-2.5 text-[11px] font-semibold uppercase tracking-wider text-tut-muted">
                    Navigasi Cepat Kurikulum
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($course->chapters as $navChapter)
                        <a
                            href="#chapter-{{ $navChapter->id }}"
                            class="rounded-lg border border-tut-border bg-tut-background px-3 py-1.5 text-xs font-medium text-tut-ink-soft transition-colors hover:border-tut-primary/40 hover:bg-tut-primary-soft hover:text-tut-primary"
                        >
                            Ch {{ $loop->iteration }}: {{ \Illuminate\Support\Str::limit($navChapter->title, 28) }}
                        </a>
                    @endforeach
                    <a
                        href="#quiz-review-section"
                        class="rounded-lg bg-tut-primary-soft px-3 py-1.5 text-xs font-semibold text-tut-primary transition-colors hover:bg-tut-primary hover:text-white"
                    >
                        Kuis ({{ $course->quizzes->count() }})
                    </a>
                    <a
                        href="#decision-section"
                        class="rounded-lg bg-tut-accent px-3 py-1.5 text-xs font-semibold text-tut-ink transition-colors hover:bg-tut-accent-hover"
                    >
                        Keputusan Review &darr;
                    </a>
                </div>
            </div>
        @endif
    </section>

    {{-- CURRICULUM INSPECTION --}}
    <div class="mb-4 flex items-end justify-between gap-3">
        <div>
            <span class="tut-eyebrow">Curriculum Inspection</span>
            <h2 class="mt-1 text-xl font-bold text-tut-ink">Kurikulum Kelas</h2>
        </div>
        <span class="font-mono text-xs text-tut-muted">
            {{ $course->chapters->count() }} Chapter · {{ $course->chapters->sum(fn ($chapter) => $chapter->lessons->count()) }} Lesson
        </span>
    </div>

    <div class="space-y-5">
        @forelse ($course->chapters as $chapter)
            <section id="chapter-{{ $chapter->id }}" class="tut-card scroll-mt-20 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-4">
                    <div>
                        <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[11px] font-semibold text-tut-primary">
                            Chapter {{ $loop->iteration }}
                        </span>
                        <h3 class="mt-1.5 text-lg font-bold text-tut-ink">{{ $chapter->title }}</h3>
                        @if ($chapter->description)
                            <p class="mt-1 text-xs text-tut-muted">{{ $chapter->description }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="tut-badge-neutral font-mono text-[11px]">
                            {{ $chapter->lessons->count() }} Lesson
                        </span>
                        @if ($chapter->lessons->isEmpty())
                            <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                Chapter Tanpa Lesson
                            </span>
                        @endif
                    </div>
                </div>

                <div class="space-y-5 p-5 sm:p-6">
                    @forelse ($chapter->lessons as $lesson)
                        @php
                            $resolvedImg = $lesson->resolved_image ?? ['hasImage' => false, 'isAvailable' => false, 'url' => null];
                        @endphp
                        <article class="rounded-xl border border-tut-border bg-tut-background p-5">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-tut-border pb-3">
                                <h4 class="text-base font-bold text-tut-ink">
                                    Lesson {{ $loop->iteration }}: {{ $lesson->title }}
                                </h4>
                                <span class="rounded-md border border-tut-border bg-tut-surface px-2 py-0.5 font-mono text-[11px] text-tut-muted">
                                    Urutan #{{ $lesson->order ?? $loop->iteration }}
                                </span>
                            </div>

                            {{-- MATERI TEKS --}}
                            @if ($lesson->content)
                                <div class="mt-4">
                                    <p class="mb-2 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                        Materi Teks
                                    </p>
                                    <div class="whitespace-pre-line rounded-xl border border-tut-border bg-tut-surface p-4 text-sm leading-relaxed text-tut-ink-soft">{{ $lesson->content }}</div>
                                </div>
                            @endif

                            {{-- VIDEO YOUTUBE --}}
                            @if ($lesson->video_url)
                                <div class="mt-5">
                                    <p class="mb-2 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                        Video Pembelajaran
                                    </p>

                                    @if ($lesson->youtube_embed_url)
                                        <div class="aspect-video overflow-hidden rounded-xl border border-tut-border bg-slate-950">
                                            <iframe
                                                src="{{ $lesson->youtube_embed_url }}"
                                                title="{{ $lesson->title }}"
                                                class="h-full w-full"
                                                allowfullscreen
                                            ></iframe>
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-amber-200 bg-tut-warning-soft p-4 text-xs">
                                            <p class="font-semibold text-tut-danger">
                                                URL video tidak valid atau bukan domain YouTube yang didukung (tidak disematkan demi keamanan).
                                            </p>
                                            <p class="mt-1 break-all font-mono text-tut-ink-soft">
                                                URL tersimpan: {{ $lesson->video_url }}
                                            </p>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- GAMBAR PENDUKUNG --}}
                            @if ($resolvedImg['hasImage'])
                                <div class="mt-5">
                                    <p class="mb-2 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                        Gambar / Infografis
                                    </p>

                                    @if ($resolvedImg['isAvailable'] && $resolvedImg['url'])
                                        <div class="rounded-xl border border-tut-border bg-tut-surface p-3">
                                            <img
                                                src="{{ $resolvedImg['url'] }}"
                                                alt="Gambar {{ $lesson->title }}"
                                                class="mx-auto max-h-96 w-auto rounded-lg object-contain"
                                            >
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-dashed border-red-300 bg-tut-danger-soft/70 p-4 text-xs font-semibold text-tut-danger">
                                            Media gambar tidak dapat dimuat atau tidak tersedia di storage ({{ $lesson->image }}).
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- KODE --}}
                            @if ($lesson->code)
                                <div class="mt-5">
                                    <p class="mb-2 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                        Source Code
                                    </p>
                                    <pre class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs leading-relaxed text-slate-100"><code>{{ $lesson->code }}</code></pre>
                                </div>
                            @endif

                            @if (! $lesson->content && ! $lesson->video_url && ! $lesson->image && ! $lesson->code)
                                <p class="mt-4 rounded-xl border border-red-200 bg-tut-danger-soft p-3 text-xs font-semibold text-tut-danger">
                                    Lesson ini belum memiliki materi (teks, video, gambar, maupun kode).
                                </p>
                            @endif
                        </article>
                    @empty
                        <p class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-5 text-center text-xs text-tut-muted">
                            Belum ada Lesson pada Chapter ini.
                        </p>
                    @endforelse
                </div>
            </section>
        @empty
            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center text-sm text-tut-muted">
                Belum ada Chapter pada kelas ini.
            </div>
        @endforelse
    </div>

    {{-- QUIZ INSPECTION --}}
    <section id="quiz-review-section" class="tut-card mt-8 scroll-mt-20 p-6 sm:p-7">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
            <div>
                <span class="tut-eyebrow">Quiz Review</span>
                <h2 class="mt-1 text-xl font-bold text-tut-ink">Pemeriksaan Kuis Kelas</h2>
            </div>
            <span class="font-mono text-xs text-tut-muted">{{ $course->quizzes->count() }} Kuis</span>
        </div>

        @forelse ($course->quizzes as $quiz)
            <article wire:key="review-quiz-{{ $quiz->id }}" class="mt-5 rounded-xl border border-tut-border bg-tut-background p-5">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-tut-border pb-3.5">
                    <div>
                        <h3 class="text-base font-bold text-tut-ink">
                            Kuis {{ $loop->iteration }}: {{ $quiz->title }}
                        </h3>
                        @if ($quiz->description)
                            <p class="mt-1 text-xs text-tut-muted">{{ $quiz->description }}</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <span class="tut-badge-accent font-mono text-[11px]">
                            Lulus: {{ number_format((float) $quiz->passing_score, 0) }}%
                        </span>
                        <span class="tut-badge-neutral font-mono text-[11px]">
                            {{ $quiz->questions->count() }} Pertanyaan
                        </span>
                        @if ($quiz->questions->isEmpty())
                            <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                Kuis Tanpa Pertanyaan
                            </span>
                        @endif
                    </div>
                </div>

                <div class="mt-4 space-y-3.5">
                    @forelse ($quiz->questions as $question)
                        @php
                            $hasCorrectAnswer = $question->answers->contains(fn ($ans) => (bool) $ans->is_correct);
                        @endphp
                        <div wire:key="review-question-{{ $question->id }}" class="rounded-xl border border-tut-border bg-tut-surface p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-tut-ink">
                                    {{ $loop->iteration }}. {{ $question->question }}
                                </p>

                                @if ($question->answers->isEmpty())
                                    <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                        Tanpa Pilihan Jawaban
                                    </span>
                                @elseif (! $hasCorrectAnswer)
                                    <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                        Tanpa Kunci Jawaban Benar
                                    </span>
                                @endif
                            </div>

                            @if ($question->answers->isNotEmpty())
                                <ul class="mt-3 space-y-1.5 text-xs">
                                    @foreach ($question->answers as $answer)
                                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 {{ $answer->is_correct ? 'border-emerald-300 bg-tut-success-soft/70 font-semibold text-tut-ink' : 'border-tut-border bg-tut-background text-tut-ink-soft' }}">
                                            <span>{{ $answer->answer }}</span>
                                            @if ($answer->is_correct)
                                                <span class="rounded-full bg-tut-success px-2 py-0.5 text-[10px] font-semibold text-white">
                                                    ✓ Kunci Benar
                                                </span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @empty
                        <p class="rounded-xl border border-dashed border-red-300 bg-tut-danger-soft/60 p-4 text-xs font-semibold text-tut-danger">
                            Kuis ini belum memiliki pertanyaan.
                        </p>
                    @endforelse
                </div>
            </article>
        @empty
            <div class="mt-5 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-6 text-center text-xs text-tut-muted">
                Kelas ini belum memiliki kuis.
            </div>
        @endforelse
    </section>

    {{-- ADMIN DECISION PANEL --}}
    <section id="decision-section" class="tut-card mt-8 scroll-mt-20 p-6 sm:p-7">
        <span class="tut-eyebrow">Admin Governance</span>
        <h2 class="mt-1 text-xl font-bold text-tut-ink">Keputusan Review</h2>
        <p class="mt-1 text-sm text-tut-muted">
            Pastikan seluruh informasi, materi, dan kuis sudah diperiksa sebelum menyetujui atau menolak pengajuan.
        </p>

        @if ($course->course_type === 'community' && $course->status === 'pending')
            <div class="mt-5 flex flex-wrap gap-3">
                <button
                    type="button"
                    wire:click="approve"
                    wire:confirm="Setujui kelas '{{ $course->title }}'? Setelah disetujui, kelas akan langsung dipublikasikan ke katalog TUT.EDU."
                    wire:loading.attr="disabled"
                    wire:target="approve,reject"
                    class="tut-btn-primary px-6 py-3"
                >
                    <span wire:loading.remove wire:target="approve">Approve &amp; Publish ✓</span>
                    <span wire:loading wire:target="approve">Mempublikasikan...</span>
                </button>

                @if (! $showRejectionForm)
                    <button
                        type="button"
                        wire:click="openRejectionForm"
                        class="inline-flex items-center justify-center gap-2 rounded-tut-md border border-red-200 bg-tut-danger-soft px-6 py-3 text-sm font-semibold text-tut-danger transition-colors hover:bg-red-100"
                    >
                        Reject with Feedback ✕
                    </button>
                @endif
            </div>

            @if ($showRejectionForm)
                <div class="mt-6 rounded-xl border border-red-200 bg-tut-background p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-tut-border pb-4">
                        <div>
                            <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 font-mono text-[10px] font-semibold uppercase text-tut-danger">
                                Structured Rejection
                            </span>
                            <h3 class="mt-1.5 text-lg font-bold text-tut-ink">
                                Formulir Penolakan &amp; Poin Perbaikan
                            </h3>
                        </div>

                        <button type="button" wire:click="cancelRejectionForm" class="tut-btn-secondary py-1.5 text-xs">
                            Batal
                        </button>
                    </div>

                    <div class="mt-5 space-y-5">
                        {{-- A. ALASAN PENOLAKAN --}}
                        <div>
                            <label for="rejection-reason" class="tut-label">
                                Alasan Penolakan (Objektif &amp; Spesifik) <span class="text-tut-danger">*</span>
                            </label>
                            <textarea
                                id="rejection-reason"
                                wire:model="rejectionReason"
                                rows="3"
                                maxlength="2000"
                                placeholder="Contoh: Materi pada Chapter 2 belum menjelaskan langkah implementasi secara lengkap dan masih terdapat tautan video yang tidak valid."
                                class="tut-input resize-y leading-relaxed"
                            ></textarea>
                            @error('rejectionReason')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- B. POIN-POIN PERBAIKAN DINAMIS --}}
                        <div>
                            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                <label class="tut-label mb-0">
                                    Poin-Poin Perbaikan (Minimal 1 poin) <span class="text-tut-danger">*</span>
                                </label>
                                <button
                                    type="button"
                                    wire:click="addImprovementPoint"
                                    class="tut-btn-secondary px-3 py-1.5 text-xs"
                                >
                                    + Tambah Poin Perbaikan
                                </button>
                            </div>

                            <div class="space-y-2.5">
                                @foreach ($improvementPoints as $index => $point)
                                    <div wire:key="improvement-point-{{ $index }}" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                                        <span class="inline-flex h-10 w-9 shrink-0 items-center justify-center rounded-tut-md border border-tut-border bg-tut-surface font-mono text-xs font-bold text-tut-muted">
                                            {{ $index + 1 }}.
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <input
                                                type="text"
                                                wire:model="improvementPoints.{{ $index }}"
                                                maxlength="500"
                                                placeholder="Contoh: Lengkapi contoh kode pada Lesson 2"
                                                class="tut-input"
                                            >
                                            @error('improvementPoints.' . $index)
                                                <p class="mt-1 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                            @enderror
                                        </div>
                                        @if (count($improvementPoints) > 1)
                                            <button
                                                type="button"
                                                wire:click="removeImprovementPoint({{ $index }})"
                                                class="shrink-0 rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-2.5 text-xs font-semibold text-tut-danger hover:bg-red-100"
                                            >
                                                Hapus
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>

                            @error('improvementPoints')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- C. KONFIRMASI SEBELUM PENOLAKAN --}}
                        @if ($confirmingRejection)
                            <div class="rounded-xl border border-red-300 bg-tut-danger-soft/75 p-5" role="dialog" aria-modal="true">
                                <h4 class="text-base font-bold text-tut-danger">
                                    Ringkasan Konfirmasi Penolakan
                                </h4>
                                <p class="mt-1 text-xs text-tut-ink-soft">
                                    Setelah dikonfirmasi, status kelas berubah menjadi <code class="rounded bg-white/80 px-1.5 py-0.5 font-mono text-[11px]">rejected</code> dan Creator dapat memperbaiki kelas lalu mengajukannya kembali.
                                </p>

                                <div class="mt-4 rounded-xl border border-tut-border bg-tut-surface p-4 text-xs">
                                    <p class="font-semibold text-tut-ink">Alasan Penolakan:</p>
                                    <p class="mt-1 whitespace-pre-line leading-relaxed text-tut-ink-soft">{{ $rejectionReason }}</p>

                                    <p class="mt-3 font-semibold text-tut-ink">Poin Perbaikan:</p>
                                    <ol class="mt-1 list-decimal space-y-1 pl-5 text-tut-ink-soft">
                                        @foreach ($improvementPoints as $pt)
                                            <li>{{ $pt }}</li>
                                        @endforeach
                                    </ol>
                                </div>

                                <div class="mt-4 flex flex-wrap gap-2.5">
                                    <button
                                        type="button"
                                        wire:click="reject"
                                        wire:loading.attr="disabled"
                                        wire:target="reject,approve"
                                        class="tut-btn-danger py-2.5 text-xs"
                                    >
                                        <span wire:loading.remove wire:target="reject">Konfirmasi &amp; Tolak Kelas</span>
                                        <span wire:loading wire:target="reject">Menolak...</span>
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="cancelRejectConfirmation"
                                        class="tut-btn-secondary py-2.5 text-xs"
                                    >
                                        Edit Feedback
                                    </button>
                                </div>
                            </div>
                        @else
                            <div class="pt-1">
                                <button
                                    type="button"
                                    wire:click="prepareRejectConfirmation"
                                    class="tut-btn-danger px-5"
                                >
                                    Tinjau Ringkasan Penolakan &rarr;
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        @endif
    </section>
</x-admin-shell>