<?php

use App\Models\Category;
use App\Models\Course;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts.app')] #[Title('Buat Kelas | TUT.EDU')]
class extends Component {
    use WithFileUploads;

    public string $title = '';
    public string $category_id = '';
    public string $description = '';
    public string $level = 'beginner';
    public $thumbnail = null;

    protected function rules(): array
    {
        return [
            'title' => 'required|string|max:200',
            'category_id' => 'required|exists:categories,id',
            'description' => 'required|string|max:5000',
            'level' => 'required|in:beginner,intermediate,advanced',
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
        ];
    }

    public function save()
    {
        $validated = $this->validate();

        $slug = Str::slug($validated['title']);
        $baseSlug = $slug;
        $number = 1;

        while (Course::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $number++;
        }

        $thumbnailPath = null;

        if ($this->thumbnail) {
            $thumbnailPath = $this->thumbnail
                ->store('course-thumbnails', 'public');
        }

        // Simpan kelas dan ambil hasilnya ke variabel $course.
        $course = Course::create([
            'creator_id' => Auth::id(),
            'category_id' => $validated['category_id'],
            'title' => $validated['title'],
            'slug' => $slug,
            'description' => $validated['description'],
            'level' => $validated['level'],
            'course_type' => 'community',
            'status' => 'draft',
            'thumbnail' => $thumbnailPath,
        ]);

        session()->flash(
            'success',
            'Kelas berhasil dibuat sebagai draft. Lengkapi materi kelas sebelum mengajukannya.'
        );

        return $this->redirectRoute(
            'courses.curriculum',
            ['course' => $course->id],
            navigate: true
        );
    }

    public function render()
    {
        return view('components.courses.create', [
            'categories' => Category::orderBy('name')->get(),
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-8 sm:py-10">
        {{-- BACK LINK --}}
        <a
            href="{{ route('courses.my-classes') }}"
            class="mb-6 inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke My Classes</span>
        </a>

        <div class="grid items-start gap-8 lg:grid-cols-12">
            {{-- MAIN FORM --}}
            <section class="tut-card p-6 sm:p-8 lg:col-span-8">
                <span class="tut-eyebrow">Creator Studio · Langkah 1 dari 3</span>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                    Bagikan Ilmu Kamu
                </h1>
                <p class="mt-2 text-sm leading-relaxed text-tut-muted">
                    Buat kelas IT berdasarkan pengalamanmu dan bagikan kepada komunitas TUT.EDU. Kelas disimpan sebagai draf terlebih dahulu sebelum diajukan ke admin.
                </p>

                @if (session('success'))
                    <div class="mt-5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                        {{ session('success') }}
                    </div>
                @endif

                <form wire:submit="save" class="mt-7 space-y-5">
                    <div>
                        <label for="title" class="tut-label">Judul Kelas *</label>
                        <input
                            id="title"
                            type="text"
                            wire:model="title"
                            placeholder="Contoh: Belajar Laravel untuk Pemula"
                            class="tut-input"
                        >
                        @error('title')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="category_id" class="tut-label">Kategori *</label>
                            <select id="category_id" wire:model="category_id" class="tut-input">
                                <option value="">Pilih kategori</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="level" class="tut-label">Tingkat Kesulitan *</label>
                            <select id="level" wire:model="level" class="tut-input">
                                <option value="beginner">Pemula</option>
                                <option value="intermediate">Menengah</option>
                                <option value="advanced">Lanjutan</option>
                            </select>
                            @error('level')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="description" class="tut-label">Deskripsi Kelas *</label>
                        <textarea
                            id="description"
                            wire:model="description"
                            rows="5"
                            placeholder="Jelaskan materi yang akan dipelajari peserta, prasyarat, serta hasil akhir setelah menyelesaikan kelas..."
                            class="tut-input resize-y leading-relaxed"
                        ></textarea>
                        @error('description')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="thumbnail" class="tut-label">Thumbnail Kelas (Opsional)</label>
                        <input
                            id="thumbnail"
                            type="file"
                            wire:model="thumbnail"
                            accept="image/*"
                            class="tut-input file:mr-3 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-tut-primary hover:file:bg-tut-primary/15"
                        >
                        <p class="mt-1.5 text-xs text-tut-muted">
                            Format gambar JPG, PNG, atau WEBP dengan rasio 16:9 yang direkomendasikan, maksimal 2 MB.
                        </p>

                        @error('thumbnail')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror

                        <div wire:loading wire:target="thumbnail" class="mt-2 text-xs font-semibold text-tut-primary">
                            Mengunggah gambar...
                        </div>

                        @if ($thumbnail)
                            <div class="mt-4">
                                <p class="mb-2 text-xs font-semibold text-tut-muted">Preview Thumbnail:</p>
                                <img
                                    src="{{ $thumbnail->temporaryUrl() }}"
                                    alt="Preview thumbnail kelas"
                                    class="max-h-56 rounded-xl border border-tut-border object-cover shadow-tut-xs"
                                >
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-tut-border pt-6">
                        <a href="{{ route('courses.my-classes') }}" class="tut-btn-secondary">
                            Batal
                        </a>

                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            class="tut-btn-primary px-6 py-3"
                        >
                            <span wire:loading.remove wire:target="save">Simpan Draft &amp; Lanjut ke Kurikulum &rarr;</span>
                            <span wire:loading wire:target="save">Menyimpan Draft...</span>
                        </button>
                    </div>
                </form>
            </section>

            {{-- SIDEBAR GUIDE --}}
            <aside class="space-y-5 lg:sticky lg:top-20 lg:col-span-4">
                <div class="tut-card p-6">
                    <span class="tut-eyebrow">Alur Publikasi</span>
                    <h2 class="mt-1.5 text-base font-bold text-tut-ink">
                        Cara Menerbitkan Kelasmu
                    </h2>

                    <ol class="mt-5 space-y-4 text-xs">
                        <li class="flex gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tut-primary font-mono text-[11px] font-bold text-white">1</span>
                            <div>
                                <p class="font-semibold text-tut-ink">Isi Informasi Dasar</p>
                                <p class="mt-0.5 leading-relaxed text-tut-muted">
                                    Judul, kategori, level kesulitan, deskripsi, dan thumbnail disimpan otomatis sebagai draft.
                                </p>
                            </div>
                        </li>

                        <li class="flex gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tut-primary-soft font-mono text-[11px] font-bold text-tut-primary">2</span>
                            <div>
                                <p class="font-semibold text-tut-ink">Susun Chapter, Lesson &amp; Kuis</p>
                                <p class="mt-0.5 leading-relaxed text-tut-muted">
                                    Tambahkan materi teks, embed YouTube, infografis, contoh kode, serta kuis evaluasi.
                                </p>
                            </div>
                        </li>

                        <li class="flex gap-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tut-primary-soft font-mono text-[11px] font-bold text-tut-primary">3</span>
                            <div>
                                <p class="font-semibold text-tut-ink">Ajukan Review Admin</p>
                                <p class="mt-0.5 leading-relaxed text-tut-muted">
                                    Setelah materi lengkap, ajukan kelas. Jika disetujui, kelas langsung tampil di katalog publik.
                                </p>
                            </div>
                        </li>
                    </ol>
                </div>

                <div class="rounded-tut-card border border-tut-primary/15 bg-tut-primary-soft/60 p-5 text-xs">
                    <p class="font-semibold text-tut-primary">Tips Kelas Berkualitas</p>
                    <p class="mt-1.5 leading-relaxed text-tut-ink-soft">
                        Gunakan judul yang spesifik, jelaskan target audiens di deskripsi, dan sertakan contoh kode atau video praktik agar mudah lolos review admin.
                    </p>
                </div>
            </aside>
        </div>
    </main>
</div>