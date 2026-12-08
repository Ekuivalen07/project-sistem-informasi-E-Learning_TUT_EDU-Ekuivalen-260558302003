<?php

use App\Models\Category;
use App\Models\Course;
use App\Services\CourseSubmissionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] #[Title('My Classes | TUT.EDU')]
class extends Component {
    use WithFileUploads;

    #[Locked]
    public ?int $editingCourseId = null;

    public string $editTitle = '';
    public string $editCategoryId = '';
    public string $editDescription = '';
    public string $editLevel = 'beginner';
    public $editThumbnail = null;
    public ?string $currentThumbnail = null;

    private function findEditableCourse(int $courseId): Course
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $course = Course::findOrFail($courseId);
        $isAdmin = $user->role === 'admin';

        abort_unless($isAdmin || (int) $course->creator_id === (int) $user->id, 403);
        abort_unless($isAdmin || in_array($course->status, ['draft', 'rejected'], true), 403);

        return $course;
    }

    public function startEdit(int $courseId): void
    {
        $course = $this->findEditableCourse($courseId);

        $this->editingCourseId = (int) $course->id;
        $this->editTitle = (string) $course->title;
        $this->editCategoryId = (string) $course->category_id;
        $this->editDescription = (string) $course->description;
        $this->editLevel = (string) $course->level;
        $this->editThumbnail = null;
        $this->currentThumbnail = $course->thumbnail;

        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset([
            'editingCourseId',
            'editTitle',
            'editCategoryId',
            'editDescription',
            'editLevel',
            'editThumbnail',
            'currentThumbnail',
        ]);

        $this->editLevel = 'beginner';
        $this->resetValidation();
    }

    public function updateCourse(): void
    {
        abort_unless($this->editingCourseId !== null, 404);

        $course = $this->findEditableCourse($this->editingCourseId);

        $this->editTitle = trim($this->editTitle);
        $this->editDescription = trim($this->editDescription);

        $validated = $this->validate(
            [
                'editTitle' => ['required', 'string', 'max:200'],
                'editCategoryId' => ['required', 'integer', 'exists:categories,id'],
                'editDescription' => ['required', 'string', 'max:5000'],
                'editLevel' => ['required', 'in:beginner,intermediate,advanced'],
                'editThumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ],
            [
                'editTitle.required' => 'Judul kelas wajib diisi.',
                'editTitle.max' => 'Judul kelas maksimal 200 karakter.',
                'editCategoryId.required' => 'Kategori kelas wajib dipilih.',
                'editCategoryId.exists' => 'Kategori yang dipilih tidak valid.',
                'editDescription.required' => 'Deskripsi kelas wajib diisi.',
                'editDescription.max' => 'Deskripsi kelas maksimal 5000 karakter.',
                'editLevel.required' => 'Tingkat kesulitan wajib dipilih.',
                'editLevel.in' => 'Tingkat kesulitan tidak valid.',
                'editThumbnail.image' => 'Thumbnail harus berupa file gambar yang valid.',
                'editThumbnail.mimes' => 'Thumbnail harus berformat JPG, JPEG, PNG, atau WEBP.',
                'editThumbnail.max' => 'Ukuran thumbnail maksimal 2 MB.',
            ]
        );

        $slug = $course->slug;
        if ($validated['editTitle'] !== $course->title || empty($slug)) {
            $slug = Str::slug($validated['editTitle']);
            if ($slug === '') {
                $slug = 'kelas-' . $course->id;
            }

            $baseSlug = $slug;
            $number = 1;

            while (Course::where('slug', $slug)->where('id', '!=', $course->id)->exists()) {
                $slug = $baseSlug . '-' . $number++;
            }
        }

        $oldThumbnail = $course->thumbnail;
        $thumbnailPath = $oldThumbnail;

        if ($this->editThumbnail) {
            $thumbnailPath = $this->editThumbnail->store('course-thumbnails', 'public');
        }

        $course->update([
            'title' => $validated['editTitle'],
            'slug' => $slug,
            'category_id' => (int) $validated['editCategoryId'],
            'description' => $validated['editDescription'],
            'level' => $validated['editLevel'],
            'thumbnail' => $thumbnailPath,
        ]);

        if (
            $this->editThumbnail
            && $oldThumbnail
            && $oldThumbnail !== $thumbnailPath
            && ! Course::where('thumbnail', $oldThumbnail)->where('id', '!=', $course->id)->exists()
            && Storage::disk('public')->exists($oldThumbnail)
        ) {
            Storage::disk('public')->delete($oldThumbnail);
        }

        $this->cancelEdit();

        session()->flash('success', 'Informasi dasar kelas berhasil diperbarui!');
    }

    public function submitForReview(int $courseId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $course = Course::with(['category', 'chapters.lessons'])->findOrFail($courseId);
        $result = app(CourseSubmissionService::class)->submitForReview($course, $user);

        session()->flash($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function cancelSubmission(int $courseId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $course = Course::findOrFail($courseId);
        $result = app(CourseSubmissionService::class)->cancelSubmission($course, $user);

        session()->flash($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function deleteDraft(int $courseId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $course = Course::findOrFail($courseId);
        $result = app(CourseSubmissionService::class)->deleteDraft($course, $user);

        if ($result['ok'] && $this->editingCourseId === $courseId) {
            $this->cancelEdit();
        }

        session()->flash($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function render()
    {
        $courses = Course::with([
            'category',
            'chapters.lessons',
            'submissions' => fn ($query) => $query->with('reviewer:id,name')->latest('id'),
        ])
            ->where('creator_id', Auth::id())
            ->latest()
            ->get();

        $editingCourse = $this->editingCourseId !== null
            ? $courses->firstWhere('id', $this->editingCourseId)
            : null;

        return view('components.courses.my-classes', [
            'courses' => $courses,
            'rejectedCourses' => $courses->where('status', 'rejected')->values(),
            'categories' => Category::orderBy('name')->get(),
            'editingCourse' => $editingCourse,
            'draftCount' => $courses->where('status', 'draft')->count(),
            'pendingCount' => $courses->where('status', 'pending')->count(),
            'publishedCount' => $courses->where('status', 'published')->count(),
            'rejectedCount' => $courses->where('status', 'rejected')->count(),
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-8 sm:py-10">
        {{-- PAGE HEADER --}}
        <header class="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <span class="tut-eyebrow">Creator Studio · Build &amp; Share</span>
                <h1 class="mt-1.5 text-3xl font-bold tracking-tight text-tut-ink">
                    My Classes
                </h1>
                <p class="mt-1.5 text-sm text-tut-muted">
                    Kelola draf kelas, susun kurikulum, pantau review admin, dan terbitkan ilmumu untuk komunitas.
                </p>
            </div>

            <a href="{{ route('courses.create') }}" class="tut-btn-primary shrink-0 px-5 py-2.5">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Buat Kelas Baru</span>
            </a>
        </header>

        {{-- KPI SUMMARY CARDS --}}
        <section class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <article class="tut-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Draft</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-tut-primary"></span>
                </div>
                <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">{{ $draftCount }}</p>
                <p class="mt-1 text-xs text-tut-muted">Sedang disiapkan</p>
            </article>

            <article class="tut-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Menunggu Review</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-tut-warning"></span>
                </div>
                <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">{{ $pendingCount }}</p>
                <p class="mt-1 text-xs text-tut-muted">Dalam antrean admin</p>
            </article>

            <article class="tut-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Diterbitkan</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-tut-success"></span>
                </div>
                <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">{{ $publishedCount }}</p>
                <p class="mt-1 text-xs text-tut-muted">Aktif di katalog</p>
            </article>

            <article class="tut-card p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Ditolak</span>
                    <span class="h-2.5 w-2.5 rounded-full bg-tut-danger"></span>
                </div>
                <p class="mt-3 font-mono text-3xl font-bold text-tut-ink">{{ $rejectedCount }}</p>
                <p class="mt-1 text-xs text-tut-muted">Perlu revisi</p>
            </article>
        </section>

        {{-- NO DRAFT CALLOUT --}}
        @if ($draftCount === 0 && $courses->isNotEmpty())
            <div class="mb-6 flex flex-col justify-between gap-4 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface px-5 py-4 sm:flex-row sm:items-center">
                <div>
                    <p class="text-sm font-semibold text-tut-ink">Belum ada draft kelas aktif</p>
                    <p class="mt-0.5 text-xs text-tut-muted">
                        Mulai draf kelas baru kapan saja — simpan dulu dan lengkapi materinya bertahap.
                    </p>
                </div>

                <a href="{{ route('courses.create') }}" class="tut-btn-secondary shrink-0 py-2 text-xs">
                    + Buat Draft Baru
                </a>
            </div>
        @endif

        {{-- FLASH ALERTS --}}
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

        {{-- REVISION & FEEDBACK INBOX --}}
        @if ($rejectedCourses->isNotEmpty())
            <section id="revision-feedback-inbox" class="mb-8 rounded-tut-card border border-red-200 bg-tut-danger-soft/60 p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-red-200/80 pb-4">
                    <div>
                        <p class="font-mono text-xs font-semibold uppercase tracking-wider text-tut-danger">
                            Revision &amp; Feedback Inbox
                        </p>
                        <h2 class="mt-1 text-lg font-bold text-tut-ink">
                            Kelas Membutuhkan Revisi ({{ $rejectedCourses->count() }})
                        </h2>
                    </div>

                    <span class="rounded-full bg-tut-danger px-3 py-1 text-xs font-semibold text-white">
                        Perlu Tindak Lanjut
                    </span>
                </div>

                <div class="mt-4 space-y-4">
                    @foreach ($rejectedCourses as $rejectedCourse)
                        @php
                            $latestRejectedSub = $rejectedCourse->submissions->first();
                            $inboxFeedback = $latestRejectedSub?->feedback ?: $rejectedCourse->rejection_reason;
                        @endphp
                        <div wire:key="inbox-rejected-{{ $rejectedCourse->id }}" class="rounded-xl border border-red-200 bg-tut-surface p-5 shadow-tut-xs">
                            <div class="flex flex-col justify-between gap-4 md:flex-row md:items-start">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                                        <span class="rounded-full bg-tut-danger-soft px-2.5 py-0.5 font-semibold uppercase text-tut-danger">
                                            {{ strtoupper($latestRejectedSub?->status ?? $rejectedCourse->status) }}
                                        </span>
                                        @if ($latestRejectedSub?->created_at)
                                            <span class="text-tut-muted">
                                                Diajukan: {{ $latestRejectedSub->created_at->format('d M Y, H:i') }}
                                            </span>
                                        @endif
                                        @if ($latestRejectedSub?->reviewed_at)
                                            <span class="text-tut-border-strong">·</span>
                                            <span class="text-tut-muted">
                                                Direview: {{ $latestRejectedSub->reviewed_at->format('d M Y, H:i') }}
                                            </span>
                                        @endif
                                        @if ($latestRejectedSub?->reviewer)
                                            <span class="text-tut-border-strong">·</span>
                                            <span class="text-tut-muted">
                                                Reviewer: <strong class="text-tut-ink">{{ $latestRejectedSub->reviewer->name }}</strong>
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="mt-2 text-base font-bold text-tut-ink">
                                        {{ $rejectedCourse->title }}
                                    </h3>

                                    <div class="mt-3 rounded-lg border-l-4 border-tut-danger bg-tut-danger-soft/50 px-4 py-3 text-xs">
                                        <p class="font-semibold text-tut-danger">Alasan Penolakan &amp; Feedback Admin:</p>
                                        <p class="mt-1 whitespace-pre-line leading-relaxed text-tut-ink-soft">
                                            {{ $inboxFeedback ?: 'Admin belum memberikan alasan penolakan.' }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-wrap gap-2 md:flex-col">
                                    <a href="{{ route('courses.curriculum', ['course' => $rejectedCourse->id]) }}" class="tut-btn-primary py-2 text-xs">
                                        Lanjutkan Revisi &rarr;
                                    </a>

                                    <button type="button" wire:click="startEdit({{ $rejectedCourse->id }})" class="tut-btn-secondary py-2 text-xs">
                                        Edit &amp; Perbaiki Kelas
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- INLINE EDIT BASIC INFO PANEL --}}
        @if ($editingCourseId !== null)
            <section id="edit-course-studio" class="tut-card mb-8 overflow-hidden ring-2 ring-tut-primary/20">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-tut-border bg-tut-primary-soft/50 px-6 py-4">
                    <div>
                        <span class="tut-eyebrow">Class Creation Studio</span>
                        <h2 class="mt-0.5 text-lg font-bold text-tut-ink">
                            Edit Informasi Dasar Kelas
                        </h2>
                        @if ($editingCourse)
                            <p class="mt-0.5 text-xs text-tut-muted">
                                Status saat ini: <strong class="uppercase text-tut-ink">{{ $editingCourse->status }}</strong>
                            </p>
                        @endif
                    </div>

                    <button type="button" wire:click="cancelEdit" class="tut-btn-secondary py-2 text-xs">
                        ✕ Tutup Form
                    </button>
                </div>

                <form wire:submit="updateCourse" id="edit-course-form" class="space-y-5 p-6">
                    <div>
                        <label for="editTitle" class="tut-label">Judul Kelas *</label>
                        <input
                            id="editTitle"
                            type="text"
                            wire:model="editTitle"
                            placeholder="Contoh: Belajar Laravel untuk Pemula"
                            class="tut-input"
                        >
                        @error('editTitle')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="editCategoryId" class="tut-label">Kategori *</label>
                            <select id="editCategoryId" wire:model="editCategoryId" class="tut-input">
                                <option value="">Pilih kategori</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('editCategoryId')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="editLevel" class="tut-label">Tingkat Kesulitan *</label>
                            <select id="editLevel" wire:model="editLevel" class="tut-input">
                                <option value="beginner">Pemula</option>
                                <option value="intermediate">Menengah</option>
                                <option value="advanced">Lanjutan</option>
                            </select>
                            @error('editLevel')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="editDescription" class="tut-label">Deskripsi Kelas *</label>
                        <textarea
                            id="editDescription"
                            wire:model="editDescription"
                            rows="4"
                            placeholder="Jelaskan materi yang akan dipelajari peserta..."
                            class="tut-input resize-y leading-relaxed"
                        ></textarea>
                        @error('editDescription')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="editThumbnail" class="tut-label">Ganti Thumbnail Kelas (Opsional)</label>
                        <input
                            id="editThumbnail"
                            type="file"
                            wire:model="editThumbnail"
                            accept="image/jpeg,image/png,image/webp"
                            class="tut-input file:mr-3 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-tut-primary hover:file:bg-tut-primary/15"
                        >
                        <p class="mt-1.5 text-xs text-tut-muted">
                            Format JPG, JPEG, PNG, atau WEBP, maksimal 2 MB. Kosongkan jika tidak ingin mengganti thumbnail saat ini.
                        </p>
                        @error('editThumbnail')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror

                        <div wire:loading wire:target="editThumbnail" class="mt-2 text-xs font-semibold text-tut-primary">
                            Mengunggah thumbnail baru...
                        </div>

                        <div class="mt-4 flex flex-wrap gap-5">
                            @if ($currentThumbnail)
                                <div>
                                    <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-tut-muted">Thumbnail Saat Ini</p>
                                    <img
                                        src="{{ asset('storage/' . $currentThumbnail) }}"
                                        alt="Thumbnail saat ini"
                                        class="h-28 w-48 rounded-xl border border-tut-border object-cover"
                                    >
                                </div>
                            @endif

                            @if ($editThumbnail)
                                <div>
                                    <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Preview Thumbnail Baru</p>
                                    <img
                                        src="{{ $editThumbnail->temporaryUrl() }}"
                                        alt="Preview thumbnail baru"
                                        class="h-28 w-48 rounded-xl border border-tut-primary/40 object-cover"
                                    >
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 border-t border-tut-border pt-5">
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="updateCourse,editThumbnail"
                            class="tut-btn-primary px-5"
                        >
                            <span wire:loading.remove wire:target="updateCourse">Simpan Perubahan</span>
                            <span wire:loading wire:target="updateCourse">Menyimpan...</span>
                        </button>

                        <button type="button" wire:click="cancelEdit" class="tut-btn-secondary">
                            Batal
                        </button>
                    </div>
                </form>
            </section>
        @endif

        {{-- COURSE LIST --}}
        <section class="space-y-5">
            @forelse ($courses as $course)
                @php
                    $courseReadiness = in_array($course->status, ['draft', 'rejected'], true)
                        ? $course->readinessCheck()
                        : null;

                    $statusBadgeClass = match ($course->status) {
                        'published' => 'bg-tut-success-soft text-tut-success',
                        'pending' => 'bg-tut-warning-soft text-tut-warning',
                        'rejected' => 'bg-tut-danger-soft text-tut-danger',
                        'draft' => 'bg-tut-primary-soft text-tut-primary',
                        'archived' => 'bg-slate-800 text-white',
                        default => 'bg-tut-surface-subtle text-tut-ink-soft',
                    };
                @endphp

                <article wire:key="my-course-{{ $course->id }}" class="tut-card overflow-hidden p-5 sm:p-6">
                    <div class="flex flex-col gap-6 md:flex-row">
                        {{-- THUMBNAIL --}}
                        <div class="aspect-[16/10] w-full shrink-0 overflow-hidden rounded-xl border border-tut-border bg-tut-primary-soft md:aspect-auto md:h-44 md:w-60">
                            @if ($course->thumbnail)
                                <img
                                    src="{{ asset('storage/' . $course->thumbnail) }}"
                                    alt="Thumbnail {{ $course->title }}"
                                    class="h-full w-full object-cover"
                                >
                            @else
                                <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-2xl font-bold text-tut-accent">
                                    TUT.
                                </div>
                            @endif
                        </div>

                        {{-- BODY --}}
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide {{ $statusBadgeClass }}">
                                        {{ $course->status }}
                                    </span>

                                    <span class="tut-badge-neutral text-[11px]">
                                        {{ $course->category?->name ?? 'Tanpa kategori' }}
                                    </span>

                                    <span class="tut-badge-neutral text-[11px] capitalize">
                                        {{ $course->level }}
                                    </span>
                                </div>

                                <span class="text-xs text-tut-muted">
                                    Dibuat {{ $course->created_at?->format('d M Y, H:i') }}
                                </span>
                            </div>

                            <h2 class="mt-3 text-xl font-bold tracking-tight text-tut-ink">
                                {{ $course->title }}
                            </h2>

                            <p class="mt-2 line-clamp-3 text-sm leading-relaxed text-tut-muted">
                                {{ $course->description }}
                            </p>

                            {{-- ACTION BUTTONS --}}
                            <div class="mt-5 flex flex-wrap items-center gap-2.5">
                                <a href="{{ route('courses.curriculum', ['course' => $course->id]) }}" class="tut-btn-accent py-2 text-xs">
                                    <span>{{ $course->status === 'draft' ? 'Lanjutkan Draft' : 'Kelola Materi' }}</span>
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                    </svg>
                                </a>

                                <a href="{{ route('courses.quizzes', ['course' => $course->id]) }}" class="tut-btn-secondary py-2 text-xs">
                                    Kelola Kuis
                                </a>

                                @if (in_array($course->status, ['draft', 'rejected'], true) || auth()->user()?->role === 'admin')
                                    <button
                                        type="button"
                                        wire:click="startEdit({{ $course->id }})"
                                        class="tut-btn-secondary py-2 text-xs"
                                    >
                                        Edit Class
                                    </button>
                                @endif

                                @if (
                                    $courseReadiness !== null
                                    && $courseReadiness['isReady']
                                    && $course->course_type === 'community'
                                    && (int) $course->creator_id === (int) auth()->id()
                                )
                                    <button
                                        type="button"
                                        wire:click="submitForReview({{ $course->id }})"
                                        wire:confirm="Apakah kamu yakin ingin mengajukan kelas ini kepada admin?"
                                        wire:loading.attr="disabled"
                                        wire:target="submitForReview({{ $course->id }})"
                                        class="tut-btn-primary py-2 text-xs"
                                    >
                                        Ajukan untuk Review &rarr;
                                    </button>
                                @endif

                                @if (
                                    $course->status === 'pending'
                                    && $course->course_type === 'community'
                                    && (int) $course->creator_id === (int) auth()->id()
                                )
                                    <button
                                        type="button"
                                        wire:click="cancelSubmission({{ $course->id }})"
                                        wire:confirm="Batalkan pengajuan review dan kembalikan kelas ke status draft?"
                                        wire:loading.attr="disabled"
                                        wire:target="cancelSubmission({{ $course->id }})"
                                        class="inline-flex items-center justify-center rounded-tut-md border border-amber-300 bg-tut-warning-soft px-3 py-2 text-xs font-semibold text-tut-warning transition-colors hover:bg-amber-100"
                                    >
                                        Batalkan Pengajuan
                                    </button>
                                @endif

                                @if (
                                    $course->status === 'draft'
                                    && $course->course_type === 'community'
                                    && (int) $course->creator_id === (int) auth()->id()
                                )
                                    <button
                                        type="button"
                                        wire:click="deleteDraft({{ $course->id }})"
                                        wire:confirm="Yakin ingin menghapus permanen draft kelas ini beserta seluruh chapter, lesson, dan kuis di dalamnya?"
                                        wire:loading.attr="disabled"
                                        wire:target="deleteDraft({{ $course->id }})"
                                        class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-2 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                    >
                                        Hapus Draft
                                    </button>
                                @endif
                            </div>

                            {{-- READINESS NOTICE --}}
                            @if ($courseReadiness !== null && ! $courseReadiness['isReady'])
                                <div class="mt-4 rounded-xl border border-dashed border-amber-300 bg-tut-warning-soft/70 px-4 py-2.5 text-xs text-tut-ink-soft">
                                    <span class="font-semibold text-tut-warning">Belum siap diajukan:</span>
                                    {{ implode(' · ', $courseReadiness['missing']) }}
                                </div>
                            @endif

                            {{-- STATUS CONTEXT BANNER --}}
                            @if ($course->status === 'draft')
                                <div class="mt-4 rounded-xl border border-tut-primary/15 bg-tut-primary-soft/50 px-4 py-3 text-xs">
                                    <p class="font-semibold text-tut-primary">Tersimpan sebagai Draft</p>
                                    <p class="mt-0.5 text-tut-ink-soft">
                                        Kelas ini belum diajukan ke admin. Lanjutkan pengisian materi, kuis, dan informasi dasar kapan saja.
                                    </p>
                                </div>
                            @elseif ($course->status === 'pending')
                                <div class="mt-4 rounded-xl border border-amber-200 bg-tut-warning-soft/70 px-4 py-3 text-xs">
                                    <p class="font-semibold text-tut-warning">Kelas sedang ditinjau</p>
                                    <p class="mt-0.5 text-tut-ink-soft">
                                        Tunggu keputusan admin. Kelas belum dipublikasikan ke katalog.
                                    </p>
                                </div>
                            @elseif ($course->status === 'published')
                                <div class="mt-4 rounded-xl border border-emerald-200 bg-tut-success-soft/70 px-4 py-3 text-xs">
                                    <p class="font-semibold text-tut-success">Kelas berhasil diterbitkan</p>
                                    <p class="mt-0.5 text-tut-ink-soft">
                                        Kelasmu sekarang aktif dan dapat dipelajari di katalog TUT.EDU.
                                    </p>
                                </div>
                            @elseif ($course->status === 'archived')
                                <div class="mt-4 rounded-xl border border-tut-border bg-tut-surface-subtle px-4 py-3 text-xs">
                                    <p class="font-semibold text-tut-ink">Kelas diarsipkan oleh Admin</p>
                                    <p class="mt-0.5 text-tut-muted">
                                        Kelas ini sedang disembunyikan dari katalog publik. Hubungi Admin apabila publikasi perlu dipulihkan.
                                    </p>
                                </div>
                            @elseif ($course->status === 'rejected')
                                @php
                                    $latestSub = $course->submissions->first();
                                    $displayRejectionFeedback = $latestSub?->feedback ?: $course->rejection_reason;
                                @endphp
                                <div class="mt-4 rounded-xl border border-red-200 bg-tut-danger-soft/60 px-4 py-3.5 text-xs">
                                    <p class="font-semibold text-tut-danger">Alasan Penolakan</p>
                                    <p class="mt-1 whitespace-pre-line leading-relaxed text-tut-ink-soft">
                                        {{ $displayRejectionFeedback ?: 'Admin belum memberikan alasan penolakan.' }}
                                    </p>
                                    <p class="mt-2 text-tut-muted">
                                        Kamu dapat memperbaiki informasi dasar, materi, dan kuis lalu mengajukan ulang.
                                    </p>
                                </div>
                            @endif

                            {{-- SUBMISSION HISTORY --}}
                            @if ($course->submissions->isNotEmpty())
                                <div class="mt-4 rounded-xl border border-tut-border bg-tut-background p-4">
                                    <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                        Riwayat Pengajuan ({{ $course->submissions->count() }})
                                    </p>

                                    <div class="mt-2.5 space-y-2">
                                        @foreach ($course->submissions as $submission)
                                            <div wire:key="submission-history-{{ $submission->id }}" class="rounded-lg border border-tut-border bg-tut-surface p-3 text-xs">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <span class="font-semibold uppercase text-tut-ink">
                                                        Status: {{ $submission->status }}
                                                    </span>
                                                    <span class="text-tut-muted">
                                                        Diajukan: {{ $submission->created_at?->format('d M Y, H:i') ?? '-' }}
                                                    </span>
                                                </div>

                                                @if ($submission->reviewed_at || $submission->reviewer)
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
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tut-primary-soft text-tut-primary">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                        </svg>
                    </div>
                    <h2 class="mt-4 text-lg font-bold text-tut-ink">Belum Ada Kelas</h2>
                    <p class="mx-auto mt-1 max-w-md text-sm text-tut-muted">
                        Kelas yang kamu buat sebagai kreator komunitas akan muncul dan bisa dikelola di halaman ini.
                    </p>
                    <a href="{{ route('courses.create') }}" class="tut-btn-primary mt-5">
                        Buat Kelas Pertamamu &rarr;
                    </a>
                </div>
            @endforelse
        </section>
    </main>
</div>