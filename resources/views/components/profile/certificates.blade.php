<?php

use App\Models\Certificate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] #[Title('Sertifikat Kompetensi | TUT.EDU')]
class extends Component {
    use WithFileUploads;

    public string $title = '';

    public string $issuer = '';

    public string $issuedAt = '';

    public $certificateFile = null;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $confirmDeleteId = null;

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);
    }

    public function editCertificate(int $certificateId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $certificate = Certificate::findOrFail($certificateId);
        abort_unless((int) $certificate->user_id === (int) $user->id, 403);

        $this->resetValidation();
        $this->confirmDeleteId = null;
        $this->editingId = $certificate->id;
        $this->title = (string) $certificate->title;
        $this->issuer = (string) ($certificate->issuer ?? '');
        $this->issuedAt = $certificate->issued_at?->format('Y-m-d') ?? '';
        $this->certificateFile = null;
    }

    public function cancelEdit(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->title = '';
        $this->issuer = '';
        $this->issuedAt = '';
        $this->certificateFile = null;
    }

    public function saveCertificate(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->title = trim($this->title);
        $this->issuer = trim($this->issuer);

        $existingCertificate = null;
        if ($this->editingId !== null) {
            $existingCertificate = Certificate::findOrFail($this->editingId);
            abort_unless((int) $existingCertificate->user_id === (int) $user->id, 403);
        }

        $fileRules = [
            $existingCertificate === null ? 'required' : 'nullable',
            'file',
            'mimes:pdf,jpg,jpeg,png,webp',
            'mimetypes:application/pdf,image/jpeg,image/png,image/webp',
            'max:5120',
        ];

        $validated = $this->validate(
            [
                'title' => ['required', 'string', 'min:2', 'max:200'],
                'issuer' => ['required', 'string', 'min:2', 'max:150'],
                'issuedAt' => ['required', 'date', 'before_or_equal:today'],
                'certificateFile' => $fileRules,
            ],
            [
                'title.required' => 'Judul kompetensi wajib diisi.',
                'title.max' => 'Judul kompetensi maksimal 200 karakter.',
                'issuer.required' => 'Nama penerbit wajib diisi.',
                'issuer.max' => 'Nama penerbit maksimal 150 karakter.',
                'issuedAt.required' => 'Tanggal penerbitan wajib diisi.',
                'issuedAt.date' => 'Format tanggal penerbitan tidak valid.',
                'issuedAt.before_or_equal' => 'Tanggal penerbitan tidak boleh melebihi hari ini.',
                'certificateFile.required' => 'Dokumen sertifikat wajib diunggah.',
                'certificateFile.mimes' => 'Format file harus PDF, JPG, JPEG, PNG, atau WEBP.',
                'certificateFile.mimetypes' => 'Tipe MIME file harus PDF, JPG, PNG, atau WEBP yang valid.',
                'certificateFile.max' => 'Ukuran file sertifikat maksimal 5 MB.',
            ]
        );

        $oldFilePath = $existingCertificate?->file;
        $newFilePath = null;

        try {
            if ($this->certificateFile instanceof UploadedFile) {
                $newFilePath = $this->storeValidatedFile((int) $user->id, $this->certificateFile);
            }

            DB::transaction(function () use ($user, $existingCertificate, $validated, $newFilePath, $oldFilePath): void {
                if ($existingCertificate !== null) {
                    $existingCertificate->update([
                        'title' => $validated['title'],
                        'issuer' => $validated['issuer'],
                        'issued_at' => $validated['issuedAt'],
                        'file' => $newFilePath ?? $oldFilePath,
                    ]);
                } else {
                    Certificate::create([
                        'user_id' => $user->id,
                        'title' => $validated['title'],
                        'issuer' => $validated['issuer'],
                        'issued_at' => $validated['issuedAt'],
                        'file' => $newFilePath,
                        'created_at' => now(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            if ($newFilePath !== null) {
                $this->deleteFileSafely($newFilePath, (int) $user->id);
            }

            session()->flash('error', 'Terjadi kesalahan saat menyimpan sertifikat. Perubahan dibatalkan.');

            return;
        }

        if ($newFilePath !== null && $oldFilePath !== null && $oldFilePath !== $newFilePath) {
            $this->deleteFileSafely($oldFilePath, (int) $user->id, $existingCertificate?->id);
        }

        $isEdit = $existingCertificate !== null;
        $this->cancelEdit();

        session()->flash(
            'success',
            $isEdit
                ? 'Informasi sertifikat berhasil diperbarui.'
                : 'Sertifikat baru berhasil ditambahkan ke repositori.'
        );
    }

    public function confirmDelete(int $certificateId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $certificate = Certificate::findOrFail($certificateId);
        abort_unless((int) $certificate->user_id === (int) $user->id, 403);

        $this->confirmDeleteId = $certificate->id;
    }

    public function cancelDelete(): void
    {
        $this->confirmDeleteId = null;
    }

    public function deleteCertificate(int $certificateId): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $certificate = Certificate::findOrFail($certificateId);
        abort_unless((int) $certificate->user_id === (int) $user->id, 403);

        $filePath = $certificate->file;
        $deletedId = $certificate->id;

        try {
            DB::transaction(function () use ($certificate): void {
                $certificate->delete();
            });
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal menghapus sertifikat. Silakan coba lagi.');

            return;
        }

        if (filled($filePath)) {
            $this->deleteFileSafely((string) $filePath, (int) $user->id, $deletedId);
        }

        if ($this->editingId === $deletedId) {
            $this->cancelEdit();
        }
        $this->confirmDeleteId = null;

        session()->flash('success', 'Sertifikat dan dokumennya berhasil dihapus.');
    }

    private function storeValidatedFile(int $userId, UploadedFile $file): string
    {
        $mimeMap = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        $detectedMime = (string) $file->getMimeType();
        $safeExtension = $mimeMap[$detectedMime] ?? null;

        if ($safeExtension === null) {
            throw new \RuntimeException('Format dokumen sertifikat tidak valid.');
        }

        $safeFilename = Str::uuid()->toString() . '.' . $safeExtension;
        $storedPath = $file->storeAs('certificates/' . $userId, $safeFilename, 'public');

        if (! is_string($storedPath) || $storedPath === '') {
            throw new \RuntimeException('Gagal menyimpan dokumen sertifikat ke storage.');
        }

        return $storedPath;
    }

    private function deleteFileSafely(string $path, int $userId, ?int $ignoreCertificateId = null): void
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $expectedPrefix = 'certificates/' . $userId . '/';

        if (
            $normalized === ''
            || str_contains($normalized, '..')
            || ! str_starts_with($normalized, $expectedPrefix)
        ) {
            return;
        }

        $stillReferenced = Certificate::query()
            ->where('file', $normalized)
            ->when($ignoreCertificateId !== null, fn ($query) => $query->where('id', '!=', $ignoreCertificateId))
            ->exists();

        if (! $stillReferenced && Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }

    public function render()
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $certificates = $user->certificates()
            ->latest('issued_at')
            ->latest('id')
            ->get();

        return view('components.profile.certificates', [
            'user' => $user,
            'certificates' => $certificates,
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        {{-- TOP BAR & ACCOUNT TABS --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div class="inline-flex items-center rounded-xl border border-tut-border bg-tut-surface p-1 shadow-tut-xs">
                <a
                    href="{{ route('profile.settings') }}"
                    class="rounded-lg px-4 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
                >
                    Pengaturan Profil
                </a>
                <a
                    href="{{ route('profile.certificates') }}"
                    class="rounded-lg bg-tut-primary px-4 py-1.5 text-xs font-semibold text-white shadow-tut-xs"
                >
                    Sertifikat
                </a>
            </div>

            @if (filled($user?->username))
                <a href="{{ route('profile.show', ['username' => $user->username]) }}" class="tut-btn-secondary py-2 text-xs">
                    <span>Lihat Public Profile</span>
                    <svg class="h-3.5 w-3.5 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                    </svg>
                </a>
            @endif
        </div>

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

        {{-- FORM CARD --}}
        <section class="tut-card p-6 sm:p-8">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-tut-border pb-5">
                <div>
                    <span class="tut-eyebrow">Digital Certificate Repository</span>
                    <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                        {{ $editingId !== null ? 'Edit Sertifikat Kompetensi' : 'Kelola Sertifikat Kompetensi' }}
                    </h1>
                    <p class="mt-1.5 text-sm text-tut-muted">
                        Simpan dan kelola sertifikat kompetensi untuk ditampilkan di galeri profil publikmu (maks. 5 MB, format PDF/JPG/PNG/WEBP).
                    </p>
                </div>
                @if ($editingId !== null)
                    <span class="tut-badge-accent">Mode Edit</span>
                @endif
            </div>

            <form wire:submit="saveCertificate" class="mt-6 space-y-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="cert-title" class="tut-label">
                            Judul Kompetensi <span class="text-tut-danger">*</span>
                        </label>
                        <input
                            id="cert-title"
                            type="text"
                            wire:model="title"
                            maxlength="200"
                            placeholder="Contoh: Certified Laravel Web Developer"
                            class="tut-input"
                        >
                        @error('title')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="cert-issuer" class="tut-label">
                            Penerbit <span class="text-tut-danger">*</span>
                        </label>
                        <input
                            id="cert-issuer"
                            type="text"
                            wire:model="issuer"
                            maxlength="150"
                            placeholder="Contoh: Dicoding / Coursera / Google"
                            class="tut-input"
                        >
                        @error('issuer')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="cert-issued-at" class="tut-label">
                            Tanggal Penerbitan <span class="text-tut-danger">*</span>
                        </label>
                        <input
                            id="cert-issued-at"
                            type="date"
                            wire:model="issuedAt"
                            class="tut-input"
                        >
                        @error('issuedAt')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="cert-file" class="tut-label">
                            Dokumen Sertifikat (PDF, JPG, JPEG, PNG, WEBP — Maks. 5 MB)
                            @if ($editingId === null)
                                <span class="text-tut-danger">*</span>
                            @endif
                        </label>
                        <input
                            id="cert-file"
                            type="file"
                            wire:model="certificateFile"
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            class="tut-input file:mr-3 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-tut-primary hover:file:bg-tut-primary/15"
                        >
                        @if ($editingId !== null)
                            <p class="mt-1 text-xs text-tut-muted">Kosongkan jika tidak ingin mengganti dokumen saat ini.</p>
                        @endif
                        <div wire:loading wire:target="certificateFile" class="mt-2 text-xs font-semibold text-tut-primary">
                            Mengunggah pratinjau dokumen...
                        </div>
                        @error('certificateFile')
                            <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="tut-btn-primary px-6"
                    >
                        {{ $editingId !== null ? 'Simpan Perubahan' : '+ Tambah Sertifikat' }}
                    </button>

                    @if ($editingId !== null)
                        <button type="button" wire:click="cancelEdit" class="tut-btn-secondary">
                            Batal Edit
                        </button>
                    @endif
                </div>
            </form>
        </section>

        {{-- SAVED CERTIFICATES GALLERY --}}
        <section class="tut-card mt-8 p-6 sm:p-8">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-tut-border pb-4">
                <div>
                    <span class="tut-eyebrow">Daftar Sertifikat Saya</span>
                    <h2 class="mt-1 text-xl font-bold tracking-tight text-tut-ink sm:text-2xl">
                        Sertifikat Tersimpan
                    </h2>
                </div>
                <span class="font-mono text-xs text-tut-muted">{{ $certificates->count() }} sertifikat</span>
            </div>

            @if ($certificates->isEmpty())
                <div class="mt-6 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-10 text-center">
                    <p class="text-base font-bold text-tut-ink">Belum ada sertifikat tersimpan</p>
                    <p class="mt-1 text-xs text-tut-muted">
                        Unggah sertifikat pertamamu melalui formulir di atas agar tampil di halaman portofolio publikmu.
                    </p>
                </div>
            @else
                <div class="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($certificates as $cert)
                        @php
                            $ext = strtolower(pathinfo((string) $cert->file, PATHINFO_EXTENSION));
                            $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                            $fileUrl = filled($user?->username)
                                ? route('profile.certificates.file', ['username' => $user->username, 'certificate' => $cert->id])
                                : null;
                        @endphp

                        <article
                            wire:key="my-cert-{{ $cert->id }}"
                            class="flex flex-col justify-between overflow-hidden rounded-xl border border-tut-border bg-tut-background"
                        >
                            <div>
                                <div class="flex aspect-[16/10] items-center justify-center overflow-hidden border-b border-tut-border bg-tut-surface">
                                    @if ($isImage && $fileUrl)
                                        <img
                                            src="{{ $fileUrl }}"
                                            alt="{{ $cert->title }}"
                                            class="h-full w-full object-cover"
                                        >
                                    @else
                                        <div class="flex flex-col items-center justify-center gap-2 p-4 text-center">
                                            <span class="rounded-lg bg-tut-primary-soft px-3 py-1 font-mono text-xs font-bold uppercase text-tut-primary">
                                                {{ strtoupper($ext ?: 'DOKUMEN') }}
                                            </span>
                                            <span class="text-xs text-tut-muted">Dokumen Sertifikat Tersimpan</span>
                                        </div>
                                    @endif
                                </div>

                                <div class="p-5 pb-3">
                                    <h3 class="text-base font-bold leading-snug text-tut-ink">
                                        {{ $cert->title }}
                                    </h3>
                                    <p class="mt-1 text-xs font-semibold text-tut-primary">
                                        {{ $cert->issuer }}
                                    </p>
                                    <p class="mt-1 text-xs text-tut-muted">
                                        Diterbitkan: {{ $cert->issued_at?->format('d M Y') ?? '-' }}
                                    </p>
                                </div>
                            </div>

                            <div class="border-t border-tut-border p-4">
                                @if ($confirmDeleteId === $cert->id)
                                    <div class="rounded-lg border border-red-200 bg-tut-danger-soft/70 p-3">
                                        <p class="text-xs font-semibold text-tut-danger">
                                            Yakin ingin menghapus sertifikat ini beserta filenya?
                                        </p>
                                        <div class="mt-2.5 flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                wire:click="deleteCertificate({{ $cert->id }})"
                                                class="tut-btn-danger px-3 py-1.5 text-xs"
                                            >
                                                Ya, Hapus
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="cancelDelete"
                                                class="tut-btn-secondary px-3 py-1.5 text-xs"
                                            >
                                                Batal
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($fileUrl)
                                            <a
                                                href="{{ $fileUrl }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="tut-btn-primary px-3 py-1.5 text-xs"
                                            >
                                                Lihat File ↗
                                            </a>
                                        @endif

                                        <button
                                            type="button"
                                            wire:click="editCertificate({{ $cert->id }})"
                                            class="tut-btn-secondary px-3 py-1.5 text-xs"
                                        >
                                            Edit
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="confirmDelete({{ $cert->id }})"
                                            class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </main>
</div>