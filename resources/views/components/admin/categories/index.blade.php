<?php

use App\Models\Category;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] #[Title('Taxonomy & Category Management | TUT.EDU')]
class extends Component
{
    use WithPagination;

    // SEARCH
    public string $search = '';

    // CATEGORY FORM
    public string $name = '';
    public string $slug = '';
    public string $description = '';

    // CREATE MODAL
    public bool $showCreateModal = false;

    // EDIT MODAL
    public bool $showEditModal = false;

    #[Locked]
    public ?int $editingCategoryId = null;

    // DELETE MODAL
    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingCategoryId = null;

    // AUTHORIZATION
    public function mount(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    // AUTO GENERATE SLUG
    public function updatedName(string $value): void
    {
        $this->slug = Str::slug($value);
    }

    // OPEN CREATE MODAL
    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->resetValidation();

        $this->reset([
            'name',
            'slug',
            'description',
        ]);

        $this->showCreateModal = true;
    }

    // CLOSE CREATE MODAL
    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;

        $this->reset([
            'name',
            'slug',
            'description',
        ]);

        $this->resetValidation();
    }

    // CREATE CATEGORY
    public function createCategory(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->name = trim($this->name);
        $rawSlug = trim($this->slug);
        $this->slug = Str::slug($rawSlug !== '' ? $rawSlug : $this->name);
        $this->description = trim($this->description);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'slug' => ['required', 'string', 'max:120', Rule::unique('categories', 'slug')],
            'description' => ['nullable', 'string'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'slug.required' => 'Slug wajib diisi.',
            'slug.unique' => 'Slug sudah digunakan.',
            'slug.max' => 'Slug maksimal 120 karakter.',
        ]);

        DB::transaction(function () use ($validated): void {
            Category::create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] !== '' ? $validated['description'] : null,
            ]);
        });

        $this->closeCreateModal();

        session()->flash('success', 'Kategori berhasil ditambahkan.');
    }

    // OPEN EDIT MODAL
    public function openEditModal(int $id): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $category = Category::findOrFail($id);

        $this->resetValidation();

        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->slug = $category->slug;
        $this->description = $category->description ?? '';

        $this->showEditModal = true;
    }

    // CLOSE EDIT MODAL
    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingCategoryId = null;

        $this->reset([
            'name',
            'slug',
            'description',
        ]);

        $this->resetValidation();
    }

    // UPDATE CATEGORY
    public function updateCategory(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);
        abort_unless($this->editingCategoryId !== null, 404);

        $category = Category::findOrFail($this->editingCategoryId);

        $this->name = trim($this->name);
        $rawSlug = trim($this->slug);
        $this->slug = Str::slug($rawSlug !== '' ? $rawSlug : $this->name);
        $this->description = trim($this->description);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'slug' => ['required', 'string', 'max:120', Rule::unique('categories', 'slug')->ignore($category->id)],
            'description' => ['nullable', 'string'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'slug.required' => 'Slug wajib diisi.',
            'slug.unique' => 'Slug sudah digunakan.',
            'slug.max' => 'Slug maksimal 120 karakter.',
        ]);

        DB::transaction(function () use ($category, $validated): void {
            $category->update([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] !== '' ? $validated['description'] : null,
            ]);
        });

        $this->closeEditModal();

        session()->flash('success', 'Kategori berhasil diperbarui.');
    }

    // OPEN DELETE MODAL
    public function openDeleteModal(int $id): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $category = Category::findOrFail($id);

        $this->deletingCategoryId = $category->id;

        $this->showDeleteModal = true;
    }

    // CLOSE DELETE MODAL
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingCategoryId = null;
    }

    // DELETE CATEGORY
    public function deleteCategory(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        abort_unless($this->deletingCategoryId !== null, 404);

        $deleted = DB::transaction(function (): bool {
            $lockedCategory = Category::whereKey($this->deletingCategoryId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCategory->courses()->exists()) {
                return false;
            }

            $lockedCategory->delete();

            return true;
        });

        $this->closeDeleteModal();

        if (! $deleted) {
            session()->flash(
                'error',
                'Kategori tidak dapat dihapus karena masih digunakan oleh kelas.'
            );

            return;
        }

        session()->flash('success', 'Kategori berhasil dihapus.');
    }

    // RENDER
    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $categories = Category::query()
            ->when(trim($this->search) !== '', function ($query) {
                $escapedSearch = addcslashes(trim($this->search), '%_\\');

                $query->where(function ($subQuery) use ($escapedSearch) {
                    $subQuery->where('name', 'like', "%{$escapedSearch}%")
                        ->orWhere('slug', 'like', "%{$escapedSearch}%");
                });
            })
            ->withCount('courses')
            ->orderBy('name')
            ->paginate(10);

        return view('components.admin.categories.index', [
            'categories' => $categories,
            'totalCategories' => Category::count(),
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
                Taxonomy &amp; Category Management
            </h1>
            <p class="mt-1 text-sm text-tut-muted">
                Kelola taksonomi dan kategori untuk mengorganisasi seluruh kelas di TUT.EDU.
            </p>
        </div>

        <button
            wire:click="openCreateModal"
            type="button"
            class="tut-btn-primary shrink-0 px-5 py-2.5"
        >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span>Add Category</span>
        </button>
    </header>

    {{-- FLASH ALERTS --}}
    @if (session()->has('success'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="mb-6 flex items-center gap-2.5 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-sm font-medium text-tut-danger">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- STATS & SEARCH BAR --}}
    <section class="mb-6 grid gap-4 md:grid-cols-12">
        <div class="tut-card flex items-center justify-between p-5 md:col-span-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">Total Categories</p>
                <p class="mt-1.5 font-mono text-3xl font-bold text-tut-primary">{{ $totalCategories }}</p>
            </div>
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-tut-primary-soft text-tut-primary">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" />
                </svg>
            </div>
        </div>

        <div class="tut-card flex items-center p-5 md:col-span-8">
            <div class="relative w-full">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-tut-muted">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                </span>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama atau slug kategori..."
                    class="tut-input pl-10"
                >
            </div>
        </div>
    </section>

    {{-- CATEGORY TABLE --}}
    <section class="tut-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[800px] text-left text-sm">
                <thead class="border-b border-tut-border bg-tut-surface-subtle/70 text-xs font-semibold uppercase tracking-wider text-tut-muted">
                    <tr>
                        <th class="px-5 py-3.5">No.</th>
                        <th class="px-5 py-3.5">Category</th>
                        <th class="px-5 py-3.5">Slug</th>
                        <th class="px-5 py-3.5">Description</th>
                        <th class="px-5 py-3.5">Classes</th>
                        <th class="px-5 py-3.5">Created At</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-tut-border">
                    @forelse ($categories as $index => $category)
                        <tr wire:key="category-{{ $category->id }}" class="transition-colors hover:bg-tut-background/70">
                            <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                {{ ($categories->firstItem() ?? 0) + $loop->index }}
                            </td>

                            <td class="px-5 py-3.5 font-semibold text-tut-ink">
                                {{ $category->name }}
                            </td>

                            <td class="px-5 py-3.5">
                                <span class="rounded-md bg-tut-surface-subtle px-2 py-0.5 font-mono text-xs text-tut-ink-soft">
                                    {{ $category->slug }}
                                </span>
                            </td>

                            <td class="max-w-xs px-5 py-3.5 text-xs text-tut-muted">
                                <p class="line-clamp-2">{{ $category->description ?: '-' }}</p>
                            </td>

                            <td class="px-5 py-3.5">
                                <span class="tut-badge-primary font-mono text-xs">
                                    {{ $category->courses_count }}
                                </span>
                            </td>

                            <td class="px-5 py-3.5 font-mono text-xs text-tut-muted">
                                {{ $category->created_at?->format('d M Y') ?? '-' }}
                            </td>

                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        wire:click="openEditModal({{ $category->id }})"
                                        type="button"
                                        class="tut-btn-secondary px-3 py-1.5 text-xs"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        wire:click="openDeleteModal({{ $category->id }})"
                                        type="button"
                                        class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-12 text-center">
                                <p class="text-base font-bold text-tut-ink">Kategori belum ditemukan</p>
                                <p class="mt-1 text-xs text-tut-muted">
                                    Tambahkan kategori baru atau gunakan kata kunci pencarian yang lain.
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($categories->hasPages())
        <div class="mt-6">
            {{ $categories->links() }}
        </div>
    @endif

    <p class="mt-4 text-xs text-tut-muted">
        Menampilkan {{ $categories->firstItem() ?? 0 }}–{{ $categories->lastItem() ?? 0 }} dari {{ $categories->total() }} kategori.
    </p>

    {{-- CREATE CATEGORY MODAL --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/50 px-4 py-8 backdrop-blur-xs">
            <div class="my-auto w-full max-w-lg overflow-hidden rounded-tut-lg border border-tut-border bg-tut-surface shadow-2xl">
                <div class="flex items-center justify-between border-b border-tut-border px-6 py-4">
                    <div>
                        <span class="tut-eyebrow">Taxonomy</span>
                        <h2 class="mt-0.5 text-lg font-bold text-tut-ink">Add New Category</h2>
                    </div>
                    <button
                        wire:click="closeCreateModal"
                        type="button"
                        class="rounded-lg p-1.5 text-tut-muted transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                        aria-label="Tutup modal"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="createCategory" class="space-y-4 p-6">
                    <div>
                        <label for="create-category-name" class="tut-label">Category Name *</label>
                        <input
                            id="create-category-name"
                            type="text"
                            wire:model="name"
                            placeholder="Contoh: Web Development"
                            class="tut-input"
                        >
                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="create-category-slug" class="tut-label">Slug *</label>
                        <input
                            id="create-category-slug"
                            type="text"
                            wire:model="slug"
                            placeholder="web-development"
                            class="tut-input font-mono text-xs"
                        >
                        @error('slug')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-[11px] text-tut-muted">
                            Slug dibuat otomatis berdasarkan nama kategori dan bisa disesuaikan manual.
                        </p>
                    </div>

                    <div>
                        <label for="create-category-description" class="tut-label">Description</label>
                        <textarea
                            id="create-category-description"
                            wire:model="description"
                            rows="3"
                            placeholder="Jelaskan cakupan kategori ini..."
                            class="tut-input resize-y"
                        ></textarea>
                        @error('description')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2.5 border-t border-tut-border pt-4 sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeCreateModal" class="tut-btn-secondary">
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="createCategory"
                            class="tut-btn-primary"
                        >
                            <span wire:loading.remove wire:target="createCategory">Save Category</span>
                            <span wire:loading wire:target="createCategory">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- EDIT CATEGORY MODAL --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-slate-950/50 px-4 py-8 backdrop-blur-xs">
            <div class="my-auto w-full max-w-lg overflow-hidden rounded-tut-lg border border-tut-border bg-tut-surface shadow-2xl">
                <div class="flex items-center justify-between border-b border-tut-border px-6 py-4">
                    <div>
                        <span class="tut-eyebrow">Taxonomy</span>
                        <h2 class="mt-0.5 text-lg font-bold text-tut-ink">Edit Category</h2>
                    </div>
                    <button
                        wire:click="closeEditModal"
                        type="button"
                        class="rounded-lg p-1.5 text-tut-muted transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                        aria-label="Tutup modal"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="updateCategory" class="space-y-4 p-6">
                    <div>
                        <label for="edit-category-name" class="tut-label">Category Name *</label>
                        <input
                            id="edit-category-name"
                            type="text"
                            wire:model="name"
                            placeholder="Category name"
                            class="tut-input"
                        >
                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="edit-category-slug" class="tut-label">Slug *</label>
                        <input
                            id="edit-category-slug"
                            type="text"
                            wire:model="slug"
                            placeholder="category-slug"
                            class="tut-input font-mono text-xs"
                        >
                        @error('slug')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-[11px] text-tut-muted">
                            Slug otomatis mengikuti nama kategori dan bisa diedit manual.
                        </p>
                    </div>

                    <div>
                        <label for="edit-category-description" class="tut-label">Description</label>
                        <textarea
                            id="edit-category-description"
                            wire:model="description"
                            rows="3"
                            placeholder="Jelaskan kategori ini..."
                            class="tut-input resize-y"
                        ></textarea>
                        @error('description')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-col-reverse gap-2.5 border-t border-tut-border pt-4 sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeEditModal" class="tut-btn-secondary">
                            Cancel
                        </button>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="updateCategory"
                            class="tut-btn-primary"
                        >
                            <span wire:loading.remove wire:target="updateCategory">Save Changes</span>
                            <span wire:loading wire:target="updateCategory">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- DELETE CATEGORY MODAL --}}
    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 px-4 py-8 backdrop-blur-xs">
            <div class="w-full max-w-md overflow-hidden rounded-tut-lg border border-tut-border bg-tut-surface p-6 shadow-2xl">
                <div class="flex items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-tut-danger-soft text-tut-danger">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                    </div>

                    <div>
                        <h2 class="text-lg font-bold text-tut-ink">Delete Category?</h2>
                        <p class="mt-1 text-sm leading-relaxed text-tut-muted">
                            Apakah kamu yakin ingin menghapus kategori ini? Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>
                </div>

                <div class="mt-4 rounded-xl border border-amber-200 bg-tut-warning-soft/75 px-4 py-3 text-xs font-medium text-tut-warning">
                    Kategori yang masih digunakan oleh kelas tidak dapat dihapus.
                </div>

                <div class="mt-6 flex flex-col-reverse gap-2.5 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="closeDeleteModal" class="tut-btn-secondary">
                        Cancel
                    </button>

                    <button
                        type="button"
                        wire:click="deleteCategory"
                        wire:loading.attr="disabled"
                        wire:target="deleteCategory"
                        class="tut-btn-danger"
                    >
                        <span wire:loading.remove wire:target="deleteCategory">Yes, Delete</span>
                        <span wire:loading wire:target="deleteCategory">Deleting...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</x-admin-shell>