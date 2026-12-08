<?php

use App\Models\Course;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Riwayat Review | TUT.EDU')]
class extends Component {
    use WithPagination;

    public string $statusFilter = 'all';
    public string $search = '';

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

    public function render()
    {
        $baseQuery = Course::query()
            ->where('course_type', 'community')
            ->whereIn('status', ['published', 'rejected'])
            ->whereHas('submissions', function ($query): void {
                $query->whereIn('status', ['approved', 'rejected']);
            });

        $totalPublished = (clone $baseQuery)
            ->where('status', 'published')
            ->count();

        $totalRejected = (clone $baseQuery)
            ->where('status', 'rejected')
            ->count();

        $courses = (clone $baseQuery)
            ->with([
                'creator:id,name,username',
                'category:id,name',
                'submissions' => fn ($query) => $query
                    ->whereIn('status', ['approved', 'rejected'])
                    ->with('reviewer:id,name')
                    ->latest('reviewed_at')
                    ->latest('id'),
            ])
            ->when($this->statusFilter !== 'all', function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('title', 'like', "%{$escapedSearch}%")
                        ->orWhereHas('creator', function ($creatorQuery) use ($escapedSearch) {
                            $creatorQuery->where('name', 'like', "%{$escapedSearch}%");
                        });
                });
            })
            ->latest('updated_at')
            ->paginate(10);

        return view('components.admin.courses.history', [
            'courses' => $courses,
            'totalPublished' => $totalPublished,
            'totalRejected' => $totalRejected,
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
                Riwayat Review Kelas
            </h1>
            <p class="mt-1 text-sm text-tut-muted">
                Lihat seluruh pengajuan kelas yang telah selesai diperiksa dan diputuskan.
            </p>
        </div>

        <a href="{{ route('admin.courses.review') }}" class="tut-btn-secondary shrink-0 py-2 text-xs">
            &larr; Kembali ke Review Queue
        </a>
    </header>

    @if (session('success'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- STATS --}}
    <section class="mb-6 grid gap-4 sm:grid-cols-2">
        <div class="tut-card flex items-center justify-between p-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Kelas Published</p>
                <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $totalPublished }}</p>
            </div>
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-success-soft text-tut-success">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
        </div>

        <div class="tut-card flex items-center justify-between p-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Kelas Rejected</p>
                <p class="mt-2 font-mono text-3xl font-bold text-tut-danger">{{ $totalRejected }}</p>
            </div>
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-danger-soft text-tut-danger">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
        </div>
    </section>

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
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari judul kelas atau nama pembuat..."
                    class="tut-input pl-10"
                >
            </div>

            <select wire:model.live="statusFilter" class="tut-input md:w-48">
                <option value="all">Semua Status</option>
                <option value="published">Published</option>
                <option value="rejected">Rejected</option>
            </select>
        </div>
    </section>

    {{-- HISTORY LIST --}}
    <div class="mb-4 flex items-center justify-between">
        <h2 class="text-base font-bold text-tut-ink">Daftar Riwayat</h2>
        <span class="font-mono text-xs text-tut-muted">{{ $courses->total() }} kelas ditemukan</span>
    </div>

    <section class="space-y-4">
        @forelse ($courses as $course)
            @php
                $latestSubmission = $course->submissions->first();
                $displayFeedback = $latestSubmission?->feedback ?: $course->rejection_reason;
            @endphp
            <article wire:key="history-course-{{ $course->id }}" class="tut-card p-5 sm:p-6">
                <div class="flex flex-col justify-between gap-5 md:flex-row">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($course->status === 'published')
                                <span class="inline-flex rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold uppercase text-tut-success">
                                    Published
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold uppercase text-tut-danger">
                                    Rejected
                                </span>
                            @endif

                            <span class="tut-badge-neutral text-[11px]">
                                {{ $course->category?->name ?? 'Tanpa kategori' }}
                            </span>

                            <span class="tut-badge-neutral text-[11px] capitalize">
                                {{ $course->level }}
                            </span>
                        </div>

                        <h3 class="mt-3 text-lg font-bold text-tut-ink sm:text-xl">
                            {{ $course->title }}
                        </h3>

                        <p class="mt-1.5 text-xs text-tut-muted">
                            Pembuat: <strong class="font-semibold text-tut-ink">{{ $course->creator?->name ?? 'Pengguna tidak ditemukan' }}</strong>
                            @if ($latestSubmission?->reviewer)
                                · Reviewer: <strong class="font-semibold text-tut-ink">{{ $latestSubmission->reviewer->name }}</strong>
                            @endif
                            · Diperbarui: <span class="font-mono">{{ ($latestSubmission?->reviewed_at ?? $course->updated_at)?->format('d M Y, H:i') ?? '-' }}</span>
                        </p>

                        @if ($course->status === 'rejected')
                            <div class="mt-4 rounded-xl border border-red-200 bg-tut-danger-soft/60 p-4 text-xs">
                                <p class="font-semibold text-tut-danger">Alasan Penolakan</p>
                                <p class="mt-1 whitespace-pre-line leading-relaxed text-tut-ink-soft">
                                    {{ $displayFeedback ?: 'Tidak ada alasan penolakan yang tercatat.' }}
                                </p>
                            </div>
                        @else
                            <p class="mt-3.5 text-xs font-semibold text-tut-success">
                                ✓ Kelas telah disetujui dan dipublikasikan ke katalog.
                            </p>
                        @endif
                    </div>

                    @if ($course->thumbnail)
                        <div class="shrink-0 md:w-48">
                            <img
                                src="{{ asset('storage/' . $course->thumbnail) }}"
                                alt="Thumbnail {{ $course->title }}"
                                class="h-36 w-full rounded-xl border border-tut-border object-cover"
                            >
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                <h2 class="text-base font-bold text-tut-ink">Tidak ada riwayat ditemukan</h2>
                <p class="mt-1 text-xs text-tut-muted">
                    Coba ubah kata kunci pencarian atau filter status.
                </p>
            </div>
        @endforelse

        @if ($courses->hasPages())
            <div class="pt-2">
                {{ $courses->links() }}
            </div>
        @endif
    </section>
</x-admin-shell>