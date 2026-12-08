<?php

use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Central Course Management | TUT.EDU')]
class extends Component {
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $courseTypeFilter = 'all';

    public string $categoryFilter = '';

    #[Locked]
    public ?int $confirmingCourseId = null;

    #[Locked]
    public string $confirmingAction = '';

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

    public function updatingCourseTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->courseTypeFilter = 'all';
        $this->categoryFilter = '';
        $this->resetPage();
    }

    public function requestStatusChange(int $courseId, string $action): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (! in_array($action, ['archive', 'restore'], true)) {
            session()->flash('error', 'Tindakan status kelas tidak valid.');

            return;
        }

        $course = Course::findOrFail($courseId);

        if (! $this->canTransitionStatus($course, $action)) {
            return;
        }

        $this->confirmingCourseId = $course->id;
        $this->confirmingAction = $action;
    }

    public function cancelStatusChange(): void
    {
        $this->confirmingCourseId = null;
        $this->confirmingAction = '';
    }

    public function confirmStatusChange(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if ($this->confirmingCourseId === null || ! in_array($this->confirmingAction, ['archive', 'restore'], true)) {
            session()->flash('error', 'Tidak ada tindakan yang dikonfirmasi.');
            $this->cancelStatusChange();

            return;
        }

        $courseId = $this->confirmingCourseId;
        $action = $this->confirmingAction;

        $result = DB::transaction(function () use ($courseId, $action): ?Course {
            $lockedCourse = Course::whereKey($courseId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canTransitionStatus($lockedCourse, $action)) {
                return null;
            }

            $lockedCourse->update([
                'status' => $action === 'archive' ? 'archived' : 'published',
            ]);

            return $lockedCourse;
        });

        if ($result !== null) {
            session()->flash(
                'success',
                $action === 'archive'
                    ? "Kelas \"{$result->title}\" berhasil diarsipkan dan disembunyikan dari katalog publik."
                    : "Kelas \"{$result->title}\" berhasil dipulihkan ke status published."
            );
        }

        $this->cancelStatusChange();
    }

    private function canTransitionStatus(Course $course, string $action): bool
    {
        if ($action === 'archive' && $course->status !== 'published') {
            session()->flash('error', 'Hanya kelas berstatus published yang dapat diarsipkan.');

            return false;
        }

        if ($action === 'restore' && $course->status !== 'archived') {
            session()->flash('error', 'Hanya kelas berstatus archived yang dapat dipulihkan.');

            return false;
        }

        return true;
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $stats = Course::query()
            ->selectRaw("
                COUNT(*) as total_all,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as total_published,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as total_pending,
                SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) as total_archived
            ")
            ->first();

        $courses = Course::query()
            ->with([
                'creator:id,name,username,role',
                'category:id,name',
            ])
            ->withCount('enrollments')
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('title', 'like', "%{$escapedSearch}%")
                        ->orWhereHas('creator', function ($creatorQuery) use ($escapedSearch) {
                            $creatorQuery->where('name', 'like', "%{$escapedSearch}%");
                        });
                });
            })
            ->when(in_array($this->statusFilter, ['draft', 'pending', 'published', 'rejected', 'archived'], true), function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->when(in_array($this->courseTypeFilter, ['official', 'community'], true), function ($query) {
                $query->where('course_type', $this->courseTypeFilter);
            })
            ->when($this->categoryFilter !== '', function ($query) {
                $query->where('category_id', (int) $this->categoryFilter);
            })
            ->latest('id')
            ->paginate(10);

        $confirmingCourse = $this->confirmingCourseId !== null
            ? Course::select(['id', 'title', 'status', 'course_type'])->find($this->confirmingCourseId)
            : null;

        return view('components.admin.courses.index', [
            'courses' => $courses,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'totalAll' => (int) ($stats->total_all ?? 0),
            'totalPublished' => (int) ($stats->total_published ?? 0),
            'totalPending' => (int) ($stats->total_pending ?? 0),
            'totalArchived' => (int) ($stats->total_archived ?? 0),
            'confirmingCourse' => $confirmingCourse,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- HEADER --}}
    <header class="mb-7 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <span class="tut-eyebrow">TUT.EDU Admin</span>
            <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                Central Course Management
            </h1>
            <p class="mt-1 text-sm text-tut-muted">
                Pantau seluruh kelas platform, status publikasi, serta arsipkan atau pulihkan kelas secara terpusat.
            </p>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.courses.review') }}" class="tut-btn-accent py-2 text-xs">
                Review Queue &rarr;
            </a>
            <a href="{{ route('admin.courses.history') }}" class="tut-btn-secondary py-2 text-xs">
                Review History &rarr;
            </a>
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

    {{-- CONFIRMATION DIALOG BANNER --}}
    @if ($confirmingCourse !== null)
        <div
            class="mb-6 rounded-tut-card border {{ $confirmingAction === 'archive' ? 'border-red-300 bg-tut-danger-soft/75' : 'border-emerald-300 bg-tut-success-soft/75' }} p-5 shadow-tut-soft"
            role="dialog"
            aria-modal="true"
            aria-labelledby="confirm-course-status-heading"
        >
            <h2 id="confirm-course-status-heading" class="text-base font-bold text-tut-ink">
                {{ $confirmingAction === 'archive' ? 'Konfirmasi Arsip Kelas' : 'Konfirmasi Pemulihan Publikasi Kelas' }}
            </h2>
            <p class="mt-1.5 text-sm leading-relaxed text-tut-ink-soft">
                @if ($confirmingAction === 'archive')
                    Yakin ingin mengarsipkan kelas <strong class="text-tut-ink">{{ $confirmingCourse->title }}</strong>? Kelas akan langsung disembunyikan dari katalog publik dan Created Classes Showcase, namun seluruh data kelas, materi, dan enrollment tetap utuh.
                @else
                    Yakin ingin memulihkan kelas <strong class="text-tut-ink">{{ $confirmingCourse->title }}</strong> kembali ke status <code class="rounded bg-white/80 px-1.5 py-0.5 font-mono text-xs">published</code>? Kelas akan tampil lagi pada katalog publik.
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-2.5">
                <button
                    type="button"
                    wire:click="confirmStatusChange"
                    class="{{ $confirmingAction === 'archive' ? 'tut-btn-danger' : 'tut-btn-primary' }} py-2 text-xs"
                >
                    {{ $confirmingAction === 'archive' ? 'Ya, Archive Course' : 'Ya, Restore Publication' }}
                </button>
                <button
                    type="button"
                    wire:click="cancelStatusChange"
                    class="tut-btn-secondary py-2 text-xs"
                >
                    Batal
                </button>
            </div>
        </div>
    @endif

    {{-- KPI SUMMARY --}}
    <section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Kelas</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $totalAll }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Published</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $totalPublished }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Pending Review</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-warning">{{ $totalPending }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Archived</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-muted">{{ $totalArchived }}</p>
        </div>
    </section>

    {{-- SEARCH & FILTER TOOLBAR --}}
    @php
        $hasActiveFilters = $search !== '' || $statusFilter !== 'all' || $courseTypeFilter !== 'all' || $categoryFilter !== '';
    @endphp

    <section class="tut-card mb-6 p-5">
        <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label for="course-search" class="tut-label">Cari Judul atau Creator</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-tut-muted">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                        </svg>
                    </span>
                    <input
                        id="course-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari judul kelas atau nama creator..."
                        class="tut-input pl-10"
                    >
                </div>
            </div>

            <div>
                <label for="status-filter" class="tut-label">Status Publikasi</label>
                <select id="status-filter" wire:model.live="statusFilter" class="tut-input">
                    <option value="all">Semua Status</option>
                    <option value="draft">Draft</option>
                    <option value="pending">Pending</option>
                    <option value="published">Published</option>
                    <option value="rejected">Rejected</option>
                    <option value="archived">Archived</option>
                </select>
            </div>

            <div>
                <label for="type-filter" class="tut-label">Jenis Kelas</label>
                <select id="type-filter" wire:model.live="courseTypeFilter" class="tut-input">
                    <option value="all">Semua Jenis</option>
                    <option value="official">Official</option>
                    <option value="community">Community</option>
                </select>
            </div>

            <div>
                <label for="category-filter" class="tut-label">Kategori</label>
                <select id="category-filter" wire:model.live="categoryFilter" class="tut-input">
                    <option value="">Semua Kategori</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        @if ($hasActiveFilters)
            <div class="mt-4 flex justify-end border-t border-tut-border pt-3.5">
                <button type="button" wire:click="resetFilters" class="tut-btn-accent py-2 text-xs">
                    Reset Filter
                </button>
            </div>
        @endif
    </section>

    {{-- COURSES TABLE --}}
    <section class="tut-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] text-left text-sm">
                <thead class="border-b border-tut-border bg-tut-surface-subtle/70 text-xs font-semibold uppercase tracking-wider text-tut-muted">
                    <tr>
                        <th class="px-5 py-3.5">Kelas</th>
                        <th class="px-5 py-3.5">Creator</th>
                        <th class="px-5 py-3.5">Kategori &amp; Level</th>
                        <th class="px-5 py-3.5">Jenis</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5">Peserta</th>
                        <th class="px-5 py-3.5">Dibuat</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-tut-border">
                    @forelse ($courses as $course)
                        @php
                            $thumbUrl = null;
                            if (filled($course->thumbnail)) {
                                $rawThumb = trim((string) $course->thumbnail);
                                $isExternalThumb = str_starts_with($rawThumb, 'http://') || str_starts_with($rawThumb, 'https://');
                                $normalizedThumb = ltrim((string) preg_replace('~^/?storage/~', '', $rawThumb), '/');
                                $thumbUrl = $isExternalThumb ? $rawThumb : asset('storage/' . $normalizedThumb);
                            }

                            $statusBadge = match ($course->status) {
                                'published' => 'bg-tut-success-soft text-tut-success',
                                'pending' => 'bg-tut-warning-soft text-tut-warning',
                                'rejected' => 'bg-tut-danger-soft text-tut-danger',
                                'draft' => 'bg-tut-primary-soft text-tut-primary',
                                'archived' => 'bg-slate-800 text-white',
                                default => 'bg-tut-surface-subtle text-tut-ink-soft',
                            };
                        @endphp

                        <tr wire:key="admin-course-{{ $course->id }}" class="transition-colors hover:bg-tut-background/70">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-11 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-tut-border bg-tut-primary-soft">
                                        @if ($thumbUrl)
                                            <img src="{{ $thumbUrl }}" alt="{{ $course->title }}" class="h-full w-full object-cover">
                                        @else
                                            <span class="font-mono text-[11px] font-bold text-tut-primary">&lt;/&gt;</span>
                                        @endif
                                    </div>
                                    <div class="min-w-0 max-w-xs">
                                        <p class="truncate font-semibold text-tut-ink">{{ $course->title }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-5 py-3.5 text-xs font-medium text-tut-ink-soft">
                                {{ $course->creator?->name ?? 'TUT.EDU' }}
                            </td>

                            <td class="px-5 py-3.5 text-xs">
                                <p class="font-medium text-tut-ink">{{ $course->category?->name ?? 'Tanpa kategori' }}</p>
                                <p class="mt-0.5 capitalize text-tut-muted">{{ $course->level }}</p>
                            </td>

                            <td class="px-5 py-3.5">
                                @if ($course->course_type === 'official')
                                    <x-official-badge :course="$course" />
                                @else
                                    <span class="tut-badge-neutral text-[11px]">Community</span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase {{ $statusBadge }}">
                                    {{ ucfirst($course->status) }}
                                </span>
                            </td>

                            <td class="px-5 py-3.5 font-mono text-xs font-semibold text-tut-ink">
                                {{ (int) $course->enrollments_count }}
                            </td>

                            <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                {{ $course->created_at?->format('d M Y') ?? '-' }}
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <a
                                        href="{{ route('courses.show', ['course' => $course->id]) }}"
                                        class="tut-btn-secondary px-3 py-1.5 text-xs"
                                    >
                                        View Details
                                    </a>

                                    @if ($course->status === 'published')
                                        <button
                                            type="button"
                                            wire:click="requestStatusChange({{ $course->id }}, 'archive')"
                                            class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                        >
                                            Archive Course
                                        </button>
                                    @elseif ($course->status === 'archived')
                                        <button
                                            type="button"
                                            wire:click="requestStatusChange({{ $course->id }}, 'restore')"
                                            class="tut-btn-accent px-3 py-1.5 text-xs"
                                        >
                                            Restore Publication
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center">
                                <p class="text-base font-bold text-tut-ink">Belum ada kelas yang ditemukan</p>
                                <p class="mt-1 text-xs text-tut-muted">
                                    Ubah kata kunci pencarian atau reset filter untuk melihat seluruh kelas.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($courses->hasPages())
        <div class="mt-6">
            {{ $courses->links() }}
        </div>
    @endif

    <p class="mt-4 text-xs text-tut-muted">
        Menampilkan {{ $courses->firstItem() ?? 0 }}–{{ $courses->lastItem() ?? 0 }} dari {{ $courses->total() }} kelas.
    </p>
</x-admin-shell>