<?php

use App\Models\Course;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Layout('layouts.app')] #[Title('Ruang Belajar | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    #[Locked]
    public ?int $lessonId = null;

    public function mount(int $course, ?int $lesson = null): void
    {
        $this->courseId = $course;

        $courseModel = Course::findOrFail($course);

        abort_unless($courseModel->status === 'published', 403);

        $firstLesson = Lesson::query()
            ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
            ->where('chapters.course_id', $courseModel->id)
            ->orderBy('chapters.order')
            ->orderBy('chapters.id')
            ->orderBy('lessons.order')
            ->orderBy('lessons.id')
            ->select('lessons.id')
            ->first();

        $this->lessonId = $lesson ?? $firstLesson?->id;

        if ($this->lessonId !== null) {
            $this->findLesson($this->lessonId);
        }
    }

    private function findLesson(int $lessonId): Lesson
    {
        return Lesson::query()
            ->where('lessons.id', $lessonId)
            ->join('chapters', 'lessons.chapter_id', '=', 'chapters.id')
            ->where('chapters.course_id', $this->courseId)
            ->select('lessons.*')
            ->firstOrFail();
    }

    private function isEnrolled(): bool
    {
        if (! Auth::check()) {
            return false;
        }

        return Enrollment::query()
            ->where('user_id', Auth::id())
            ->where('course_id', $this->courseId)
            ->exists();
    }

    public function enroll(): void
    {
        if (! Auth::check()) {
            session()->put('url.intended', route('learning.show', ['course' => $this->courseId]));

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
    }

    public function selectLesson(int $lessonId): void
    {
        abort_unless($this->isEnrolled(), 403);

        $this->findLesson($lessonId);

        $this->lessonId = $lessonId;
    }

    public function markCompleted(): void
    {
        abort_unless(Auth::check() && $this->isEnrolled(), 403);

        $course = Course::findOrFail($this->courseId);

        abort_unless($course->status === 'published', 403);

        $lesson = $this->findLesson(
            $this->lessonId ?? abort(404)
        );

        DB::transaction(function () use ($lesson) {
            $existing = Progress::query()
                ->where('user_id', Auth::id())
                ->where('lesson_id', $lesson->id)
                ->first();

            if ($existing) {
                if (! $existing->completed || (int) $existing->course_id !== (int) $this->courseId) {
                    $existing->update([
                        'course_id' => $this->courseId,
                        'completed' => true,
                        'completed_at' => $existing->completed_at ?? now(),
                    ]);
                }

                return $existing;
            }

            return Progress::create([
                'user_id' => Auth::id(),
                'course_id' => $this->courseId,
                'lesson_id' => $lesson->id,
                'completed' => true,
                'completed_at' => now(),
            ]);
        });

        session()->flash('success', 'Lesson berhasil ditandai selesai!');
    }

    public function render()
    {
        $course = Course::with([
            'category',
            'creator',

            'chapters' => fn ($query) => $query->orderBy('order')->orderBy('id'),

            'chapters.lessons' => fn ($query) => $query->orderBy('order')->orderBy('id'),

            'quizzes' => fn ($query) => $query
                ->withCount('questions')
                ->with([
                    'attempts' => fn ($attemptQuery) => $attemptQuery
                        ->where('user_id', Auth::id())
                        ->whereNotNull('completed_at')
                        ->latest('completed_at')
                        ->limit(1),
            ])
            ->orderBy('created_at'),

        ])->findOrFail($this->courseId);

        abort_unless($course->status === 'published', 403);

        $enrolled = $this->isEnrolled();

        $lesson = ($enrolled && $this->lessonId !== null)
            ? $this->findLesson($this->lessonId)
            : null;

        $lessons = $course->chapters->flatMap(
            fn ($chapter) => $chapter->lessons
        )->values();

        $validLessonIds = $lessons
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $totalLessons = $validLessonIds->count();

        $completedIds = ($enrolled && $totalLessons > 0)
            ? Progress::query()
                ->where('user_id', Auth::id())
                ->where('course_id', $this->courseId)
                ->whereIn('lesson_id', $validLessonIds->all())
                ->where('completed', true)
                ->pluck('lesson_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all()
            : [];

        $completedCount = count($completedIds);

        $progressPercent = $totalLessons > 0
            ? (int) floor(min(100, ($completedCount / $totalLessons) * 100))
            : 0;

        $isCourseCompleted = $totalLessons > 0 && $completedCount >= $totalLessons;

        $currentIndex = $lesson
            ? $lessons->search(
                fn ($item) => $item->id === $lesson->id
            )
            : false;

        return view('components.learning.show', [
            'course' => $course,
            'enrolled' => $enrolled,
            'lesson' => $lesson,
            'lessons' => $lessons,
            'totalLessons' => $totalLessons,
            'completedIds' => $completedIds,
            'currentIndex' => $currentIndex,
            'completedCount' => $completedCount,
            'progressPercent' => $progressPercent,
            'isCourseCompleted' => $isCourseCompleted,
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-6 sm:py-8">
        {{-- COURSE CONTEXT BAR --}}
        <header class="tut-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center sm:px-6">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2 text-xs text-tut-muted">
                    <span class="tut-eyebrow">Learning Space</span>
                    @if ($course->category?->name)
                        <span class="text-tut-border-strong">·</span>
                        <span class="font-medium text-tut-ink-soft">{{ $course->category->name }}</span>
                    @endif
                </div>

                <h1 class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                    {{ $course->title }}
                </h1>

                <div class="mt-3">
                    <x-creator-attribution :course="$course" variant="card" />
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2.5">
                <a
                    href="{{ route('learning.ai', array_filter(['course' => $course->id, 'lesson' => $lesson?->id])) }}"
                    class="inline-flex items-center gap-2 rounded-tut-md bg-slate-950 px-4 py-2.5 text-xs font-semibold text-white shadow-tut-xs transition-colors hover:bg-slate-800"
                >
                    <svg class="h-4 w-4 text-tut-accent" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
                    </svg>
                    <span>Tanya TUT AI</span>
                </a>

                <a
                    href="{{ route('courses.show', ['course' => $course->id]) }}"
                    class="tut-btn-secondary py-2.5 text-xs"
                >
                    <span>Detail Kelas</span>
                </a>
            </div>
        </header>

        {{-- FLASH MESSAGE --}}
        @if (session('success'))
            <div class="mt-5 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (! $enrolled)
            {{-- ENROLLMENT GATE --}}
            <section class="tut-card mt-8 p-8 text-center sm:p-12">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-tut-primary-soft font-mono text-2xl font-bold text-tut-primary">
                    &lt;/&gt;
                </div>

                <h2 class="mt-5 text-2xl font-bold tracking-tight text-tut-ink">
                    Siap memulai pembelajaran?
                </h2>

                <p class="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-tut-muted">
                    Ikuti kelas ini untuk membuka seluruh materi pembelajaran, kuis evaluasi, dan menyimpan progres belajarmu secara otomatis.
                </p>

                @if ($lessons->isEmpty())
                    <p class="mt-5 text-sm font-semibold text-tut-danger">
                        Materi kelas belum tersedia. Silakan coba lagi setelah Admin menambahkan lesson.
                    </p>
                @else
                    <button
                        type="button"
                        wire:click="enroll"
                        wire:loading.attr="disabled"
                        class="tut-btn-primary mt-6 px-6 py-3"
                    >
                        <span wire:loading.remove wire:target="enroll">Ikuti Kelas dan Mulai Belajar &rarr;</span>
                        <span wire:loading wire:target="enroll">Memproses...</span>
                    </button>
                @endif
            </section>
        @elseif ($lesson)
            {{-- LEARNING WORKSPACE --}}
            <div class="mt-6 grid items-start gap-6 lg:grid-cols-12">

                {{-- SIDEBAR CURRICULUM --}}
                <aside class="tut-card overflow-hidden lg:sticky lg:top-20 lg:col-span-4 xl:col-span-3">
                    <div class="border-b border-tut-border bg-tut-surface-subtle/60 p-5">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-sm font-bold text-tut-ink">Daftar Materi</h2>

                            @if ($isCourseCompleted)
                                <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                    ✓ Completed
                                </span>
                            @else
                                <span class="tut-badge-primary text-[11px]">
                                    In Progress
                                </span>
                            @endif
                        </div>

                        <div class="mt-3 flex items-center justify-between text-xs">
                            <span class="text-tut-muted">{{ $completedCount }} dari {{ $totalLessons }} selesai</span>
                            <span class="font-mono font-semibold text-tut-primary">{{ $progressPercent }}%</span>
                        </div>

                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-tut-border/70">
                            <div
                                class="h-full rounded-full {{ $isCourseCompleted ? 'bg-tut-success' : 'bg-tut-primary' }} transition-all duration-300"
                                style="width: {{ $progressPercent }}%"
                            ></div>
                        </div>
                    </div>

                    <div class="max-h-[68vh] overflow-y-auto divide-y divide-tut-border">
                        @foreach ($course->chapters as $chapter)
                            <div wire:key="chapter-{{ $chapter->id }}">
                                <div class="bg-tut-background/80 px-4 py-2.5">
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-tut-muted">
                                        {{ $loop->iteration }}. {{ $chapter->title }}
                                    </h3>
                                </div>

                                <div class="divide-y divide-tut-border/60">
                                    @foreach ($chapter->lessons as $item)
                                        @php
                                            $isActiveLesson = $lesson->id === $item->id;
                                            $isDoneLesson = in_array($item->id, $completedIds, true);
                                        @endphp
                                        <button
                                            type="button"
                                            wire:key="lesson-nav-{{ $item->id }}"
                                            wire:click="selectLesson({{ $item->id }})"
                                            class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors {{ $isActiveLesson ? 'border-l-2 border-tut-primary bg-tut-primary-soft/75 text-tut-primary' : 'bg-tut-surface text-tut-ink-soft hover:bg-tut-surface-subtle/70 hover:text-tut-ink' }}"
                                        >
                                            @if ($isDoneLesson)
                                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-tut-success text-white">
                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                    </svg>
                                                </span>
                                            @else
                                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border {{ $isActiveLesson ? 'border-tut-primary bg-tut-surface' : 'border-tut-border-strong' }}">
                                                    @if ($isActiveLesson)
                                                        <span class="h-2 w-2 rounded-full bg-tut-primary"></span>
                                                    @endif
                                                </span>
                                            @endif

                                            <span class="text-xs leading-snug {{ $isActiveLesson ? 'font-semibold' : 'font-medium' }}">
                                                {{ $item->title }}
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </aside>

                {{-- MAIN LESSON VIEWER --}}
                <section class="min-w-0 lg:col-span-8 xl:col-span-9">
                    <article class="tut-card overflow-hidden">
                        {{-- CALM LESSON HEADER --}}
                        <div class="border-b border-tut-border bg-tut-surface px-6 py-6 sm:px-8">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <span class="tut-eyebrow">
                                    Lesson {{ $currentIndex !== false ? $currentIndex + 1 : '' }} dari {{ $lessons->count() }}
                                </span>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if (in_array($lesson->id, $completedIds, true))
                                        <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                            ✓ Selesai
                                        </span>
                                    @else
                                        <span class="tut-badge-neutral text-[11px]">
                                            Belum Selesai
                                        </span>
                                    @endif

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

                            <h2 class="mt-3 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                                {{ $lesson->title }}
                            </h2>
                        </div>

                        {{-- LESSON BODY --}}
                        <div class="space-y-8 p-6 sm:p-8">
                            {{-- B. YOUTUBE VIDEO --}}
                            @if ($lesson->video_url)
                                <div id="lesson-video-section">
                                    <div class="mb-3 flex items-center gap-2">
                                        <span class="h-1.5 w-1.5 rounded-full bg-tut-primary"></span>
                                        <h3 class="text-sm font-bold uppercase tracking-wider text-tut-muted">Video Pembelajaran</h3>
                                    </div>

                                    @php
                                        $videoHost = strtolower((string) parse_url($lesson->video_url, PHP_URL_HOST));
                                        $videoPath = parse_url($lesson->video_url, PHP_URL_PATH) ?? '';
                                        $videoQuery = [];
                                        parse_str(parse_url($lesson->video_url, PHP_URL_QUERY) ?? '', $videoQuery);

                                        $videoId = null;

                                        if (in_array($videoHost, ['youtu.be', 'www.youtu.be'], true)) {
                                            $segments = array_values(array_filter(explode('/', trim($videoPath, '/'))));
                                            $videoId = $segments[0] ?? null;
                                        } elseif (in_array($videoHost, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
                                            if (str_starts_with($videoPath, '/watch')) {
                                                $videoId = $videoQuery['v'] ?? null;
                                            } elseif (preg_match('~^/(embed|shorts|live)/([^/?#]+)~', $videoPath, $matches)) {
                                                $videoId = $matches[2];
                                            }
                                        }

                                        $isValidYoutubeId = is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1;
                                    @endphp

                                    @if ($isValidYoutubeId)
                                        <div class="aspect-video w-full overflow-hidden rounded-xl border border-tut-border bg-slate-950 shadow-tut-soft">
                                            <iframe
                                                src="https://www.youtube-nocookie.com/embed/{{ $videoId }}"
                                                title="Video pembelajaran {{ $lesson->title }}"
                                                class="h-full w-full"
                                                loading="lazy"
                                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                                allowfullscreen
                                                referrerpolicy="strict-origin-when-cross-origin">
                                            </iframe>
                                        </div>
                                    @else
                                        <div class="rounded-xl border border-amber-200 bg-tut-warning-soft p-4 text-sm text-tut-warning">
                                            Tautan video YouTube tidak valid sehingga video tidak dapat ditampilkan melalui pemutar embed.
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- A. TEXT CONTENT --}}
                            @if ($lesson->content)
                                <div id="lesson-text-section">
                                    <div class="mb-3 flex items-center gap-2">
                                        <span class="h-1.5 w-1.5 rounded-full bg-tut-primary"></span>
                                        <h3 class="text-sm font-bold uppercase tracking-wider text-tut-muted">Materi</h3>
                                    </div>

                                    <div class="max-w-none whitespace-pre-line break-words text-[15px] leading-8 text-tut-ink-soft">{{ $lesson->content }}</div>
                                </div>
                            @endif

                            {{-- C. LESSON IMAGE / INFOGRAPHIC --}}
                            @if ($lesson->image)
                                <div id="lesson-image-section">
                                    <div class="mb-3 flex items-center gap-2">
                                        <span class="h-1.5 w-1.5 rounded-full bg-tut-primary"></span>
                                        <h3 class="text-sm font-bold uppercase tracking-wider text-tut-muted">Gambar &amp; Infografis</h3>
                                    </div>

                                    @php
                                        $rawImage = trim((string) $lesson->image);
                                        $isExternalImage = str_starts_with($rawImage, 'http://') || str_starts_with($rawImage, 'https://');
                                        $normalizedStoragePath = ltrim((string) preg_replace('~^/?storage/~', '', $rawImage), '/');

                                        $imageUrl = $isExternalImage
                                            ? $rawImage
                                            : asset('storage/' . $normalizedStoragePath);

                                        $imageFileExists = $isExternalImage
                                            || ($normalizedStoragePath !== '' && file_exists(public_path('storage/' . $normalizedStoragePath)))
                                            || ($normalizedStoragePath !== '' && file_exists(storage_path('app/public/' . $normalizedStoragePath)));
                                    @endphp

                                    <figure class="overflow-hidden rounded-xl border border-tut-border bg-tut-background p-4">
                                        <img
                                            src="{{ $imageUrl }}"
                                            alt="Gambar materi {{ $lesson->title }}"
                                            loading="lazy"
                                            class="mx-auto max-h-[520px] w-full rounded-lg bg-white object-contain"
                                            onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden');"
                                        >

                                        <div class="{{ $imageFileExists ? 'hidden' : '' }} mt-3 rounded-lg border border-dashed border-tut-border-strong bg-tut-surface p-4 text-center text-xs text-tut-muted">
                                            File gambar atau infografis (<code class="font-mono text-tut-ink">{{ $normalizedStoragePath ?: $rawImage }}</code>) belum tersedia di penyimpanan lokal.
                                        </div>
                                    </figure>
                                </div>
                            @endif

                            {{-- D. CODE CONTENT --}}
                            @if ($lesson->code)
                                <div id="lesson-code-section">
                                    <div class="overflow-hidden rounded-xl border border-slate-800 bg-slate-950 shadow-tut-soft">
                                        <div class="flex items-center justify-between border-b border-slate-800 bg-slate-900/90 px-4 py-2.5">
                                            <div class="flex items-center gap-2">
                                                <span class="h-2.5 w-2.5 rounded-full bg-slate-600"></span>
                                                <span class="h-2.5 w-2.5 rounded-full bg-slate-600"></span>
                                                <span class="h-2.5 w-2.5 rounded-full bg-slate-600"></span>
                                                <span class="ml-1.5 font-mono text-xs font-medium text-slate-400">Contoh Kode</span>
                                            </div>

                                            <button
                                                type="button"
                                                onclick="navigator.clipboard.writeText(this.closest('#lesson-code-section').querySelector('code').innerText).then(() => { this.innerText = 'Tersalin ✓'; setTimeout(() => this.innerText = 'Salin Kode', 1500); }).catch(() => {})"
                                                class="rounded-md bg-white/10 px-2.5 py-1 font-mono text-[11px] font-medium text-tut-accent transition-colors hover:bg-white/20"
                                            >
                                                Salin Kode
                                            </button>
                                        </div>

                                        <pre class="overflow-x-auto p-5 font-mono text-sm leading-relaxed text-slate-100"><code>{{ $lesson->code }}</code></pre>
                                    </div>
                                </div>
                            @endif

                            {{-- FALLBACK JIKA SELURUH ASET KOSONG --}}
                            @if (! $lesson->content && ! $lesson->video_url && ! $lesson->image && ! $lesson->code)
                                <div class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-6 text-center text-sm text-tut-muted">
                                    Belum ada teks, video, gambar, atau contoh kode untuk lesson ini.
                                </div>
                            @endif

                            {{-- FOOTER NAVIGATION & COMPLETION BAR --}}
                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-tut-border pt-6">
                                @if ($currentIndex !== false && $currentIndex > 0)
                                    <button
                                        type="button"
                                        wire:click="selectLesson({{ $lessons[$currentIndex - 1]->id }})"
                                        class="tut-btn-secondary"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                                        </svg>
                                        <span>Sebelumnya</span>
                                    </button>
                                @else
                                    <div></div>
                                @endif

                                @if (in_array($lesson->id, $completedIds, true))
                                    <span class="inline-flex items-center gap-2 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-2.5 text-sm font-semibold text-tut-success">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                        </svg>
                                        <span>Materi Selesai</span>
                                    </span>
                                @else
                                    <button
                                        type="button"
                                        wire:click="markCompleted"
                                        wire:loading.attr="disabled"
                                        class="tut-btn-accent px-5"
                                    >
                                        <span wire:loading.remove wire:target="markCompleted">Tandai Selesai ✓</span>
                                        <span wire:loading wire:target="markCompleted">Menyimpan...</span>
                                    </button>
                                @endif

                                @if ($currentIndex !== false && $currentIndex < $lessons->count() - 1)
                                    <button
                                        type="button"
                                        wire:click="selectLesson({{ $lessons[$currentIndex + 1]->id }})"
                                        class="tut-btn-primary"
                                    >
                                        <span>Berikutnya</span>
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                        </svg>
                                    </button>
                                @else
                                    <div></div>
                                @endif
                            </div>
                        </div>
                    </article>
                </section>
            </div>

            {{-- QUIZ & EVALUASI --}}
            <section class="mt-12 border-t border-tut-border pt-10">
                <div>
                    <span class="tut-eyebrow">Test Your Knowledge</span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                        Quiz &amp; Evaluasi
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Uji pemahamanmu setelah mempelajari materi kelas ini.
                    </p>
                </div>

                @if ($course->quizzes->isEmpty())
                    <div class="mt-5 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-8 text-center">
                        <h3 class="text-base font-bold text-tut-ink">Belum Ada Quiz</h3>
                        <p class="mt-1 text-sm text-tut-muted">
                            Quiz evaluasi untuk kelas ini belum tersedia.
                        </p>
                    </div>
                @else
                    <div class="mt-6 grid gap-5 md:grid-cols-2">
                        @foreach ($course->quizzes as $quiz)
                            @php
                                $latestAttempt = $quiz->attempts->first();
                            @endphp
                            <article wire:key="course-quiz-{{ $quiz->id }}" class="tut-card flex flex-col justify-between p-6">
                                <div>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
                                            </svg>
                                        </div>

                                        <span class="tut-badge-primary font-mono text-[11px]">EVALUASI</span>
                                    </div>

                                    <h3 class="mt-4 text-lg font-bold text-tut-ink">
                                        {{ $quiz->title }}
                                    </h3>

                                    <p class="mt-1.5 text-sm leading-relaxed text-tut-muted">
                                        {{ $quiz->description ?: 'Uji pemahaman materi pembelajaran kelas ini.' }}
                                    </p>

                                    <div class="mt-5 grid grid-cols-2 gap-3">
                                        <div class="rounded-xl border border-tut-border bg-tut-background px-3.5 py-2.5">
                                            <p class="text-[11px] font-medium text-tut-muted">Pertanyaan</p>
                                            <p class="mt-0.5 font-mono text-sm font-bold text-tut-ink">{{ $quiz->questions_count }} Soal</p>
                                        </div>

                                        <div class="rounded-xl border border-tut-border bg-tut-background px-3.5 py-2.5">
                                            <p class="text-[11px] font-medium text-tut-muted">Nilai Kelulusan</p>
                                            <p class="mt-0.5 font-mono text-sm font-bold text-tut-ink">{{ number_format((float) $quiz->passing_score, 0) }}%</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-5 space-y-3 border-t border-tut-border pt-4">
                                    @if ($latestAttempt)
                                        @php
                                            $passedLatest = (float) $latestAttempt->score >= (float) $quiz->passing_score;
                                        @endphp
                                        <div class="flex items-center justify-between gap-3 rounded-xl border border-tut-border bg-tut-background px-4 py-3">
                                            <div>
                                                <p class="text-[11px] font-medium text-tut-muted">Percobaan Terakhir</p>
                                                <div class="mt-0.5 flex items-center gap-2">
                                                    <span class="font-mono text-lg font-bold text-tut-ink">
                                                        {{ number_format((float) $latestAttempt->score, 2) }}%
                                                    </span>
                                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $passedLatest ? 'bg-tut-success-soft text-tut-success' : 'bg-tut-danger-soft text-tut-danger' }}">
                                                        {{ $passedLatest ? 'LULUS' : 'BELUM LULUS' }}
                                                    </span>
                                                </div>
                                            </div>

                                            <a
                                                href="{{ route('learning.quiz-history', ['course' => $course->id, 'quiz' => $quiz->id]) }}"
                                                class="text-xs font-semibold text-tut-primary hover:underline"
                                            >
                                                Lihat Riwayat &rarr;
                                            </a>
                                        </div>
                                    @endif

                                    <a
                                        href="{{ route('learning.quiz', ['course' => $course->id, 'quiz' => $quiz->id]) }}"
                                        class="{{ $latestAttempt ? 'tut-btn-secondary' : 'tut-btn-primary' }} w-full"
                                    >
                                        <span>{{ $latestAttempt ? 'Ulangi Quiz' : 'Mulai Quiz' }}</span>
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                        </svg>
                                    </a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @else
            <section class="mt-8 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-10 text-center">
                <h2 class="text-lg font-bold text-tut-ink">Belum ada lesson</h2>
                <p class="mt-1 text-sm text-tut-muted">
                    Admin atau kreator perlu menambahkan materi ke kelas ini terlebih dahulu.
                </p>
            </section>
        @endif
    </main>
</div>