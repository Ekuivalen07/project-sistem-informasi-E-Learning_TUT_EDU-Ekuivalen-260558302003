<?php

use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Chapter;
use App\Models\Lesson;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new #[Layout('layouts.app')] #[Title('Kelola Materi | TUT.EDU')]
class extends Component {
    use WithFileUploads;

    #[Locked]
    public int $courseId;

    #[Locked]
    public ?int $editingChapterId = null;

    public string $chapterTitle = '';
    public string $chapterDescription = '';

    public ?int $selectedChapterId = null;
    public string $lessonTitle = '';
    public string $lessonContent = '';
    public string $videoUrl = '';
    public $lessonImage = null;
    #[Locked]
    public ?string $existingLessonImage = null;
    public bool $removeLessonImage = false;
    public string $lessonCode = '';
    #[Locked]
    public ?int $editingLessonId = null;
    #[Locked]
    public ?int $previewLessonId = null;

    public function mount(int $course): void
    {
        $this->courseId = $course;
        $this->ownedCourse();
    }

    private function ownedCourse(): Course
    {
        if (! Auth::check()) {
            abort(403);
        }

        $course = Course::findOrFail($this->courseId);

        if (Auth::user()->role !== 'admin' && (int) $course->creator_id !== (int) Auth::id()) {
            abort(403);
        }

        return $course;
    }

    private function editableCourse(): Course
    {
        $course = $this->ownedCourse();

        if (Auth::user()->role !== 'admin' && ! in_array($course->status, ['draft', 'rejected'], true)) {
            abort(403);
        }

        return $course;
    }


    public function moveChapterUp(int $chapterId): void
    {
        $this->reorderChapter($chapterId, 'up');
    }

    public function moveChapterDown(int $chapterId): void
    {
        $this->reorderChapter($chapterId, 'down');
    }

    private function reorderChapter(int $chapterId, string $direction): void
    {
        $course = $this->editableCourse();

        DB::transaction(function () use ($course, $chapterId, $direction) {
            $chapters = $course->chapters()
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            // Pastikan nilai order unik dan berurutan (1..N) sebelum penukaran
            $orders = $chapters->pluck('order');
            if ($orders->count() !== $orders->unique()->count()) {
                foreach ($chapters->values() as $index => $item) {
                    $normalizedOrder = $index + 1;
                    if ((int) $item->order !== $normalizedOrder) {
                        $item->update(['order' => $normalizedOrder]);
                        $item->order = $normalizedOrder;
                    }
                }
            }

            $currentIndex = $chapters->search(
                fn ($item) => $item->id === $chapterId
            );

            if ($currentIndex === false) {
                abort(404);
            }

            $targetIndex = $direction === 'up'
                ? $currentIndex - 1
                : $currentIndex + 1;

            if ($targetIndex < 0 || $targetIndex >= $chapters->count()) {
                return;
            }

            $chapter = $chapters[$currentIndex];
            $targetChapter = $chapters[$targetIndex];

            $temporaryOrder = ((int) $chapters->max('order')) + 1;

            $currentOrder = $chapter->order;
            $targetOrder = $targetChapter->order;

            $chapter->update(['order' => $temporaryOrder]);
            $targetChapter->update(['order' => $currentOrder]);
            $chapter->update(['order' => $targetOrder]);
        });
    }


    public function editChapter(int $chapterId): void
    {
        $course = $this->editableCourse();

        $chapter = $course->chapters()->findOrFail($chapterId);

        $this->editingChapterId = $chapter->id;
        $this->chapterTitle = $chapter->title;
        $this->chapterDescription = $chapter->description ?? '';

        $this->resetValidation();
    }

    public function cancelChapterEdit(): void
    {
        $this->editingChapterId = null;
        $this->chapterTitle = '';
        $this->chapterDescription = '';

        $this->resetValidation();
    }

    public function saveChapter(): void
    {
        $course = $this->editableCourse();

        $this->chapterTitle = trim($this->chapterTitle);
        $this->chapterDescription = trim($this->chapterDescription);

        $validated = $this->validate([
            'chapterTitle' => ['required', 'string', 'max:255'],
            'chapterDescription' => ['nullable', 'string', 'max:1000'],
        ]);

        $data = [
            'title' => $validated['chapterTitle'],
            'description' => $validated['chapterDescription'] ?: null,
        ];

        if ($this->editingChapterId !== null) {
            $chapter = $course->chapters()
                ->findOrFail($this->editingChapterId);

            $chapter->update($data);

            $message = 'Chapter berhasil diperbarui.';
        } else {
            $nextOrder = ((int) $course->chapters()->max('order')) + 1;

            $course->chapters()->create([
                ...$data,
                'order' => $nextOrder,
            ]);

            $message = 'Chapter berhasil ditambahkan.';
        }

        $this->cancelChapterEdit();

        session()->flash('success', $message);
    }

    public function editLesson(int $lessonId): void
    {
        $course = $this->editableCourse();

        $lesson = Lesson::whereIn(
            'chapter_id',
            $course->chapters()->select('id')
        )->findOrFail($lessonId);

        $this->editingLessonId = $lesson->id;
        $this->selectedChapterId = $lesson->chapter_id;
        $this->lessonTitle = $lesson->title;
        $this->lessonContent = $lesson->content ?? '';
        $this->videoUrl = $lesson->video_url ?? '';
        $this->lessonImage = null;
        $this->existingLessonImage = $lesson->image;
        $this->removeLessonImage = false;
        $this->lessonCode = $lesson->code ?? '';

        $this->resetValidation();
    }

    public function previewLesson(int $lessonId): void
    {
        $course = $this->ownedCourse();

        $lesson = Lesson::whereIn(
            'chapter_id',
            $course->chapters()->select('id')
        )->findOrFail($lessonId);

        $this->previewLessonId = $lesson->id;
    }

    public function cancelEdit(): void
    {
        $this->editingLessonId = null;
        $this->lessonTitle = '';
        $this->lessonContent = '';
        $this->videoUrl = '';
        $this->lessonImage = null;
        $this->existingLessonImage = null;
        $this->removeLessonImage = false;
        $this->lessonCode = '';
        $this->resetValidation();
    }

    private function deleteLessonImageIfUnused(?string $imagePath): void
    {
        if (! $imagePath) {
            return;
        }

        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return;
        }

        if (Lesson::where('image', $imagePath)->exists()) {
            return;
        }

        $normalized = ltrim((string) preg_replace('~^/?storage/~', '', trim($imagePath)), '/');

        if ($normalized !== '') {
            Storage::disk('public')->delete($normalized);
        }
    }

    public function saveLesson(): void
    {
        $course = $this->editableCourse();

        $validated = $this->validate([
            'selectedChapterId' => 'required|integer',
            'lessonTitle' => 'required|string|max:200',
            'lessonContent' => 'nullable|string',
            'videoUrl' => [
                'nullable',
                'url',
                'regex:/^https?:\/\/(www\.)?(youtube\.com|youtu\.be)\//i',
            ],
            'lessonImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'lessonCode' => 'nullable|string',
        ], [
            'selectedChapterId.required' => 'Pilih chapter terlebih dahulu.',
            'videoUrl.regex' => 'Gunakan tautan video YouTube yang valid.',
            'lessonImage.image' => 'File harus berupa gambar yang valid.',
            'lessonImage.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
            'lessonImage.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        $chapter = $course->chapters()
            ->whereKey($validated['selectedChapterId'])
            ->firstOrFail();

        $lesson = null;
        $oldImagePath = null;

        if ($this->editingLessonId !== null) {
            $lesson = Lesson::whereIn(
                'chapter_id',
                $course->chapters()->select('id')
            )->findOrFail($this->editingLessonId);

            $oldImagePath = $lesson->image;
        }

        $newImagePath = null;

        if ($this->lessonImage) {
            $newImagePath = $this->lessonImage->store('lesson-images', 'public');
        }

        if ($newImagePath !== null) {
            $finalImagePath = $newImagePath;
        } elseif ($this->removeLessonImage) {
            $finalImagePath = null;
        } else {
            $finalImagePath = $oldImagePath;
        }

        $data = [
            'title' => $validated['lessonTitle'],
            'content' => $validated['lessonContent'] ?: null,
            'video_url' => $validated['videoUrl'] ?: null,
            'image' => $finalImagePath,
            'code' => $validated['lessonCode'] ?: null,
        ];

        try {
            if ($lesson !== null) {
                $lesson->update([
                    ...$data,
                    'chapter_id' => $chapter->id,
                ]);

                $message = 'Lesson berhasil diperbarui.';
            } else {
                $nextOrder = ((int) $chapter->lessons()->max('order')) + 1;

                $chapter->lessons()->create([
                    ...$data,
                    'order' => $nextOrder,
                ]);

                $message = 'Lesson berhasil ditambahkan.';
            }
        } catch (\Throwable $e) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $e;
        }

        if ($oldImagePath !== null && $oldImagePath !== $finalImagePath) {
            $this->deleteLessonImageIfUnused($oldImagePath);
        }

        $this->cancelEdit();

        session()->flash('success', $message);
    }

    public function moveLessonUp(int $lessonId): void
    {
        $this->reorderLesson($lessonId, 'up');
    }

    public function moveLessonDown(int $lessonId): void
    {
        $this->reorderLesson($lessonId, 'down');
    }

    private function reorderLesson(int $lessonId, string $direction): void
    {
        $course = $this->editableCourse();

        DB::transaction(function () use ($course, $lessonId, $direction) {
            $lesson = Lesson::whereIn(
                'chapter_id',
                $course->chapters()->select('id')
            )->lockForUpdate()->findOrFail($lessonId);

            $lessons = Lesson::where('chapter_id', $lesson->chapter_id)
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $currentIndex = $lessons->search(
                fn ($item) => $item->id === $lesson->id
            );

            $targetIndex = $direction === 'up'
                ? $currentIndex - 1
                : $currentIndex + 1;

            // Tidak melakukan apa pun jika sudah di batas atas atau bawah.
            if ($targetIndex < 0 || $targetIndex >= $lessons->count()) {
                return;
            }

            $targetLesson = $lessons[$targetIndex];

            $temporaryOrder = ((int) $lessons->max('order')) + 1;
            $currentOrder = $lesson->order;
            $targetOrder = $targetLesson->order;

            // Tukar urutan dengan aman.
            $lesson->update(['order' => $temporaryOrder]);
            $targetLesson->update(['order' => $currentOrder]);
            $lesson->update(['order' => $targetOrder]);
        });
    }

    public function deleteLesson(int $lessonId): void
    {
        $course = $this->editableCourse();

        $lesson = Lesson::whereIn(
            'chapter_id',
            $course->chapters()->select('id')
        )->findOrFail($lessonId);

        $imagePath = $lesson->image;

        DB::transaction(function () use ($lesson) {
            // Hapus progres belajar yang merujuk ke lesson ini.
            DB::table('progress')
                ->where('lesson_id', $lesson->id)
                ->delete();

            $lesson->delete();
        });

        $this->deleteLessonImageIfUnused($imagePath);

        if ($this->editingLessonId === $lessonId) {
            $this->cancelEdit();
        }

        if ($this->previewLessonId === $lessonId) {
            $this->previewLessonId = null;
        }

        session()->flash('success', 'Lesson berhasil dihapus.');
    }

    public function deleteChapter(int $chapterId): void
    {
        $course = $this->editableCourse();

        $chapter = $course->chapters()
            ->whereKey($chapterId)
            ->firstOrFail();

        $deletedLessonIds = [];
        $deletedImagePaths = [];

        DB::transaction(function () use ($course, $chapter, &$deletedLessonIds, &$deletedImagePaths) {
            $lessonIds = $chapter->lessons()->pluck('id');
            $deletedLessonIds = $lessonIds->all();
            $deletedImagePaths = $chapter->lessons()
                ->whereNotNull('image')
                ->pluck('image')
                ->all();

            DB::table('progress')
                ->whereIn('lesson_id', $lessonIds)
                ->delete();

            $chapter->lessons()->delete();
            $chapter->delete();

            $remainingChapters = $course->chapters()
                ->orderBy('order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($remainingChapters->values() as $index => $remaining) {
                $expectedOrder = $index + 1;
                if ((int) $remaining->order !== $expectedOrder) {
                    $remaining->update(['order' => $expectedOrder]);
                }
            }
        });

        foreach ($deletedImagePaths as $imagePath) {
            $this->deleteLessonImageIfUnused($imagePath);
        }

        if ($this->selectedChapterId === $chapterId) {
            $this->selectedChapterId = null;
        }

        if ($this->editingChapterId === $chapterId) {
            $this->cancelChapterEdit();
        }

        if ($this->editingLessonId !== null && in_array($this->editingLessonId, $deletedLessonIds, true)) {
            $this->cancelEdit();
        }

        if ($this->previewLessonId !== null && in_array($this->previewLessonId, $deletedLessonIds, true)) {
            $this->previewLessonId = null;
        }

        session()->flash('success', 'Chapter beserta lesson-nya berhasil dihapus.');
    }

    private function checkCourseReadiness(Course $course): array
    {
        return $course->readinessCheck();
    }

    public function submitForReview(): void
    {
        $course = $this->ownedCourse();

        // Hanya Creator pemilik kelas community yang boleh mengajukan kelas.
        abort_unless(Auth::check() && (int) $course->creator_id === (int) Auth::id(), 403);

        if ($course->course_type !== 'community') {
            session()->flash(
                'error',
                'Hanya kelas community yang dapat diajukan melalui Submission Engine.'
            );

            return;
        }

        // Hanya kelas draft atau rejected yang boleh diajukan.
        if (! in_array($course->status, ['draft', 'rejected'], true)) {
            session()->flash(
                'error',
                'Kelas ini tidak dapat diajukan dalam status sekarang.'
            );

            return;
        }

        $course->load([
            'category',
            'chapters.lessons',
        ]);

        $readiness = $this->checkCourseReadiness($course);

        if (! $readiness['isReady']) {
            session()->flash(
                'error',
                'Kelas belum lengkap: ' . implode(', ', $readiness['missing']) . '.'
            );

            return;
        }

        $submitted = DB::transaction(function () use ($course): bool {
            $lockedCourse = Course::whereKey($course->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedCourse->status, ['draft', 'rejected'], true)) {
                return false;
            }

            $hasPendingSubmission = CourseSubmission::where('course_id', $lockedCourse->id)
                ->where('status', 'pending')
                ->exists();

            if (! $hasPendingSubmission) {
                CourseSubmission::create([
                    'course_id' => $lockedCourse->id,
                    'status' => 'pending',
                ]);
            }

            $lockedCourse->update([
                'status' => 'pending',
                'rejection_reason' => null,
            ]);

            return true;
        });

        if (! $submitted) {
            session()->flash(
                'error',
                'Kelas ini tidak dapat diajukan dalam status sekarang.'
            );

            return;
        }

        session()->flash(
            'success',
            'Kelas berhasil diajukan! Silakan tunggu proses review admin.'
        );

        $this->redirectRoute('courses.my-classes', navigate: true);
    }

    public function render()
    {
        $course = $this->ownedCourse();

        $course->load([
            'category',
            'chapters' => fn ($query) => $query->orderBy('order')->orderBy('id'),
            'chapters.lessons' => fn ($query) => $query->orderBy('order')->orderBy('id'),
            'submissions' => fn ($query) => $query->with('reviewer:id,name')->latest('id'),
        ]);

        $readiness = $this->checkCourseReadiness($course);
        $canEditCurriculum = Auth::user()?->role === 'admin'
            || in_array($course->status, ['draft', 'rejected'], true);

        $previewLesson = null;

        if ($this->previewLessonId !== null) {
            $previewLesson = Lesson::whereIn(
                'chapter_id',
                $course->chapters()->select('id')
            )->findOrFail($this->previewLessonId);
        }

        return view('components.courses.curriculum', [
            'course' => $course,
            'previewLesson' => $previewLesson,
            'readiness' => $readiness,
            'canEditCurriculum' => $canEditCurriculum,
        ]);
    }

};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    @php
        $statusBadgeClass = match ($course->status) {
            'published' => 'bg-tut-success-soft text-tut-success',
            'pending' => 'bg-tut-warning-soft text-tut-warning',
            'rejected' => 'bg-tut-danger-soft text-tut-danger',
            'draft' => 'bg-tut-primary-soft text-tut-primary',
            'archived' => 'bg-slate-800 text-white',
            default => 'bg-tut-surface-subtle text-tut-ink-soft',
        };
    @endphp

    <main class="tut-container py-6 sm:py-8">
        {{-- TOP NAVIGATION & STUDIO TABS --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            @if ($course->course_type === 'official' && auth()->user()?->role === 'admin')
                <a href="{{ route('admin.official-classes.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>Kembali ke Official Class Studio</span>
                </a>
            @else
                <a href="{{ route('courses.my-classes') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>Kembali ke My Classes</span>
                </a>
            @endif

            <div class="inline-flex items-center rounded-xl border border-tut-border bg-tut-surface p-1 shadow-tut-xs">
                <a href="{{ route('courses.curriculum', ['course' => $course->id]) }}"
                   class="rounded-lg bg-tut-primary px-4 py-1.5 text-xs font-semibold text-white shadow-tut-xs">
                    Kelola Materi
                </a>

                <a href="{{ route('courses.quizzes', ['course' => $course->id]) }}"
                   class="rounded-lg px-4 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink">
                    Kelola Kuis
                </a>
            </div>
        </div>

        {{-- COURSE BUILDER HEADER --}}
        <header class="tut-card mb-6 p-6 sm:p-7">
            <div class="flex flex-col justify-between gap-5 lg:flex-row lg:items-start">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="tut-eyebrow">Course Builder</span>
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase {{ $statusBadgeClass }}">
                            {{ $course->status }}
                        </span>
                    </div>

                    <h1 class="mt-2 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                        {{ $course->title }}
                    </h1>

                    <p class="mt-1.5 text-sm text-tut-muted">
                        {{ $course->category?->name ?? 'Tanpa kategori' }}
                        · {{ ucfirst($course->level) }}
                        · {{ $course->chapters->count() }} Chapter
                    </p>
                </div>

                <div class="shrink-0">
                    <a
                        href="{{ route('courses.show', ['course' => $course->id]) }}"
                        target="_blank"
                        class="tut-btn-secondary py-2.5 text-xs"
                    >
                        <span>Preview Kelas</span>
                        <svg class="h-3.5 w-3.5 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                        </svg>
                    </a>
                </div>
            </div>

            {{-- STATUS FEEDBACK --}}
            @if ($course->status === 'pending')
                <div class="mt-5 rounded-xl border border-amber-200 bg-tut-warning-soft/70 px-4 py-3 text-xs text-tut-ink-soft">
                    <strong class="font-semibold text-tut-warning">Menunggu Review Admin:</strong>
                    Kelas sedang dalam antrean peninjauan dan belum tersedia di katalog publik.
                </div>
            @elseif ($course->status === 'rejected')
                @php
                    $latestCurriculumSubmission = $course->submissions->first();
                    $curriculumFeedback = $latestCurriculumSubmission?->feedback ?: $course->rejection_reason;
                @endphp
                <div class="mt-5 rounded-xl border border-red-200 bg-tut-danger-soft/60 p-4 text-xs">
                    <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-danger">
                        Kelas Membutuhkan Revisi
                    </p>
                    <p class="mt-1.5 font-semibold text-tut-ink">
                        Alasan Penolakan &amp; Feedback Admin:
                    </p>
                    <p class="mt-1 whitespace-pre-line leading-relaxed text-tut-ink-soft">
                        {{ $curriculumFeedback ?: 'Admin belum memberikan alasan penolakan.' }}
                    </p>
                    @if ($latestCurriculumSubmission?->reviewer || $latestCurriculumSubmission?->reviewed_at)
                        <p class="mt-2 text-tut-muted">
                            @if ($latestCurriculumSubmission->reviewer)
                                Reviewer: <strong class="text-tut-ink">{{ $latestCurriculumSubmission->reviewer->name }}</strong>
                            @endif
                            @if ($latestCurriculumSubmission->reviewed_at)
                                {{ $latestCurriculumSubmission->reviewer ? ' · ' : '' }}Direview: {{ $latestCurriculumSubmission->reviewed_at->format('d M Y, H:i') }}
                            @endif
                        </p>
                    @endif
                    <p class="mt-2 font-medium text-tut-ink-soft">
                        Perbaiki materi, chapter, atau kuis di bawah ini, lalu klik "Ajukan ke Admin" setelah seluruh persyaratan terpenuhi.
                    </p>
                </div>
            @endif

            {{-- SUBMISSION HISTORY --}}
            @if ($course->submissions->isNotEmpty())
                <div class="mt-5 rounded-xl border border-tut-border bg-tut-background p-4">
                    <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                        Riwayat Pengajuan ({{ $course->submissions->count() }})
                    </p>
                    <div class="mt-2.5 space-y-2">
                        @foreach ($course->submissions as $submission)
                            <div wire:key="curriculum-submission-{{ $submission->id }}" class="rounded-lg border border-tut-border bg-tut-surface p-3 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-semibold uppercase text-tut-ink">Status: {{ $submission->status }}</span>
                                    <span class="text-tut-muted">
                                        Diajukan: {{ $submission->created_at?->format('d M Y, H:i') ?? '-' }}
                                    </span>
                                </div>
                                @if ($submission->reviewer || $submission->reviewed_at)
                                    <p class="mt-1 text-tut-muted">
                                        @if ($submission->reviewer)
                                            Reviewer: <strong class="text-tut-ink">{{ $submission->reviewer->name }}</strong>
                                        @endif
                                        @if ($submission->reviewed_at)
                                            {{ $submission->reviewer ? ' · ' : '' }}Direview: {{ $submission->reviewed_at->format('d M Y, H:i') }}
                                        @endif
                                    </p>
                                @endif
                                @if ($submission->feedback)
                                    <p class="mt-1.5 whitespace-pre-line border-l-2 border-tut-primary pl-2.5 text-tut-ink-soft">
                                        Feedback: {{ $submission->feedback }}
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </header>

        {{-- FLASH MESSAGES --}}
        @if (session('success'))
            <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-sm font-medium text-tut-danger">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        {{-- COURSE READINESS VALIDATION --}}
        <section class="tut-card mb-8 p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="tut-eyebrow">Course Validation</span>
                    <h2 class="mt-1 text-xl font-bold tracking-tight text-tut-ink">
                        Pemeriksaan Kesiapan Kelas
                    </h2>
                    <p class="mt-1 text-xs text-tut-muted">
                        Lengkapi seluruh persyaratan berikut sebelum mengajukan kelas kepada admin.
                    </p>
                </div>

                @if ($readiness['isReady'])
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-success-soft px-3.5 py-1.5 text-xs font-semibold text-tut-success">
                        ✓ Siap Diajukan
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-warning-soft px-3.5 py-1.5 text-xs font-semibold text-tut-warning">
                        Belum Lengkap
                    </span>
                @endif
            </div>

            <div class="mt-5 grid gap-2.5 sm:grid-cols-2">
                @foreach ($readiness['checks'] as $label => $passed)
                    <div class="flex items-center justify-between gap-3 rounded-xl border {{ $passed ? 'border-emerald-200 bg-tut-success-soft/40' : 'border-tut-border bg-tut-background' }} px-4 py-3 text-xs">
                        <span class="font-semibold text-tut-ink">{{ $label }}</span>

                        @if ($passed)
                            <span class="shrink-0 font-semibold text-tut-success">✓ Lolos</span>
                        @else
                            <span class="shrink-0 font-semibold text-tut-danger">✕ Perlu diperbaiki</span>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="mt-5 flex flex-col justify-between gap-4 border-t border-tut-border pt-5 sm:flex-row sm:items-center">
                @if (! $readiness['isReady'])
                    <p class="text-xs text-tut-muted">
                        Masih ada persyaratan yang belum terpenuhi. Lengkapi materi kelas terlebih dahulu.
                    </p>
                @else
                    <p class="text-xs font-medium text-tut-success">
                        Semua persyaratan terpenuhi. Kelasmu siap diajukan kepada admin.
                    </p>
                @endif

                @if (
                    $readiness['isReady']
                    && $course->course_type === 'community'
                    && (int) $course->creator_id === (int) auth()->id()
                    && in_array($course->status, ['draft', 'rejected'], true)
                )
                    <button
                        type="button"
                        wire:click="submitForReview"
                        wire:confirm="Apakah kamu yakin ingin mengajukan kelas ini kepada admin?"
                        wire:loading.attr="disabled"
                        wire:target="submitForReview"
                        class="tut-btn-primary shrink-0 px-6 py-2.5"
                    >
                        <span wire:loading.remove wire:target="submitForReview">Ajukan ke Admin &rarr;</span>
                        <span wire:loading wire:target="submitForReview">Mengirim Pengajuan...</span>
                    </button>
                @elseif ($course->status === 'pending')
                    <span class="rounded-full bg-tut-warning-soft px-3.5 py-1.5 text-xs font-semibold text-tut-warning">
                        Sedang menunggu review admin
                    </span>
                @elseif ($course->status === 'published')
                    <span class="rounded-full bg-tut-success-soft px-3.5 py-1.5 text-xs font-semibold text-tut-success">
                        Kelas sudah dipublikasikan
                    </span>
                @endif
            </div>
        </section>

        {{-- BUILDER FORMS (CHAPTER + LESSON) --}}
        @if ($canEditCurriculum)
            <div class="grid items-start gap-6 lg:grid-cols-12">
                {{-- 1. CHAPTER FORM --}}
                <section class="tut-card p-6 lg:col-span-5">
                    <div class="flex items-center justify-between gap-2 border-b border-tut-border pb-4">
                        <div>
                            <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Langkah 1</span>
                            <h2 class="mt-0.5 text-lg font-bold text-tut-ink">
                                {{ $editingChapterId ? 'Edit Chapter' : 'Tambah Chapter' }}
                            </h2>
                        </div>
                        @if ($editingChapterId)
                            <span class="tut-badge-accent text-[10px]">Mode Edit</span>
                        @endif
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-tut-muted">
                        Chapter adalah bab atau bagian utama untuk mengelompokkan lesson di kelasmu.
                    </p>

                    <form wire:submit="saveChapter" class="mt-5 space-y-4">
                        <div>
                            <label class="tut-label">Judul Chapter *</label>
                            <input
                                wire:model="chapterTitle"
                                type="text"
                                placeholder="Contoh: Pengenalan HTML"
                                class="tut-input"
                            >
                            @error('chapterTitle')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="tut-label">Deskripsi</label>
                            <textarea
                                wire:model="chapterDescription"
                                rows="3"
                                placeholder="Ringkasan materi dalam bab ini..."
                                class="tut-input resize-y"
                            ></textarea>
                            @error('chapterDescription')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-2 pt-1">
                            <button type="submit" class="tut-btn-primary w-full">
                                {{ $editingChapterId ? 'Simpan Perubahan Chapter' : '+ Tambah Chapter' }}
                            </button>

                            @if ($editingChapterId)
                                <button type="button" wire:click="cancelChapterEdit" class="tut-btn-secondary w-full">
                                    Batal Edit
                                </button>
                            @endif
                        </div>
                    </form>
                </section>

                {{-- 2. LESSON FORM --}}
                <section class="tut-card p-6 lg:col-span-7">
                    <div class="flex items-center justify-between gap-2 border-b border-tut-border pb-4">
                        <div>
                            <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Langkah 2</span>
                            <h2 class="mt-0.5 text-lg font-bold text-tut-ink">
                                {{ $editingLessonId ? 'Edit Lesson' : 'Tambah Lesson' }}
                            </h2>
                        </div>
                        @if ($editingLessonId)
                            <span class="tut-badge-accent text-[10px]">Mode Edit</span>
                        @endif
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-tut-muted">
                        Isi lesson dengan teks materi, tautan video YouTube, gambar/infografis, atau contoh kode program.
                    </p>

                    @if ($course->chapters->isEmpty())
                        <div class="mt-5 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-6 text-center text-xs text-tut-muted">
                            Tambahkan minimal satu chapter di panel kiri terlebih dahulu sebelum membuat lesson.
                        </div>
                    @else
                        <form wire:submit="saveLesson" class="mt-5 space-y-4">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="tut-label">Pilih Chapter *</label>
                                    <select wire:model="selectedChapterId" class="tut-input">
                                        <option value="">Pilih chapter</option>
                                        @foreach ($course->chapters as $chapter)
                                            <option value="{{ $chapter->id }}">{{ $chapter->title }}</option>
                                        @endforeach
                                    </select>
                                    @error('selectedChapterId')
                                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="tut-label">Judul Lesson *</label>
                                    <input
                                        wire:model="lessonTitle"
                                        type="text"
                                        placeholder="Contoh: Struktur Dasar HTML"
                                        class="tut-input"
                                    >
                                    @error('lessonTitle')
                                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div>
                                <label class="tut-label">Materi Teks</label>
                                <textarea
                                    wire:model="lessonContent"
                                    rows="5"
                                    placeholder="Tulis penjelasan materi secara jelas dan terstruktur di sini..."
                                    class="tut-input resize-y leading-relaxed"
                                ></textarea>
                                @error('lessonContent')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="tut-label">URL Video YouTube</label>
                                <input
                                    wire:model="videoUrl"
                                    type="url"
                                    placeholder="https://www.youtube.com/watch?v=..."
                                    class="tut-input"
                                >
                                @error('videoUrl')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label class="tut-label">Gambar / Infografis (JPG, PNG, WEBP maks. 2 MB)</label>
                                <input
                                    wire:model="lessonImage"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    class="tut-input file:mr-3 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-tut-primary hover:file:bg-tut-primary/15"
                                >

                                <div wire:loading wire:target="lessonImage" class="mt-2 text-xs font-semibold text-tut-primary">
                                    Mengunggah preview gambar...
                                </div>

                                @error('lessonImage')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror

                                @if ($lessonImage && ! $errors->has('lessonImage') && method_exists($lessonImage, 'temporaryUrl') && str_starts_with((string) ($lessonImage->getMimeType() ?? ''), 'image/'))
                                    <div class="mt-3 rounded-xl border border-tut-primary/30 bg-tut-background p-3">
                                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Preview Gambar Baru</p>
                                        <img
                                            src="{{ $lessonImage->temporaryUrl() }}"
                                            alt="Preview gambar baru"
                                            class="max-h-52 w-full rounded-lg bg-white object-contain"
                                        >
                                    </div>
                                @elseif ($existingLessonImage && ! $removeLessonImage)
                                    @php
                                        $rawExistingImage = trim((string) $existingLessonImage);
                                        $isExternalExisting = str_starts_with($rawExistingImage, 'http://') || str_starts_with($rawExistingImage, 'https://');
                                        $normalizedExistingPath = ltrim((string) preg_replace('~^/?storage/~', '', $rawExistingImage), '/');
                                        $existingImageUrl = $isExternalExisting ? $rawExistingImage : asset('storage/' . $normalizedExistingPath);
                                    @endphp
                                    <div class="mt-3 rounded-xl border border-tut-border bg-tut-background p-3">
                                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-tut-muted">Gambar Saat Ini</p>
                                        <img
                                            src="{{ $existingImageUrl }}"
                                            alt="Gambar lesson saat ini"
                                            class="max-h-52 w-full rounded-lg bg-white object-contain"
                                        >
                                    </div>
                                @endif

                                @if ($existingLessonImage)
                                    <label class="mt-3 inline-flex cursor-pointer items-center gap-2 rounded-lg border border-red-200 bg-tut-danger-soft/60 px-3 py-2 text-xs font-medium text-tut-danger">
                                        <input type="checkbox" wire:model.live="removeLessonImage" class="h-4 w-4 rounded accent-tut-danger">
                                        <span>Hapus gambar saat ini saat menyimpan</span>
                                    </label>
                                @endif
                            </div>

                            <div>
                                <label class="tut-label">Kode Program</label>
                                <textarea
                                    wire:model="lessonCode"
                                    rows="5"
                                    placeholder="Tulis contoh kode program..."
                                    class="tut-input resize-y font-mono text-xs leading-relaxed"
                                ></textarea>
                                @error('lessonCode')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="flex flex-wrap gap-3 pt-1">
                                <button type="submit" class="tut-btn-primary flex-1">
                                    {{ $editingLessonId ? 'Simpan Perubahan Lesson' : '+ Tambah Lesson' }}
                                </button>

                                @if ($editingLessonId)
                                    <button type="button" wire:click="cancelEdit" class="tut-btn-secondary">
                                        Batal Edit
                                    </button>
                                @endif
                            </div>
                        </form>
                    @endif
                </section>
            </div>
        @else
            <div class="mb-8 rounded-tut-card border border-amber-200 bg-tut-warning-soft/70 p-5">
                <p class="text-sm font-bold text-tut-warning">Materi Terkunci</p>
                <p class="mt-1 text-xs text-tut-ink-soft">
                    Kurikulum hanya dapat diubah saat status kelas masih <strong>draft</strong> atau <strong>rejected</strong>.
                </p>
            </div>
        @endif

        {{-- CURRICULUM STRUCTURE --}}
        <section class="mt-10">
            <div class="mb-5 flex items-center justify-between gap-3">
                <div>
                    <span class="tut-eyebrow">Curriculum Outline</span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">Struktur Materi Kelas</h2>
                </div>
                <span class="font-mono text-xs text-tut-muted">{{ $course->chapters->count() }} Chapter</span>
            </div>

            <div class="space-y-5">
                @forelse ($course->chapters as $chapter)
                    <article wire:key="chapter-{{ $chapter->id }}" class="tut-card overflow-hidden">
                        <div class="flex flex-col justify-between gap-4 border-b border-tut-border bg-tut-surface-subtle/60 px-5 py-4 sm:flex-row sm:items-start">
                            <div class="min-w-0 flex-1">
                                <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[11px] font-semibold text-tut-primary">
                                    Chapter {{ $loop->iteration }}
                                </span>
                                <h3 class="mt-2 text-lg font-bold text-tut-ink">
                                    {{ $chapter->title }}
                                </h3>
                                @if ($chapter->description)
                                    <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                        {{ $chapter->description }}
                                    </p>
                                @endif
                            </div>

                            @if ($canEditCurriculum)
                                <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="moveChapterUp({{ $chapter->id }})"
                                        @disabled($loop->first)
                                        class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                        title="Pindah ke atas"
                                    >
                                        ↑
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="moveChapterDown({{ $chapter->id }})"
                                        @disabled($loop->last)
                                        class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                        title="Pindah ke bawah"
                                    >
                                        ↓
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="editChapter({{ $chapter->id }})"
                                        class="tut-btn-secondary px-3 py-1.5 text-xs"
                                    >
                                        Edit Chapter
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="deleteChapter({{ $chapter->id }})"
                                        wire:confirm="Hapus chapter ini beserta semua lesson di dalamnya?"
                                        class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            @endif
                        </div>

                        <div class="divide-y divide-tut-border">
                            @forelse ($chapter->lessons as $lesson)
                                <div wire:key="lesson-{{ $lesson->id }}" class="flex flex-col justify-between gap-4 px-5 py-4 transition-colors hover:bg-tut-background/60 sm:flex-row sm:items-center">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2.5">
                                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-tut-surface-subtle font-mono text-xs font-semibold text-tut-ink-soft">
                                                {{ $loop->iteration }}
                                            </span>
                                            <h4 class="truncate text-sm font-semibold text-tut-ink">
                                                {{ $lesson->title }}
                                            </h4>
                                        </div>

                                        <div class="mt-2 ml-9 flex flex-wrap gap-1.5">
                                            @if ($lesson->content)
                                                <span class="rounded-md border border-tut-border bg-tut-surface-subtle px-2 py-0.5 text-[10px] font-semibold uppercase text-tut-ink-soft">Teks</span>
                                            @endif
                                            @if ($lesson->video_url)
                                                <span class="rounded-md bg-tut-accent-soft px-2 py-0.5 text-[10px] font-semibold uppercase text-tut-ink ring-1 ring-inset ring-tut-ink/10">Video</span>
                                            @endif
                                            @if ($lesson->image)
                                                <span class="rounded-md border border-tut-border bg-tut-surface px-2 py-0.5 text-[10px] font-semibold uppercase text-tut-muted">Gambar</span>
                                            @endif
                                            @if ($lesson->code)
                                                <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[10px] font-semibold uppercase text-tut-primary">Kode</span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                        @if ($canEditCurriculum)
                                            <button
                                                type="button"
                                                wire:click="moveLessonUp({{ $lesson->id }})"
                                                @disabled($loop->first)
                                                class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                                title="Pindah ke atas"
                                            >
                                                ↑
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="moveLessonDown({{ $lesson->id }})"
                                                @disabled($loop->last)
                                                class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                                title="Pindah ke bawah"
                                            >
                                                ↓
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="editLesson({{ $lesson->id }})"
                                                class="tut-btn-secondary px-3 py-1.5 text-xs"
                                            >
                                                Edit
                                            </button>
                                        @endif

                                        <button
                                            type="button"
                                            wire:click="previewLesson({{ $lesson->id }})"
                                            class="inline-flex items-center justify-center rounded-tut-md bg-tut-primary-soft px-3 py-1.5 text-xs font-semibold text-tut-primary transition-colors hover:bg-tut-primary hover:text-white"
                                        >
                                            Preview
                                        </button>

                                        @if ($canEditCurriculum)
                                            <button
                                                type="button"
                                                wire:click="deleteLesson({{ $lesson->id }})"
                                                wire:confirm="Yakin ingin menghapus lesson ini?"
                                                class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                            >
                                                Hapus
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <p class="px-5 py-5 text-xs text-tut-muted">
                                    Belum ada lesson di chapter ini.
                                </p>
                            @endforelse
                        </div>
                    </article>
                @empty
                    <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-10 text-center text-sm text-tut-muted">
                        Belum ada chapter. Mulai dengan menambahkan chapter pertama di atas.
                    </div>
                @endforelse
            </div>

            {{-- LESSON PREVIEW CARD --}}
            @if ($previewLesson)
                <section class="tut-card mt-8 overflow-hidden ring-2 ring-tut-primary/20">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-primary-soft/50 px-6 py-4">
                        <div>
                            <span class="tut-eyebrow">Lesson Preview</span>
                            <h3 class="mt-0.5 text-xl font-bold text-tut-ink">
                                {{ $previewLesson->title }}
                            </h3>
                        </div>

                        <button
                            type="button"
                            wire:click="$set('previewLessonId', null)"
                            class="tut-btn-secondary py-1.5 text-xs"
                        >
                            Tutup Preview ✕
                        </button>
                    </div>

                    <div class="space-y-6 p-6 sm:p-7">
                        @if ($previewLesson->content)
                            <div class="whitespace-pre-wrap text-sm leading-7 text-tut-ink-soft">{{ $previewLesson->content }}</div>
                        @endif

                        @if ($previewLesson->video_url)
                            @php
                                $videoId = null;
                                $videoUrl = $previewLesson->video_url;

                                if (preg_match(
                                    '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([a-zA-Z0-9_-]{11})~',
                                    $videoUrl,
                                    $matches
                                )) {
                                    $videoId = $matches[1];
                                }
                            @endphp

                            <div>
                                <h4 class="mb-2.5 text-xs font-bold uppercase tracking-wider text-tut-muted">Video Materi</h4>

                                @if ($videoId)
                                    <div class="aspect-video w-full overflow-hidden rounded-xl border border-tut-border bg-slate-950">
                                        <iframe
                                            class="h-full w-full"
                                            src="https://www.youtube-nocookie.com/embed/{{ $videoId }}"
                                            title="Video materi {{ $previewLesson->title }}"
                                            loading="lazy"
                                            referrerpolicy="strict-origin-when-cross-origin"
                                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                            allowfullscreen>
                                        </iframe>
                                    </div>
                                @else
                                    <p class="rounded-xl border border-amber-200 bg-tut-warning-soft p-4 text-xs text-tut-warning">
                                        Tautan video tidak dikenali. Pastikan kamu menggunakan URL YouTube yang valid.
                                    </p>
                                @endif
                            </div>
                        @endif

                        @if ($previewLesson->image)
                            @php
                                $rawPreviewImage = trim((string) $previewLesson->image);
                                $isExternalPreviewImage = str_starts_with($rawPreviewImage, 'http://') || str_starts_with($rawPreviewImage, 'https://');
                                $normalizedPreviewPath = ltrim((string) preg_replace('~^/?storage/~', '', $rawPreviewImage), '/');
                                $previewImageUrl = $isExternalPreviewImage
                                    ? $rawPreviewImage
                                    : asset('storage/' . $normalizedPreviewPath);
                            @endphp

                            <div>
                                <h4 class="mb-2.5 text-xs font-bold uppercase tracking-wider text-tut-muted">Gambar &amp; Infografis</h4>
                                <figure class="overflow-hidden rounded-xl border border-tut-border bg-tut-background p-4">
                                    <img
                                        src="{{ $previewImageUrl }}"
                                        alt="Gambar materi {{ $previewLesson->title }}"
                                        loading="lazy"
                                        class="mx-auto max-h-[520px] w-full rounded-lg bg-white object-contain"
                                    >
                                </figure>
                            </div>
                        @endif

                        @if ($previewLesson->code)
                            <div data-code-block class="overflow-hidden rounded-xl border border-slate-800 bg-slate-950">
                                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 bg-slate-900 px-4 py-2.5">
                                    <h4 class="font-mono text-xs font-medium text-slate-300">Kode Program</h4>

                                    <button
                                        type="button"
                                        onclick="navigator.clipboard.writeText(this.closest('[data-code-block]').querySelector('code').innerText).then(() => { this.innerText = 'Tersalin!'; setTimeout(() => this.innerText = 'Salin Kode', 1500); }).catch(() => alert('Gagal menyalin kode. Silakan salin secara manual.'))"
                                        class="rounded-md bg-white/10 px-2.5 py-1 font-mono text-[11px] font-medium text-tut-accent transition-colors hover:bg-white/20"
                                    >
                                        Salin Kode
                                    </button>
                                </div>

                                <div class="overflow-x-auto p-4 font-mono text-xs leading-relaxed text-slate-100">
                                    <pre class="min-w-max"><code>{{ $previewLesson->code }}</code></pre>
                                </div>
                            </div>
                        @endif

                        @if (! $previewLesson->content && ! $previewLesson->video_url && ! $previewLesson->image && ! $previewLesson->code)
                            <p class="text-sm text-tut-muted">
                                Lesson ini belum memiliki materi untuk ditampilkan.
                            </p>
                        @endif
                    </div>
                </section>
            @endif
        </section>
    </main>
</div>