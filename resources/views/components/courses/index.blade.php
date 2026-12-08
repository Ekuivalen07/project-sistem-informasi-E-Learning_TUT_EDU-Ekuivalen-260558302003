<?php

use App\Models\Category;
use App\Models\Course;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Explore Classes | TUT.EDU')]
class extends Component {
    use WithPagination;

    public string $search = '';
    public string $category = '';
    public string $level = '';
    public string $courseType = '';
    public string $rating = '';

    /**
     * Reset pagination ketika pencarian berubah.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination ketika kategori berubah.
     */
    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    /**
     * Reset pagination ketika tingkat kesulitan berubah.
     */
    public function updatedLevel(): void
    {
        $this->resetPage();
    }

    public function updatedCourseType(): void
    {
        $this->resetPage();
    }

    public function updatedRating(): void
    {
        $this->resetPage();
    }

    /**
     * Reset seluruh pencarian dan filter.
     */
    public function resetFilters(): void
    {
        $this->search = '';
        $this->category = '';
        $this->level = '';
        $this->courseType = '';
        $this->rating = '';

        $this->resetPage();
    }

    public function render()
    {
        $courses = Course::query()
            ->with(['category', 'creator'])
            ->withAvg('ratings', 'rating')
            ->withCount('ratings')
            ->where('status', 'published')
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('title', 'like', "%{$escapedSearch}%")
                        ->orWhere('description', 'like', "%{$escapedSearch}%");
                });
            })
            ->when($this->category !== '', function ($query) {
                $query->where('category_id', $this->category);
            })
            ->when($this->level !== '', function ($query) {
                $query->where('level', $this->level);
            })
            ->when($this->courseType !== '', function ($query) {
                $query->where('course_type', $this->courseType);
            })
            ->when($this->rating !== '', function ($query) {
                $query->whereIn('id', function ($subquery) {
                    $subquery->select('course_id')
                        ->from('ratings')
                        ->groupBy('course_id')
                        ->havingRaw('AVG(rating) >= ?', [$this->rating]);
                });
            })
            ->latest()
            ->paginate(9);

        return view('components.courses.index', [
            'courses' => $courses,
            'categories' => Category::orderBy('name')->get(),
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-8 sm:py-10">

        {{-- COMPACT HERO BANNER --}}
        <section class="tut-hero-surface relative overflow-hidden rounded-tut-lg p-6 text-white shadow-tut-card sm:p-8 lg:p-10">
            <div class="relative z-10 flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                <div class="max-w-2xl">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-accent ring-1 ring-inset ring-white/20 backdrop-blur-sm">
                        <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                        Course Library · Learn. Build. Share.
                    </span>

                    <h1 class="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">
                        Explore IT Classes
                    </h1>

                    <p class="mt-2.5 text-sm leading-relaxed text-white/85 sm:text-base">
                        Temukan kelas teknologi dari kurikulum Official TUT.EDU maupun kreator komunitas, pelajari keterampilan baru, dan bangun portofoliomu.
                    </p>
                </div>

                <div class="inline-flex w-fit items-center gap-3 rounded-xl bg-white/10 px-4 py-3 ring-1 ring-inset ring-white/20 backdrop-blur-sm">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-tut-accent font-mono text-sm font-bold text-tut-ink">
                        {{ $courses->total() }}
                    </div>
                    <div class="text-xs leading-tight">
                        <p class="font-semibold text-white">Kelas Tersedia</p>
                        <p class="mt-0.5 text-white/75">Siap dipelajari gratis</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- SEARCH & FILTER TOOLBAR --}}
        @php
            $hasActiveFilters = $search !== '' || $category !== '' || $level !== '' || $courseType !== '' || $rating !== '';
        @endphp

        <section class="tut-card mt-6 p-5 sm:p-6">
            {{-- SEARCH INPUT --}}
            <div>
                <label for="search" class="tut-label">Cari Kelas</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-tut-muted">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                        </svg>
                    </span>

                    <input
                        id="search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari HTML, Laravel, database, UI/UX..."
                        class="tut-input pl-10"
                    >
                </div>
            </div>

            {{-- FILTER GRID --}}
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {{-- CATEGORY --}}
                <div>
                    <label for="category" class="tut-label">Kategori</label>
                    <select id="category" wire:model.live="category" class="tut-input">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- LEVEL --}}
                <div>
                    <label for="level" class="tut-label">Tingkat Kesulitan</label>
                    <select id="level" wire:model.live="level" class="tut-input">
                        <option value="">Semua tingkat</option>
                        <option value="beginner">Pemula</option>
                        <option value="intermediate">Menengah</option>
                        <option value="advanced">Lanjutan</option>
                    </select>
                </div>

                {{-- COURSE TYPE --}}
                <div>
                    <label for="courseType" class="tut-label">Sumber Kelas</label>
                    <select id="courseType" wire:model.live="courseType" class="tut-input">
                        <option value="">Semua kelas</option>
                        <option value="official">Official TUT.EDU</option>
                        <option value="community">Community Class</option>
                    </select>
                </div>

                {{-- RATING --}}
                <div>
                    <label for="rating" class="tut-label">Rating Kelas</label>
                    <select id="rating" wire:model.live="rating" class="tut-input">
                        <option value="">Semua rating</option>
                        <option value="4">4 bintang ke atas</option>
                        <option value="3">3 bintang ke atas</option>
                        <option value="2">2 bintang ke atas</option>
                        <option value="1">1 bintang ke atas</option>
                    </select>
                </div>
            </div>

            {{-- TOOLBAR FOOTER --}}
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-tut-border pt-4">
                <div class="flex items-center gap-2 text-xs text-tut-muted">
                    <span wire:loading.remove class="font-medium">
                        Menampilkan <strong class="text-tut-ink">{{ $courses->total() }}</strong> kelas yang cocok
                    </span>
                    <span wire:loading class="inline-flex items-center gap-1.5 font-medium text-tut-primary">
                        <svg class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        Memperbarui katalog...
                    </span>
                </div>

                <button
                    type="button"
                    wire:click="resetFilters"
                    class="{{ $hasActiveFilters ? 'tut-btn-accent py-2 text-xs' : 'tut-btn-secondary py-2 text-xs' }}"
                >
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                    <span>Reset Filter</span>
                </button>
            </div>
        </section>

        {{-- COURSE LIST SECTION --}}
        <section class="mt-10">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <span class="tut-eyebrow">Course Library</span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-tut-ink">
                        Kelas untukmu
                    </h2>
                </div>

                <span class="font-mono text-xs font-medium text-tut-muted">
                    {{ $courses->total() }} kelas ditemukan
                </span>
            </div>

            {{-- EMPTY STATE --}}
            @if ($courses->isEmpty())
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tut-primary-soft text-tut-primary">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                        </svg>
                    </div>

                    <h3 class="mt-4 text-lg font-bold text-tut-ink">
                        Belum ada kelas yang cocok
                    </h3>

                    <p class="mx-auto mt-1.5 max-w-md text-sm text-tut-muted">
                        Coba ubah kata kunci pencarian atau longgarkan filter kategori, tingkat kesulitan, maupun rating.
                    </p>

                    <button
                        type="button"
                        wire:click="resetFilters"
                        class="tut-btn-primary mt-5"
                    >
                        Reset Filter
                    </button>
                </div>
            @else
                {{-- COURSE GRID --}}
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3" wire:loading.class="opacity-60 transition-opacity">
                    @foreach ($courses as $course)
                        <article
                            wire:key="course-{{ $course->id }}"
                            class="tut-card-interactive group flex flex-col overflow-hidden"
                        >
                            {{-- THUMBNAIL --}}
                            <a href="{{ route('courses.show', ['course' => $course->id]) }}" class="relative block aspect-[16/9] overflow-hidden bg-tut-primary-soft">
                                @if ($course->thumbnail)
                                    <img
                                        src="{{ asset('storage/' . $course->thumbnail) }}"
                                        alt="{{ $course->title }}"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                    >
                                @else
                                    <div class="tut-hero-surface flex h-full w-full items-center justify-center font-mono text-3xl font-bold text-tut-accent">
                                        &lt;/&gt;
                                    </div>
                                @endif

                                <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                                    <span class="rounded-full bg-tut-surface/95 px-2.5 py-0.5 text-[11px] font-semibold capitalize text-tut-ink shadow-sm backdrop-blur-sm">
                                        {{ $course->level }}
                                    </span>
                                </div>
                            </a>

                            {{-- COURSE INFO --}}
                            <div class="flex flex-1 flex-col p-5">
                                {{-- CATEGORY & RATING ROW --}}
                                <div class="flex items-center justify-between gap-2">
                                    <span class="tut-badge-primary truncate">
                                        {{ $course->category?->name ?? 'Tanpa kategori' }}
                                    </span>

                                    @if ($course->ratings_count > 0)
                                        <div class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-tut-ink">
                                            <svg class="h-3.5 w-3.5 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M10.868 2.884c-.321-.772-1.415-.772-1.736 0l-1.83 4.401-4.753.381c-.833.067-1.171 1.107-.536 1.651l3.62 3.102-1.106 4.637c-.194.813.691 1.456 1.405 1.02L10 15.591l4.069 2.485c.713.436 1.598-.207 1.404-1.02l-1.106-4.637 3.62-3.102c.635-.544.297-1.584-.536-1.65l-4.752-.382-1.831-4.401z" clip-rule="evenodd" />
                                            </svg>
                                            <span>{{ number_format($course->ratings_avg_rating, 1) }}</span>
                                            <span class="font-normal text-tut-muted">({{ $course->ratings_count }})</span>
                                        </div>
                                    @else
                                        <span class="shrink-0 text-xs text-tut-muted">Belum ada rating</span>
                                    @endif
                                </div>

                                {{-- TITLE --}}
                                <h3 class="mt-3 line-clamp-2 text-base font-bold leading-snug text-tut-ink">
                                    <a
                                        href="{{ route('courses.show', ['course' => $course->id]) }}"
                                        class="transition-colors hover:text-tut-primary"
                                    >
                                        {{ $course->title }}
                                    </a>
                                </h3>

                                {{-- DESCRIPTION --}}
                                <p class="mt-2 flex-1 text-sm leading-relaxed text-tut-muted">
                                    {{ \Illuminate\Support\Str::limit($course->description, 115) }}
                                </p>

                                {{-- CREATOR --}}
                                <div class="mt-4 border-t border-tut-border pt-4">
                                    <x-creator-attribution :course="$course" variant="card" />
                                </div>

                                {{-- CTA --}}
                                <a
                                    href="{{ route('courses.show', ['course' => $course->id]) }}"
                                    class="tut-btn-secondary mt-4 w-full group-hover:border-tut-primary/40 group-hover:bg-tut-primary group-hover:text-white"
                                >
                                    <span>Lihat Detail Kelas</span>
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                    </svg>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                {{-- PAGINATION --}}
                @if ($courses->hasPages())
                    <div class="mt-10 border-t border-tut-border pt-6">
                        {{ $courses->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- FOOTER --}}
        <footer class="mt-16 border-t border-tut-border pt-6">
            <div class="flex flex-col items-center justify-between gap-2 text-xs text-tut-muted sm:flex-row">
                <span class="font-semibold text-tut-ink">TUT<span class="text-tut-primary">.EDU</span></span>
                <p>&copy; {{ date('Y') }} TUT.EDU — Learn. Build. Share.</p>
            </div>
        </footer>

    </main>
</div>