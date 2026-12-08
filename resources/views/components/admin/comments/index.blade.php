<?php

use App\Models\Comment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Community Content Moderation | TUT.EDU')]
class extends Component {
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $sortOrder = 'latest';

    #[Locked]
    public ?int $confirmingCommentId = null;

    #[Locked]
    public string $confirmingAction = '';

    public function mount(): void
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSortOrder(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);

        $this->search = '';
        $this->statusFilter = 'all';
        $this->sortOrder = 'latest';
        $this->resetPage();
    }

    public function requestModeration(int $commentId, string $action): void
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);

        if (! in_array($action, ['hide', 'restore'], true)) {
            session()->flash('error', 'Tindakan moderasi komentar tidak valid.');

            return;
        }

        $comment = Comment::with([
            'user:id,name,username',
            'course:id,title,course_type',
        ])->find($commentId);

        if ($comment === null) {
            session()->flash('error', 'Komentar tidak ditemukan atau sudah dihapus.');

            return;
        }

        if (! $this->canTransitionStatus($comment, $action)) {
            return;
        }

        $this->confirmingCommentId = $comment->id;
        $this->confirmingAction = $action;
    }

    public function cancelModeration(): void
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);

        $this->confirmingCommentId = null;
        $this->confirmingAction = '';
    }

    public function confirmModeration(): void
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);

        if ($this->confirmingCommentId === null || ! in_array($this->confirmingAction, ['hide', 'restore'], true)) {
            session()->flash('error', 'Tidak ada tindakan moderasi yang dikonfirmasi.');
            $this->cancelModeration();

            return;
        }

        $commentId = $this->confirmingCommentId;
        $action = $this->confirmingAction;

        $result = DB::transaction(function () use ($commentId, $action): ?Comment {
            $lockedComment = Comment::whereKey($commentId)
                ->lockForUpdate()
                ->first();

            if ($lockedComment === null) {
                session()->flash('error', 'Komentar tidak ditemukan atau sudah tidak tersedia.');

                return null;
            }

            if (! $this->canTransitionStatus($lockedComment, $action)) {
                return null;
            }

            $lockedComment->update([
                'status' => $action === 'hide' ? 'hidden' : 'visible',
            ]);

            return $lockedComment;
        });

        if ($result !== null) {
            session()->flash(
                'success',
                $action === 'hide'
                    ? 'Komentar berhasil disembunyikan dan tidak lagi tampil di halaman publik.'
                    : 'Komentar berhasil dipulihkan dan kembali tampil di halaman publik.'
            );
        }

        $this->cancelModeration();
    }

    private function canTransitionStatus(Comment $comment, string $action): bool
    {
        if ($action === 'hide' && $comment->status !== 'visible') {
            session()->flash(
                'error',
                'Konflik moderasi: hanya komentar berstatus visible yang dapat disembunyikan (status saat ini: ' . strtoupper($comment->status) . ').'
            );

            return false;
        }

        if ($action === 'restore' && $comment->status !== 'hidden') {
            session()->flash(
                'error',
                'Konflik moderasi: hanya komentar berstatus hidden yang dapat dipulihkan (status saat ini: ' . strtoupper($comment->status) . ').'
            );

            return false;
        }

        return true;
    }

    public function render()
    {
        abort_unless(Auth::check() && Auth::user()?->role === 'admin', 403);

        $stats = Comment::query()
            ->selectRaw("
                COUNT(*) as total_all,
                SUM(CASE WHEN status = 'visible' THEN 1 ELSE 0 END) as total_visible,
                SUM(CASE WHEN status = 'hidden' THEN 1 ELSE 0 END) as total_hidden
            ")
            ->first();

        $search = trim($this->search);
        $statusFilter = in_array($this->statusFilter, ['visible', 'hidden'], true)
            ? $this->statusFilter
            : 'all';
        $sortOrder = $this->sortOrder === 'oldest' ? 'oldest' : 'latest';

        $commentsQuery = Comment::query()
            ->with([
                'user:id,name,username,role',
                'course:id,title,slug,course_type,status',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $escapedSearch = addcslashes($search, '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('comment', 'like', "%{$escapedSearch}%")
                        ->orWhereHas('user', function ($userQuery) use ($escapedSearch) {
                            $userQuery->where('name', 'like', "%{$escapedSearch}%")
                                ->orWhere('username', 'like', "%{$escapedSearch}%");
                        })
                        ->orWhereHas('course', function ($courseQuery) use ($escapedSearch) {
                            $courseQuery->where('title', 'like', "%{$escapedSearch}%");
                        });
                });
            })
            ->when($statusFilter !== 'all', function ($query) use ($statusFilter) {
                $query->where('status', $statusFilter);
            });

        if ($sortOrder === 'oldest') {
            $commentsQuery->orderBy('created_at')->orderBy('id');
        } else {
            $commentsQuery->orderByDesc('created_at')->orderByDesc('id');
        }

        $comments = $commentsQuery->paginate(12);

        $confirmingComment = $this->confirmingCommentId !== null
            ? Comment::with(['user:id,name,username', 'course:id,title,course_type'])->find($this->confirmingCommentId)
            : null;

        return view('components.admin.comments.index', [
            'comments' => $comments,
            'totalAll' => (int) ($stats->total_all ?? 0),
            'totalVisible' => (int) ($stats->total_visible ?? 0),
            'totalHidden' => (int) ($stats->total_hidden ?? 0),
            'confirmingComment' => $confirmingComment,
            'hasActiveFilters' => $search !== '' || $statusFilter !== 'all' || $sortOrder !== 'latest',
        ]);
    }
};
?>

<x-admin-shell>
    {{-- HEADER --}}
    <header class="mb-7">
        <span class="tut-eyebrow">TUT.EDU Admin</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            Community Content Moderation
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Pantau seluruh komentar diskusi kelas, sembunyikan pelanggaran, dan pulihkan komentar yang layak secara aman.
        </p>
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
    @if ($confirmingComment !== null)
        <div
            class="mb-6 rounded-tut-card border {{ $confirmingAction === 'hide' ? 'border-red-300 bg-tut-danger-soft/75' : 'border-emerald-300 bg-tut-success-soft/75' }} p-5 shadow-tut-soft"
            role="dialog"
            aria-modal="true"
            aria-labelledby="confirm-moderation-heading"
        >
            <h2 id="confirm-moderation-heading" class="text-base font-bold text-tut-ink">
                {{ $confirmingAction === 'hide' ? 'Konfirmasi Sembunyikan Komentar' : 'Konfirmasi Pulihkan Komentar' }}
            </h2>

            <p class="mt-1.5 text-sm leading-relaxed text-tut-ink-soft">
                @if ($confirmingAction === 'hide')
                    Yakin ingin menyembunyikan komentar ini dari tampilan publik? Komentar tidak dihapus dari database dan dapat dipulihkan kembali kapan saja.
                @else
                    Yakin ingin memulihkan komentar ini agar kembali tampil pada diskusi kelas publik?
                @endif
            </p>

            <div class="mt-4 rounded-xl border border-tut-border bg-tut-surface p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-tut-border pb-2 text-xs text-tut-muted">
                    <span>
                        Penulis: <strong class="text-tut-ink">{{ $confirmingComment->user?->name ?? 'Pengguna' }}</strong>
                        @if (filled($confirmingComment->user?->username))
                            <span class="font-mono">({{ '@' . $confirmingComment->user->username }})</span>
                        @endif
                    </span>
                    <span>
                        Kelas: <strong class="text-tut-ink">{{ $confirmingComment->course?->title ?? 'Kelas' }}</strong>
                    </span>
                </div>
                <p class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-tut-ink-soft">
                    {{ Str::limit($confirmingComment->comment, 220) }}
                </p>
            </div>

            <div class="mt-4 flex flex-wrap gap-2.5">
                <button
                    type="button"
                    wire:click="confirmModeration"
                    wire:loading.attr="disabled"
                    class="{{ $confirmingAction === 'hide' ? 'tut-btn-danger' : 'tut-btn-primary' }} py-2 text-xs"
                >
                    {{ $confirmingAction === 'hide' ? 'Ya, Hide Comment' : 'Ya, Restore Comment' }}
                </button>

                <button
                    type="button"
                    wire:click="cancelModeration"
                    class="tut-btn-secondary py-2 text-xs"
                >
                    Batal
                </button>
            </div>
        </div>
    @endif

    {{-- SUMMARY STATS --}}
    <section class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Komentar</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-ink">{{ $totalAll }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Visible (Publik)</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-success">{{ $totalVisible }}</p>
        </div>

        <div class="tut-card p-5">
            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Hidden (Disembunyikan)</p>
            <p class="mt-2 font-mono text-3xl font-bold text-tut-danger">{{ $totalHidden }}</p>
        </div>
    </section>

    {{-- SEARCH, FILTER & SORT TOOLBAR --}}
    <section class="tut-card mb-6 p-5">
        <div class="grid gap-4 md:grid-cols-12 md:items-end">
            <div class="md:col-span-5">
                <label for="comment-search" class="tut-label">Cari Komentar, Pengguna, atau Kelas</label>
                <input
                    id="comment-search"
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Isi komentar, nama, username, atau judul kelas..."
                    class="tut-input"
                >
            </div>

            <div class="grid grid-cols-2 gap-3 md:col-span-5">
                <div>
                    <label for="comment-status-filter" class="tut-label">Status Moderasi</label>
                    <select id="comment-status-filter" wire:model.live="statusFilter" class="tut-input">
                        <option value="all">Semua Komentar</option>
                        <option value="visible">Visible</option>
                        <option value="hidden">Hidden</option>
                    </select>
                </div>

                <div>
                    <label for="comment-sort-order" class="tut-label">Urutkan</label>
                    <select id="comment-sort-order" wire:model.live="sortOrder" class="tut-input">
                        <option value="latest">Terbaru</option>
                        <option value="oldest">Terlama</option>
                    </select>
                </div>
            </div>

            <div class="md:col-span-2">
                <button
                    type="button"
                    wire:click="resetFilters"
                    @disabled(! $hasActiveFilters)
                    class="{{ $hasActiveFilters ? 'tut-btn-accent' : 'tut-btn-secondary' }} w-full py-2.5 text-xs"
                >
                    Reset Filter
                </button>
            </div>
        </div>
    </section>

    {{-- COMMENTS LIST --}}
    <section class="space-y-4">
        @forelse ($comments as $commentItem)
            @php
                $isVisible = $commentItem->status === 'visible';
                $isLongComment = mb_strlen($commentItem->comment) > 280;
            @endphp

            <article wire:key="moderation-comment-{{ $commentItem->id }}" class="tut-card p-5 sm:p-6">
                <div class="flex flex-col justify-between gap-4 border-b border-tut-border pb-4 md:flex-row md:items-start">
                    <div class="min-w-0 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($isVisible)
                                <span class="inline-flex rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold uppercase text-tut-success">
                                    Visible
                                </span>
                            @else
                                <span class="inline-flex rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold uppercase text-tut-danger">
                                    Hidden
                                </span>
                            @endif

                            @if ($commentItem->course)
                                @if ($commentItem->course->course_type === 'official')
                                    <x-official-badge :course="$commentItem->course" />
                                @else
                                    <span class="tut-badge-neutral text-[11px]">Community</span>
                                @endif
                            @endif

                            <span class="text-xs text-tut-muted">
                                {{ $commentItem->created_at?->format('d M Y, H:i') ?? '-' }}
                                @if ($commentItem->created_at)
                                    · {{ $commentItem->created_at->diffForHumans() }}
                                @endif
                            </span>
                        </div>

                        <h2 class="text-base font-bold text-tut-ink">
                            {{ $commentItem->course?->title ?? 'Kelas Tidak Tersedia' }}
                        </h2>

                        <p class="text-xs text-tut-muted">
                            Oleh:
                            <strong class="font-semibold text-tut-ink">
                                {{ $commentItem->user?->name ?? 'Pengguna TUT.EDU' }}
                            </strong>
                            @if (filled($commentItem->user?->username))
                                <span class="font-mono text-tut-primary">({{ '@' . $commentItem->user->username }})</span>
                            @endif
                        </p>
                    </div>

                    <div class="shrink-0">
                        @if ($isVisible)
                            <button
                                type="button"
                                wire:click="requestModeration({{ $commentItem->id }}, 'hide')"
                                class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3.5 py-2 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                            >
                                Hide Comment
                            </button>
                        @else
                            <button
                                type="button"
                                wire:click="requestModeration({{ $commentItem->id }}, 'restore')"
                                class="tut-btn-accent px-3.5 py-2 text-xs"
                            >
                                Restore Comment
                            </button>
                        @endif
                    </div>
                </div>

                <div class="mt-4" @if ($isLongComment) x-data="{ expanded: false }" @endif>
                    @if ($isLongComment)
                        <p x-show="!expanded" class="whitespace-pre-line break-words text-sm leading-relaxed text-tut-ink-soft">{{ Str::limit($commentItem->comment, 280) }}</p>
                        <p x-show="expanded" x-cloak class="whitespace-pre-line break-words text-sm leading-relaxed text-tut-ink-soft">{{ $commentItem->comment }}</p>

                        <button
                            type="button"
                            @click="expanded = !expanded"
                            class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-tut-primary hover:underline"
                        >
                            <span x-show="!expanded">Lihat isi lengkap &rarr;</span>
                            <span x-show="expanded" x-cloak>Tampilkan ringkas &uarr;</span>
                        </button>
                    @else
                        <p class="whitespace-pre-line break-words text-sm leading-relaxed text-tut-ink-soft">{{ $commentItem->comment }}</p>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                <h2 class="text-base font-bold text-tut-ink">Tidak ada komentar ditemukan</h2>
                <p class="mt-1 text-xs text-tut-muted">
                    @if ($hasActiveFilters)
                        Tidak ada komentar yang sesuai dengan pencarian atau filter yang dipilih.
                    @else
                        Belum ada komentar diskusi komunitas yang masuk.
                    @endif
                </p>
            </div>
        @endforelse
    </section>

    @if ($comments->hasPages())
        <div class="mt-6">
            {{ $comments->links() }}
        </div>
    @endif
</x-admin-shell>