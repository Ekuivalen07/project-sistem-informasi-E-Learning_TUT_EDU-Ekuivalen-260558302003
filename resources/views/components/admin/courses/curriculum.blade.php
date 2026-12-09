<?php

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Kelola Kurikulum | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;
    public ?int $selectedChapterId = null;

    public string $chapterTitle = '';
    public string $chapterDescription = '';

    public string $lessonTitle = '';
    public string $lessonContent = '';
    public string $lessonVideoUrl = '';
    public string $lessonCode = '';

    public function mount(int $course): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->courseId = $course;

        $firstChapter = Chapter::where('course_id', $course)
            ->orderBy('order')
            ->first();

        $this->selectedChapterId = $firstChapter?->id;
    }

    public function saveChapter(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $data = $this->validate([
            'chapterTitle' => ['required', 'string', 'max:200'],
            'chapterDescription' => ['nullable', 'string', 'max:2000'],
        ]);

        $course = Course::findOrFail($this->courseId);

        $chapter = $course->chapters()->create([
            'title' => $data['chapterTitle'],
            'description' => $data['chapterDescription'],
            'order' => ((int) $course->chapters()->max('order')) + 1,
        ]);

        $this->selectedChapterId = $chapter->id;
        $this->reset('chapterTitle', 'chapterDescription');

        session()->flash('success', 'Chapter berhasil ditambahkan.');
    }

    public function saveLesson(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $data = $this->validate([
            'selectedChapterId' => ['required', 'integer'],
            'lessonTitle' => ['required', 'string', 'max:200'],
            'lessonContent' => ['nullable', 'string'],
            'lessonVideoUrl' => ['nullable', 'url', 'max:2048'],
            'lessonCode' => ['nullable', 'string'],
        ]);

        $chapter = Chapter::where('course_id', $this->courseId)
            ->findOrFail($data['selectedChapterId']);

        $chapter->lessons()->create([
            'title' => $data['lessonTitle'],
            'content' => $data['lessonContent'],
            'video_url' => $data['lessonVideoUrl'] ?: null,
            'code' => $data['lessonCode'] ?: null,
            'order' => ((int) $chapter->lessons()->max('order')) + 1,
        ]);

        $this->reset('lessonTitle', 'lessonContent', 'lessonVideoUrl', 'lessonCode');

        session()->flash('success', 'Lesson berhasil ditambahkan.');
    }

    public function deleteChapter(int $chapterId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $chapter = Chapter::where('course_id', $this->courseId)
            ->findOrFail($chapterId);

        $deletedImagePaths = [];

        DB::transaction(function () use ($chapter, &$deletedImagePaths): void {
            $lessonIds = $chapter->lessons()->pluck('id');
            $deletedImagePaths = $chapter->lessons()
                ->whereNotNull('image')
                ->pluck('image')
                ->all();

            if ($lessonIds->isNotEmpty()) {
                DB::table('progress')
                    ->whereIn('lesson_id', $lessonIds)
                    ->delete();
            }

            Lesson::where('chapter_id', $chapter->id)->delete();
            $chapter->delete();

            $remainingChapters = Chapter::where('course_id', $this->courseId)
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
            if (! $imagePath || str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
                continue;
            }

            if (Lesson::where('image', $imagePath)->exists()) {
                continue;
            }

            $normalized = ltrim((string) preg_replace('~^/?storage/~', '', trim($imagePath)), '/');
            if ($normalized !== '') {
                Storage::disk('public')->delete($normalized);
            }
        }

        if ($this->selectedChapterId === $chapterId) {
            $this->selectedChapterId = Chapter::where('course_id', $this->courseId)
                ->orderBy('order')
                ->value('id');
        }

        session()->flash('success', 'Chapter dan lesson di dalamnya berhasil dihapus.');
    }

    public function render()
    {
        $course = Course::with([
            'category',
            'chapters' => fn ($query) => $query->orderBy('order'),
            'chapters.lessons' => fn ($query) => $query->orderBy('order'),
        ])->findOrFail($this->courseId);

        return view('components.admin.courses.curriculum', [
            'course' => $course,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- TOP BAR & WORKSPACE TABS --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a
            href="{{ route('admin.courses.index') }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Central Courses</span>
        </a>

        <div class="flex flex-wrap items-center gap-2.5">
            <div class="inline-flex items-center rounded-xl border border-tut-border bg-tut-surface p-1 shadow-tut-xs">
                <a
                    href="{{ route('admin.courses.curriculum', ['course' => $courseId]) }}"
                    class="rounded-lg bg-tut-primary px-3.5 py-1.5 text-xs font-semibold text-white shadow-tut-xs"
                >
                    Kurikulum
                </a>
                <a
                    href="{{ route('admin.courses.quizzes.index', ['course' => $courseId]) }}"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                >
                    Quiz Management
                </a>
            </div>

            <a
                href="{{ route('courses.show', ['course' => $courseId]) }}"
                target="_blank"
                rel="noopener noreferrer"
                class="tut-btn-secondary py-2 text-xs"
            >
                Lihat Kelas ↗
            </a>
        </div>
    </div>

    {{-- HEADER --}}
    <header class="tut-card mb-6 p-6">
        <span class="tut-eyebrow">Admin Workspace</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            Kelola Kurikulum
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Kelas: <strong class="font-semibold text-tut-ink">{{ $course->title }}</strong>
            @if ($course->category)
                · {{ $course->category->name }}
            @endif
        </p>
    </header>

    @if (session('success'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- BUILDER FORMS --}}
    <div class="grid items-start gap-6 lg:grid-cols-12">
        {{-- 1. ADD CHAPTER --}}
        <section class="tut-card p-6 lg:col-span-5">
            <div class="border-b border-tut-border pb-4">
                <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Langkah 1</span>
                <h2 class="mt-0.5 text-lg font-bold text-tut-ink">Tambah Chapter</h2>
            </div>

            <form wire:submit="saveChapter" class="mt-5 space-y-4">
                <div>
                    <label for="admin-chapter-title" class="tut-label">Judul Chapter *</label>
                    <input
                        id="admin-chapter-title"
                        wire:model="chapterTitle"
                        required
                        placeholder="Contoh: Pengenalan HTML"
                        class="tut-input"
                    >
                    @error('chapterTitle')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="admin-chapter-description" class="tut-label">Deskripsi</label>
                    <textarea
                        id="admin-chapter-description"
                        wire:model="chapterDescription"
                        rows="3"
                        placeholder="Penjelasan singkat chapter..."
                        class="tut-input resize-y"
                    ></textarea>
                    @error('chapterDescription')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="tut-btn-accent w-full">
                    + Simpan Chapter
                </button>
            </form>
        </section>

        {{-- 2. ADD LESSON --}}
        <section class="tut-card p-6 lg:col-span-7">
            <div class="border-b border-tut-border pb-4">
                <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Langkah 2</span>
                <h2 class="mt-0.5 text-lg font-bold text-tut-ink">Tambah Lesson</h2>
            </div>

            @if ($course->chapters->isEmpty())
                <div class="mt-5 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-6 text-center text-xs text-tut-muted">
                    Buat chapter terlebih dahulu di panel kiri sebelum menambahkan lesson.
                </div>
            @else
                <form wire:submit="saveLesson" class="mt-5 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="admin-selected-chapter" class="tut-label">Pilih Chapter *</label>
                            <select id="admin-selected-chapter" wire:model="selectedChapterId" required class="tut-input">
                                @foreach ($course->chapters as $chapter)
                                    <option value="{{ $chapter->id }}">
                                        {{ $loop->iteration }}. {{ $chapter->title }}
                                    </option>
                                @endforeach
                            </select>
                            @error('selectedChapterId')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="admin-lesson-title" class="tut-label">Judul Lesson *</label>
                            <input
                                id="admin-lesson-title"
                                wire:model="lessonTitle"
                                required
                                placeholder="Contoh: Struktur Dasar HTML"
                                class="tut-input"
                            >
                            @error('lessonTitle')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="admin-lesson-content" class="tut-label">Isi Materi</label>
                        <textarea
                            id="admin-lesson-content"
                            wire:model="lessonContent"
                            rows="5"
                            placeholder="Tuliskan materi pembelajaran..."
                            class="tut-input resize-y leading-relaxed"
                        ></textarea>
                        @error('lessonContent')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="admin-lesson-video-url" class="tut-label">URL Video (Opsional)</label>
                        <input
                            id="admin-lesson-video-url"
                            wire:model="lessonVideoUrl"
                            type="url"
                            placeholder="https://www.youtube.com/watch?v=..."
                            class="tut-input"
                        >
                        @error('lessonVideoUrl')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="admin-lesson-code" class="tut-label">Kode Program (Opsional)</label>
                        <textarea
                            id="admin-lesson-code"
                            wire:model="lessonCode"
                            rows="4"
                            placeholder="Tulis contoh kode di sini..."
                            class="tut-input resize-y font-mono text-xs leading-relaxed"
                        ></textarea>
                        @error('lessonCode')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="tut-btn-primary w-full">
                        + Simpan Lesson
                    </button>
                </form>
            @endif
        </section>
    </div>

    {{-- CURRENT CURRICULUM --}}
    <section class="mt-10">
        <div class="mb-4 flex items-center justify-between gap-3">
            <div>
                <span class="tut-eyebrow">Curriculum Outline</span>
                <h2 class="mt-1 text-xl font-bold text-tut-ink">Kurikulum Saat Ini</h2>
            </div>
            <span class="font-mono text-xs text-tut-muted">{{ $course->chapters->count() }} Chapter</span>
        </div>

        <div class="space-y-4">
            @forelse ($course->chapters as $chapter)
                <article wire:key="chapter-list-{{ $chapter->id }}" class="tut-card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-surface-subtle/60 px-5 py-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[11px] font-semibold text-tut-primary">
                                    Chapter {{ $loop->iteration }}
                                </span>
                                <h3 class="text-base font-bold text-tut-ink">{{ $chapter->title }}</h3>
                            </div>
                            <p class="mt-1 font-mono text-xs text-tut-muted">
                                {{ $chapter->lessons->count() }} lesson
                            </p>
                        </div>

                        <button
                            type="button"
                            wire:click="deleteChapter({{ $chapter->id }})"
                            wire:confirm="Hapus chapter ini beserta semua lesson di dalamnya?"
                            class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                        >
                            Hapus Chapter
                        </button>
                    </div>

                    <div class="divide-y divide-tut-border">
                        @forelse ($chapter->lessons as $lesson)
                            <div wire:key="lesson-list-{{ $lesson->id }}" class="px-5 py-3.5 transition-colors hover:bg-tut-background/60">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-tut-ink">
                                        {{ $loop->iteration }}. {{ $lesson->title }}
                                    </p>

                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($lesson->content)
                                            <span class="rounded-md border border-tut-border bg-tut-surface-subtle px-2 py-0.5 text-[10px] font-semibold uppercase text-tut-ink-soft">Teks</span>
                                        @endif
                                        @if ($lesson->video_url)
                                            <span class="rounded-md bg-tut-accent-soft px-2 py-0.5 text-[10px] font-semibold uppercase text-tut-ink">Video</span>
                                        @endif
                                        @if ($lesson->code)
                                            <span class="rounded-md bg-tut-primary-soft px-2 py-0.5 font-mono text-[10px] font-semibold uppercase text-tut-primary">Kode</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($lesson->content)
                                    <p class="mt-1 text-xs text-tut-muted">
                                        {{ \Illuminate\Support\Str::limit($lesson->content, 120) }}
                                    </p>
                                @endif
                            </div>
                        @empty
                            <p class="px-5 py-4 text-xs text-tut-muted">
                                Belum ada lesson di chapter ini.
                            </p>
                        @endforelse
                    </div>
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-10 text-center text-sm text-tut-muted">
                    Belum ada chapter. Tambahkan chapter pertama menggunakan formulir di atas.
                </div>
            @endforelse
        </div>
    </section>
</x-admin-shell>