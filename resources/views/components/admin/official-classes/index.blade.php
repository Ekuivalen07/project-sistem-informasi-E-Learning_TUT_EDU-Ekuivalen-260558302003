<?php

use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Official Class Studio | TUT.EDU')]
class extends Component {
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public bool $showForm = false;

    #[Locked]
    public ?int $editingCourseId = null;

    public string $title = '';

    public string $category_id = '';

    public string $description = '';

    public string $level = 'beginner';

    public $thumbnail = null;

    #[Locked]
    public ?string $existingThumbnail = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->resetFormState();
        $this->showForm = true;
    }

    public function startEdit(int $courseId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $course = Course::query()
            ->whereKey($courseId)
            ->where('course_type', 'official')
            ->firstOrFail();

        $this->resetValidation();
        $this->editingCourseId = $course->id;
        $this->title = (string) $course->title;
        $this->category_id = (string) $course->category_id;
        $this->description = (string) $course->description;
        $this->level = (string) $course->level;
        $this->existingThumbnail = $course->thumbnail;
        $this->thumbnail = null;
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->resetFormState();
    }

    public function saveDraft(): void
    {
        $admin = Auth::user();
        abort_unless($admin?->role === 'admin', 403);

        $this->title = trim($this->title);
        $this->description = trim($this->description);

        $validated = $this->validate(
            [
                'title' => ['required', 'string', 'max:200'],
                'category_id' => ['required', 'integer', 'exists:categories,id'],
                'description' => ['required', 'string', 'max:5000'],
                'level' => ['required', 'in:beginner,intermediate,advanced'],
                'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ],
            [
                'title.required' => 'Judul Official Class wajib diisi.',
                'title.max' => 'Judul maksimal 200 karakter.',
                'category_id.required' => 'Kategori kelas wajib dipilih.',
                'category_id.exists' => 'Kategori tidak valid.',
                'description.required' => 'Deskripsi kelas wajib diisi.',
                'description.max' => 'Deskripsi maksimal 5000 karakter.',
                'level.required' => 'Tingkat kesulitan wajib dipilih.',
                'level.in' => 'Tingkat kesulitan tidak valid.',
                'thumbnail.image' => 'Thumbnail harus berupa gambar yang valid.',
                'thumbnail.mimes' => 'Thumbnail harus berformat JPG, JPEG, PNG, atau WEBP.',
                'thumbnail.max' => 'Ukuran thumbnail maksimal 2 MB.',
            ]
        );

        if ($this->editingCourseId !== null) {
            $course = Course::query()
                ->whereKey($this->editingCourseId)
                ->where('course_type', 'official')
                ->firstOrFail();

            $slug = $course->slug;
            if ($validated['title'] !== $course->title || empty($slug)) {
                $slug = $this->generateUniqueSlug($validated['title'], $course->id);
            }

            $oldThumbnail = $course->thumbnail;
            $newThumbnailPath = null;

            if ($this->thumbnail) {
                $newThumbnailPath = $this->thumbnail->store('course-thumbnails', 'public');
            }

            try {
                DB::transaction(function () use ($course, $validated, $slug, $newThumbnailPath, $oldThumbnail): void {
                    $course->update([
                        'title' => $validated['title'],
                        'slug' => $slug,
                        'category_id' => (int) $validated['category_id'],
                        'description' => $validated['description'],
                        'level' => $validated['level'],
                        'thumbnail' => $newThumbnailPath ?? $oldThumbnail,
                    ]);
                });
            } catch (\Throwable $e) {
                if ($newThumbnailPath !== null && Storage::disk('public')->exists($newThumbnailPath)) {
                    Storage::disk('public')->delete($newThumbnailPath);
                }

                session()->flash('error', 'Gagal menyimpan perubahan Official Class.');

                return;
            }

            if (
                $newThumbnailPath !== null
                && $oldThumbnail
                && $oldThumbnail !== $newThumbnailPath
                && ! Course::where('thumbnail', $oldThumbnail)->where('id', '!=', $course->id)->exists()
                && Storage::disk('public')->exists($oldThumbnail)
            ) {
                Storage::disk('public')->delete($oldThumbnail);
            }

            $this->resetFormState();
            session()->flash('success', "Informasi Official Class \"{$course->title}\" berhasil diperbarui.");

            return;
        }

        $slug = $this->generateUniqueSlug($validated['title']);
        $thumbnailPath = $this->thumbnail ? $this->thumbnail->store('course-thumbnails', 'public') : null;

        try {
            $course = DB::transaction(function () use ($admin, $validated, $slug, $thumbnailPath): Course {
                return Course::create([
                    'creator_id' => $admin->id,
                    'category_id' => (int) $validated['category_id'],
                    'title' => $validated['title'],
                    'slug' => $slug,
                    'description' => $validated['description'],
                    'level' => $validated['level'],
                    'course_type' => 'official',
                    'status' => 'draft',
                    'thumbnail' => $thumbnailPath,
                ]);
            });
        } catch (\Throwable $e) {
            if ($thumbnailPath !== null && Storage::disk('public')->exists($thumbnailPath)) {
                Storage::disk('public')->delete($thumbnailPath);
            }

            session()->flash('error', 'Gagal membuat Official Class.');

            return;
        }

        $this->resetFormState();
        session()->flash(
            'success',
            "Official Class \"{$course->title}\" berhasil disimpan sebagai Draft. Lanjutkan mengisi materi dan kuis sebelum publikasi."
        );
    }

    public function publishOfficialClass(int $courseId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $outcome = DB::transaction(function () use ($courseId): array {
            $course = Course::query()
                ->whereKey($courseId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($course->course_type !== 'official') {
                return [
                    'ok' => false,
                    'message' => 'Hanya Official Class yang dapat dipublikasikan langsung melalui Official Class Studio.',
                ];
            }

            if ($course->status !== 'draft') {
                return [
                    'ok' => false,
                    'message' => 'Hanya Official Class berstatus draft yang dapat dipublikasikan langsung.',
                ];
            }

            $readiness = $course->readinessCheck();
            if (! $readiness['isReady']) {
                return [
                    'ok' => false,
                    'message' => 'Official Class belum siap dipublikasikan: ' . implode(', ', $readiness['missing']) . '.',
                ];
            }

            $course->update([
                'status' => 'published',
                'rejection_reason' => null,
            ]);

            return [
                'ok' => true,
                'title' => $course->title,
            ];
        });

        if (! $outcome['ok']) {
            session()->flash('error', $outcome['message']);

            return;
        }

        session()->flash(
            'success',
            "Official Class \"{$outcome['title']}\" berhasil dipublikasikan langsung ke katalog TUT.EDU!"
        );
    }

    private function generateUniqueSlug(string $title, ?int $ignoreCourseId = null): string
    {
        $baseSlug = Str::slug($title);
        if ($baseSlug === '') {
            $baseSlug = 'official-class';
        }

        $slug = $baseSlug;
        $number = 1;

        while (
            Course::query()
                ->where('slug', $slug)
                ->when($ignoreCourseId !== null, fn ($query) => $query->where('id', '!=', $ignoreCourseId))
                ->exists()
        ) {
            $slug = $baseSlug . '-' . $number++;
        }

        return $slug;
    }

    private function resetFormState(): void
    {
        $this->resetValidation();
        $this->showForm = false;
        $this->editingCourseId = null;
        $this->title = '';
        $this->category_id = '';
        $this->description = '';
        $this->level = 'beginner';
        $this->thumbnail = null;
        $this->existingThumbnail = null;
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $stats = Course::query()
            ->where('course_type', 'official')
            ->selectRaw("
                COUNT(*) as total_official,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as total_draft,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as total_published,
                SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) as total_archived
            ")
            ->first();

        $courses = Course::query()
            ->where('course_type', 'official')
            ->with([
                'category:id,name',
                'creator:id,name',
                'chapters.lessons',
            ])
            ->withCount('enrollments')
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');
                $query->where('title', 'like', "%{$escapedSearch}%");
            })
            ->when(in_array($this->statusFilter, ['draft', 'published', 'archived'], true), function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->latest('id')
            ->paginate(10);

        return view('components.admin.official-classes.index', [
            'courses' => $courses,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'totalOfficial' => (int) ($stats->total_official ?? 0),
            'totalDraft' => (int) ($stats->total_draft ?? 0),
            'totalPublished' => (int) ($stats->total_published ?? 0),
            'totalArchived' => (int) ($stats->total_archived ?? 0),
        ]);
    }
};
?>

<x-admin-shell>
    {{-- HEADER --}}
    <header class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <span class="tut-eyebrow">TUT.EDU Official Curriculum</span>
            <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                Official Class Studio
            </h1>
            <p class="mt-1 text-sm text-tut-muted">
                Buat, susun kurikulum, dan publikasikan kelas resmi TUT.EDU langsung ke katalog tanpa antrean review.
            </p>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.courses.index') }}" class="tut-btn-secondary py-2.5 text-xs">
                Central Courses &rarr;
            </a>

            <button
                type="button"
                wire:click="openCreateForm"
                class="tut-btn-primary px-4 py-2.5 text-xs"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span>Create Official Class</span>
            </button>
        </div>
    </header>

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

    {{-- KPI STATS --}}
    <section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Official</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-primary">{{ $totalOfficial }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Draft</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $totalDraft }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Published</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $totalPublished }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Archived</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-muted">{{ $totalArchived }}</p>
        </div>
    </section>

    {{-- FORM CREATE / EDIT OFFICIAL CLASS --}}
    @if ($showForm)
        <section class="tut-card mb-7 overflow-hidden ring-2 ring-tut-primary/20" aria-labelledby="official-form-heading">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-primary-soft/50 px-6 py-4">
                <div>
                    <span class="tut-eyebrow">Official Class</span>
                    <h2 id="official-form-heading" class="mt-0.5 text-lg font-bold text-tut-ink">
                        {{ $editingCourseId !== null ? 'Edit Informasi Official Class' : 'Buat Official Class Baru' }}
                    </h2>
                </div>
                <button type="button" wire:click="cancelForm" class="tut-btn-secondary py-1.5 text-xs">
                    ✕ Tutup Form
                </button>
            </div>

            <form wire:submit="saveDraft" class="space-y-5 p-6">
                <div>
                    <label for="official-title" class="tut-label">
                        Judul Official Class <span class="text-tut-danger">*</span>
                    </label>
                    <input
                        id="official-title"
                        type="text"
                        wire:model="title"
                        maxlength="200"
                        placeholder="Contoh: Laravel Mastery Resmi TUT.EDU"
                        class="tut-input"
                    >
                    @error('title')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="official-category" class="tut-label">
                            Kategori <span class="text-tut-danger">*</span>
                        </label>
                        <select id="official-category" wire:model="category_id" class="tut-input">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="official-level" class="tut-label">
                            Tingkat Kesulitan <span class="text-tut-danger">*</span>
                        </label>
                        <select id="official-level" wire:model="level" class="tut-input">
                            <option value="beginner">Pemula (Beginner)</option>
                            <option value="intermediate">Menengah (Intermediate)</option>
                            <option value="advanced">Lanjutan (Advanced)</option>
                        </select>
                        @error('level')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="official-description" class="tut-label">
                        Deskripsi Kelas <span class="text-tut-danger">*</span>
                    </label>
                    <textarea
                        id="official-description"
                        wire:model="description"
                        rows="4"
                        maxlength="5000"
                        placeholder="Jelaskan kurikulum, tujuan belajar, dan prasyarat Official Class..."
                        class="tut-input resize-y leading-relaxed"
                    ></textarea>
                    @error('description')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="official-thumbnail" class="tut-label">
                        Thumbnail Kelas (JPG, JPEG, PNG, WEBP — Maks. 2 MB)
                    </label>

                    @if ($existingThumbnail)
                        <div class="mb-3 flex items-center gap-3 rounded-xl border border-tut-border bg-tut-background p-3">
                            <img
                                src="{{ asset('storage/' . $existingThumbnail) }}"
                                alt="Thumbnail saat ini"
                                class="h-14 w-24 rounded-lg border border-tut-border object-cover"
                            >
                            <span class="text-xs text-tut-muted">Thumbnail saat ini (kosongkan input jika tidak diubah).</span>
                        </div>
                    @endif

                    <input
                        id="official-thumbnail"
                        type="file"
                        wire:model="thumbnail"
                        accept=".jpg,.jpeg,.png,.webp"
                        class="tut-input file:mr-3 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-tut-primary"
                    >
                    @error('thumbnail')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-wrap gap-3 border-t border-tut-border pt-4">
                    <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary px-6">
                        {{ $editingCourseId !== null ? 'Simpan Perubahan' : 'Save as Draft' }}
                    </button>
                    <button type="button" wire:click="cancelForm" class="tut-btn-secondary">
                        Batal
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- SEARCH & FILTER --}}
    <section class="tut-card mb-6 p-4">
        <div class="flex flex-col gap-3 md:flex-row">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-tut-muted">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                </span>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari judul Official Class..."
                    class="tut-input pl-10"
                >
            </div>

            <select wire:model.live="statusFilter" class="tut-input md:w-48">
                <option value="all">Semua Status</option>
                <option value="draft">Draft</option>
                <option value="published">Published</option>
                <option value="archived">Archived</option>
            </select>
        </div>
    </section>

    {{-- OFFICIAL CLASSES LIST --}}
    <section class="space-y-5">
        @forelse ($courses as $course)
            @php
                $readiness = $course->status === 'draft' ? $course->readinessCheck() : null;
                $statusBadge = match ($course->status) {
                    'published' => 'bg-tut-success-soft text-tut-success',
                    'draft' => 'bg-tut-primary-soft text-tut-primary',
                    'archived' => 'bg-slate-800 text-white',
                    default => 'bg-tut-surface-subtle text-tut-ink-soft',
                };
            @endphp

            <article wire:key="official-course-{{ $course->id }}" class="tut-card p-5 sm:p-6">
                <div class="flex flex-col gap-5 md:flex-row">
                    <div class="aspect-[16/10] w-full shrink-0 overflow-hidden rounded-xl border border-tut-border bg-tut-primary-soft md:aspect-auto md:h-40 md:w-56">
                        @if ($course->thumbnail)
                            <img src="{{ asset('storage/' . $course->thumbnail) }}" alt="{{ $course->title }}" class="h-full w-full object-cover">
                        @else
                            <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-3xl font-bold text-tut-accent">
                                &lt;/&gt;
                            </div>
                        @endif
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-official-badge :course="$course" size="md" />
                            <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase {{ $statusBadge }}">
                                {{ ucfirst($course->status) }}
                            </span>
                        </div>

                        <h2 class="mt-3 text-xl font-bold tracking-tight text-tut-ink">
                            {{ $course->title }}
                        </h2>

                        <p class="mt-1 text-xs text-tut-muted">
                            {{ $course->category?->name ?? 'Tanpa kategori' }}
                            · {{ ucfirst($course->level) }}
                            · {{ (int) $course->enrollments_count }} peserta
                            · Dibuat {{ $course->created_at?->format('d M Y') ?? '-' }}
                        </p>

                        <p class="mt-2.5 line-clamp-2 text-sm leading-relaxed text-tut-ink-soft">
                            {{ $course->description }}
                        </p>

                        @if ($readiness !== null && ! $readiness['isReady'])
                            <div class="mt-3.5 rounded-xl border border-dashed border-amber-300 bg-tut-warning-soft/70 px-4 py-2.5 text-xs text-tut-ink-soft">
                                <span class="font-semibold text-tut-warning">Belum siap dipublikasikan:</span>
                                {{ implode(' · ', $readiness['missing']) }}
                            </div>
                        @endif

                        <div class="mt-5 flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                wire:click="startEdit({{ $course->id }})"
                                class="tut-btn-secondary px-3.5 py-2 text-xs"
                            >
                                Continue Editing
                            </button>

                            <a
                                href="{{ route('courses.curriculum', ['course' => $course->id]) }}"
                                class="tut-btn-accent px-3.5 py-2 text-xs"
                            >
                                Kelola Materi &rarr;
                            </a>

                            <a
                                href="{{ route('courses.quizzes', ['course' => $course->id]) }}"
                                class="tut-btn-secondary px-3.5 py-2 text-xs"
                            >
                                Kelola Kuis &rarr;
                            </a>

                            <a
                                href="{{ route('courses.show', ['course' => $course->id]) }}"
                                class="tut-btn-ghost px-3 py-2 text-xs"
                            >
                                Lihat Halaman Kelas ↗
                            </a>

                            @if ($course->status === 'draft')
                                <button
                                    type="button"
                                    wire:click="publishOfficialClass({{ $course->id }})"
                                    wire:confirm="Publikasikan Official Class '{{ $course->title }}' langsung ke katalog utama TUT.EDU?"
                                    wire:loading.attr="disabled"
                                    class="tut-btn-primary px-4 py-2 text-xs"
                                >
                                    Publish Official Class ✓
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                <h2 class="text-base font-bold text-tut-ink">Belum ada Official Class</h2>
                <p class="mt-1 text-xs text-tut-muted">
                    Klik tombol "Create Official Class" untuk mulai menyusun kurikulum resmi TUT.EDU.
                </p>
            </div>
        @endforelse
    </section>

    @if ($courses->hasPages())
        <div class="mt-6">
            {{ $courses->links() }}
        </div>
    @endif
</x-admin-shell>