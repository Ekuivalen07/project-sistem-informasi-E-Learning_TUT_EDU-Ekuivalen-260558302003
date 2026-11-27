<?php

use App\Models\Course;
use App\Services\CourseApprovalService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Curated Class Review Desk | TUT.EDU')]
class extends Component {
    use WithPagination;

    public function mount(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }

    public function approve(int $courseId, CourseApprovalService $approvalService): void
    {
        $admin = Auth::user();
        abort_unless($admin?->role === 'admin', 403);

        try {
            $approvedCourse = $approvalService->approveAndPublish($courseId, (int) $admin->id);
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
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $courses = Course::with([
            'creator:id,name,username,role',
            'category:id,name',
            'submissions' => fn ($query) => $query->where('status', 'pending')->latest('id'),
        ])
            ->where('course_type', 'community')
            ->where('status', 'pending')
            ->latest('updated_at')
            ->paginate(10);

        return view('components.admin.courses.review', [
            'courses' => $courses,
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
                Curated Class Review Desk
            </h1>
            <p class="mt-1 text-sm text-tut-muted">
                Antrean pemeriksaan kelas komunitas sebelum keputusan publikasi dilakukan.
            </p>
        </div>

        <div class="flex shrink-0 items-center gap-3">
            <div class="inline-flex items-center gap-2.5 rounded-xl border border-amber-200 bg-tut-warning-soft/70 px-4 py-2">
                <span class="h-2 w-2 rounded-full {{ $courses->total() > 0 ? 'bg-tut-warning animate-pulse' : 'bg-tut-success' }}"></span>
                <span class="font-mono text-xs font-bold text-tut-ink">{{ $courses->total() }}</span>
                <span class="text-xs font-medium text-tut-ink-soft">Menunggu Review</span>
            </div>

            <a href="{{ route('admin.courses.history') }}" class="tut-btn-secondary py-2 text-xs">
                Riwayat Review &rarr;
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

    {{-- PENDING COURSES QUEUE --}}
    <section class="space-y-5">
        @forelse ($courses as $course)
            @php
                $latestSubmission = $course->submissions->first();
                $submittedAt = $latestSubmission?->created_at ?? $course->updated_at ?? $course->created_at;
            @endphp

            <article wire:key="pending-course-{{ $course->id }}" class="tut-card p-5 sm:p-6">
                <div class="flex flex-col justify-between gap-6 lg:flex-row">
                    <div class="flex min-w-0 flex-1 flex-col gap-5 sm:flex-row">
                        <div class="aspect-[16/10] w-full shrink-0 overflow-hidden rounded-xl border border-tut-border bg-tut-primary-soft sm:aspect-auto sm:h-40 sm:w-52">
                            @if ($course->thumbnail)
                                <img
                                    src="{{ asset('storage/' . $course->thumbnail) }}"
                                    alt="Thumbnail {{ $course->title }}"
                                    class="h-full w-full object-cover"
                                >
                            @else
                                <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-2xl font-bold text-tut-accent">
                                    &lt;/&gt;
                                </div>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1 rounded-full bg-tut-warning-soft px-2.5 py-0.5 text-[11px] font-semibold uppercase text-tut-warning">
                                    Pending Review
                                </span>
                                <span class="tut-badge-primary text-[11px]">
                                    {{ $course->category?->name ?? 'Tanpa kategori' }}
                                </span>
                                <span class="tut-badge-neutral text-[11px] capitalize">
                                    {{ $course->level }}
                                </span>
                            </div>

                            <h2 class="mt-3 text-xl font-bold tracking-tight text-tut-ink">
                                {{ $course->title }}
                            </h2>

                            <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-tut-muted">
                                <span>
                                    Diajukan oleh:
                                    @if ($course->creator && filled($course->creator->username))
                                        <a href="{{ route('profile.show', ['username' => $course->creator->username]) }}" class="font-semibold text-tut-primary hover:underline">
                                            {{ $course->creator->name }}
                                        </a>
                                    @else
                                        <strong class="font-semibold text-tut-ink">{{ $course->creator?->name ?? 'Pengguna tidak ditemukan' }}</strong>
                                    @endif
                                </span>
                                <span class="text-tut-border-strong">·</span>
                                <span class="font-mono">{{ $submittedAt?->format('d M Y, H:i') ?? '-' }}</span>
                            </div>

                            <p class="mt-3 line-clamp-3 whitespace-pre-line text-sm leading-relaxed text-tut-ink-soft">{{ $course->description }}</p>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap gap-2.5 lg:w-52 lg:flex-col">
                        <a
                            href="{{ route('admin.courses.show-review', ['course' => $course->id]) }}"
                            class="tut-btn-primary flex-1 py-2.5 text-xs lg:flex-none"
                        >
                            Review Course &rarr;
                        </a>

                        <button
                            type="button"
                            wire:click="approve({{ $course->id }})"
                            wire:confirm="Setujui kelas '{{ $course->title }}'? Setelah disetujui, kelas akan langsung dipublikasikan ke katalog TUT.EDU."
                            wire:loading.attr="disabled"
                            wire:target="approve({{ $course->id }})"
                            class="tut-btn-accent flex-1 py-2.5 text-xs lg:flex-none"
                        >
                            <span wire:loading.remove wire:target="approve({{ $course->id }})">Approve &amp; Publish ✓</span>
                            <span wire:loading wire:target="approve({{ $course->id }})">Memproses...</span>
                        </button>

                        <a
                            href="{{ route('admin.courses.show-review', ['course' => $course->id]) }}"
                            class="inline-flex flex-1 items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-2.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100 lg:flex-none"
                        >
                            Reject with Feedback &rarr;
                        </a>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tut-success-soft text-tut-success">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <h2 class="mt-4 text-lg font-bold text-tut-ink">Semua sudah diperiksa!</h2>
                <p class="mt-1 text-sm text-tut-muted">
                    Belum ada pengajuan kelas komunitas yang menunggu review saat ini.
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