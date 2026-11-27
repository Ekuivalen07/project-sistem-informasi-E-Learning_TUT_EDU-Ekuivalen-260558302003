<?php

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] #[Title('Pengaturan Profil | TUT.EDU')]
class extends Component {
    use WithFileUploads;

    public string $name = '';

    public $avatar = null;

    public string $email = '';

    public string $emailCurrentPassword = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public string $bio = '';

    public bool $showProgress = true;

    public bool $showLearning = true;

    public string $githubUrl = '';

    public string $linkedinUrl = '';

    public string $websiteUrl = '';

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);

        $user = Auth::user();
        $this->name = (string) ($user->name ?? '');
        $this->email = (string) ($user->email ?? '');
        $this->bio = (string) ($user->bio ?? '');
        $this->showProgress = (bool) ($user->show_progress ?? true);
        $this->showLearning = (bool) ($user->show_learning ?? true);

        $links = $user->portfolioLinks()
            ->whereIn('platform', ['github', 'linkedin', 'website'])
            ->pluck('url', 'platform');

        $this->githubUrl = (string) ($links['github'] ?? '');
        $this->linkedinUrl = (string) ($links['linkedin'] ?? '');
        $this->websiteUrl = (string) ($links['website'] ?? '');
    }

    public function saveName(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->name = trim($this->name);

        $validated = $this->validate(
            [
                'name' => ['required', 'string', 'max:255'],
            ],
            [
                'name.required' => 'Nama lengkap wajib diisi.',
                'name.max' => 'Nama lengkap maksimal 255 karakter.',
            ]
        );

        $user->update([
            'name' => $validated['name'],
        ]);

        session()->flash('name_success', 'Nama akun berhasil diperbarui.');
    }

    public function saveAvatar(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->validate(
            [
                'avatar' => [
                    'required',
                    'file',
                    'mimes:jpg,jpeg,png,webp',
                    'mimetypes:image/jpeg,image/png,image/webp',
                    'max:2048',
                ],
            ],
            [
                'avatar.required' => 'Pilih file foto profil terlebih dahulu.',
                'avatar.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
                'avatar.mimetypes' => 'Konten file harus berupa gambar JPG, PNG, atau WEBP yang valid.',
                'avatar.max' => 'Ukuran foto profil maksimal 2 MB.',
            ]
        );

        if (! $this->avatar instanceof UploadedFile) {
            $this->addError('avatar', 'File upload tidak valid.');

            return;
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        $detectedMime = (string) $this->avatar->getMimeType();
        $safeExt = $mimeMap[$detectedMime] ?? null;
        $realPath = $this->avatar->getRealPath();
        $imageInfo = is_string($realPath) && $realPath !== '' ? @getimagesize($realPath) : false;

        if ($safeExt === null || $imageInfo === false) {
            $this->addError('avatar', 'Konten file gambar tidak valid atau rusak.');

            return;
        }

        $oldAvatar = $user->profile_photo;
        $newAvatarPath = null;

        try {
            $filename = Str::uuid()->toString() . '.' . $safeExt;
            $storedPath = $this->avatar->storeAs('avatars/' . $user->id, $filename, 'public');

            if (! is_string($storedPath) || $storedPath === '') {
                throw new \RuntimeException('Gagal menyimpan file avatar.');
            }

            $newAvatarPath = $storedPath;

            DB::transaction(function () use ($user, $newAvatarPath): void {
                $user->update([
                    'profile_photo' => $newAvatarPath,
                ]);
            });
        } catch (\Throwable $e) {
            if ($newAvatarPath !== null) {
                $this->deleteOldAvatarSafely($newAvatarPath, (int) $user->id);
            }

            session()->flash('avatar_error', 'Gagal memperbarui foto profil. Foto lama tetap dipertahankan.');

            return;
        }

        if (filled($oldAvatar) && $oldAvatar !== $newAvatarPath) {
            $this->deleteOldAvatarSafely((string) $oldAvatar, (int) $user->id);
        }

        $this->avatar = null;
        $this->resetValidation('avatar');

        session()->flash('avatar_success', 'Foto profil berhasil diperbarui.');
    }

    public function updateEmail(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->email = strtolower(trim($this->email));

        $validated = $this->validate(
            [
                'email' => [
                    'required',
                    'string',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($user->id),
                ],
                'emailCurrentPassword' => [
                    'required',
                    'string',
                    function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                        if (! Hash::check((string) $value, (string) $user->password)) {
                            $fail('Password saat ini tidak sesuai.');
                        }
                    },
                ],
            ],
            [
                'email.required' => 'Alamat email wajib diisi.',
                'email.email' => 'Format alamat email tidak valid.',
                'email.max' => 'Alamat email maksimal 255 karakter.',
                'email.unique' => 'Alamat email sudah digunakan oleh akun lain.',
                'emailCurrentPassword.required' => 'Masukkan password saat ini untuk mengubah email.',
            ]
        );

        $newEmail = $validated['email'];
        $emailChanged = strtolower((string) $user->email) !== $newEmail;

        if ($emailChanged) {
            DB::transaction(function () use ($user, $newEmail): void {
                $user->forceFill([
                    'email' => $newEmail,
                    'email_verified_at' => null,
                ])->save();
            });

            if ($user instanceof MustVerifyEmail) {
                $user->sendEmailVerificationNotification();
            }
        }

        $this->emailCurrentPassword = '';
        $this->resetValidation(['email', 'emailCurrentPassword']);

        session()->flash(
            'email_success',
            $emailChanged
                ? 'Alamat email berhasil diperbarui.'
                : 'Alamat email tetap sama dengan sebelumnya.'
        );
    }

    public function updatePassword(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $validated = $this->validate(
            [
                'currentPassword' => [
                    'required',
                    'string',
                    function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                        if (! Hash::check((string) $value, (string) $user->password)) {
                            $fail('Password saat ini tidak sesuai.');
                        }
                    },
                ],
                'newPassword' => [
                    'required',
                    'string',
                    Password::min(8),
                    'confirmed',
                    'different:currentPassword',
                ],
            ],
            [
                'currentPassword.required' => 'Password saat ini wajib diisi.',
                'newPassword.required' => 'Password baru wajib diisi.',
                'newPassword.min' => 'Password baru minimal terdiri dari 8 karakter.',
                'newPassword.confirmed' => 'Konfirmasi password baru tidak cocok.',
                'newPassword.different' => 'Password baru harus berbeda dengan password saat ini.',
            ]
        );

        DB::transaction(function () use ($user, $validated): void {
            $user->update([
                'password' => Hash::make($validated['newPassword']),
            ]);
        });

        $this->currentPassword = '';
        $this->newPassword = '';
        $this->newPassword_confirmation = '';
        $this->resetValidation(['currentPassword', 'newPassword', 'newPassword_confirmation']);

        session()->flash('password_success', 'Password akun berhasil diperbarui.');
    }

    private function deleteOldAvatarSafely(string $path, int $userId): void
    {
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $expectedPrefix = 'avatars/' . $userId . '/';

        if (
            $normalized === ''
            || str_contains($normalized, '..')
            || ! str_starts_with($normalized, $expectedPrefix)
        ) {
            return;
        }

        if (Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }

    public function saveBio(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->bio = trim($this->bio);

        $validated = $this->validate(
            [
                'bio' => ['nullable', 'string', 'max:500'],
            ],
            [
                'bio.max' => 'Bio maksimal terdiri dari 500 karakter.',
            ]
        );

        $user->update([
            'bio' => $validated['bio'] !== '' ? $validated['bio'] : null,
        ]);

        session()->flash('success', 'Bio profil berhasil disimpan.');
    }

    public function toggleShowProgress(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->showProgress = ! $this->showProgress;
        $user->update([
            'show_progress' => $this->showProgress,
        ]);

        session()->flash(
            'privacy_success',
            $this->showProgress
                ? 'Learning Progress sekarang ditampilkan di profil publik.'
                : 'Learning Progress sekarang disembunyikan dari profil publik.'
        );
    }

    public function toggleShowLearning(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->showLearning = ! $this->showLearning;
        $user->update([
            'show_learning' => $this->showLearning,
        ]);

        session()->flash(
            'privacy_success',
            $this->showLearning
                ? 'Joined Classes sekarang ditampilkan di profil publik.'
                : 'Joined Classes sekarang disembunyikan dari profil publik.'
        );
    }

    public function savePortfolioLinks(): void
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);

        $this->githubUrl = trim($this->githubUrl);
        $this->linkedinUrl = trim($this->linkedinUrl);
        $this->websiteUrl = trim($this->websiteUrl);

        $safeHttpUrlRule = function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $url = trim((string) $value);
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));

            if (
                ! in_array($scheme, ['http', 'https'], true)
                || empty($parts['host'])
                || filter_var($url, FILTER_VALIDATE_URL) === false
            ) {
                $fail('Tautan harus berupa URL HTTP atau HTTPS yang valid.');
            }
        };

        $validated = $this->validate(
            [
                'githubUrl' => ['nullable', 'string', 'max:500', 'url:http,https', $safeHttpUrlRule],
                'linkedinUrl' => ['nullable', 'string', 'max:500', 'url:http,https', $safeHttpUrlRule],
                'websiteUrl' => ['nullable', 'string', 'max:500', 'url:http,https', $safeHttpUrlRule],
            ],
            [
                'githubUrl.url' => 'URL GitHub harus diawali http:// atau https:// dan berformat valid.',
                'githubUrl.max' => 'URL GitHub maksimal 500 karakter.',
                'linkedinUrl.url' => 'URL LinkedIn harus diawali http:// atau https:// dan berformat valid.',
                'linkedinUrl.max' => 'URL LinkedIn maksimal 500 karakter.',
                'websiteUrl.url' => 'URL Personal Website harus diawali http:// atau https:// dan berformat valid.',
                'websiteUrl.max' => 'URL Personal Website maksimal 500 karakter.',
            ]
        );

        $platformUrls = [
            'github' => $validated['githubUrl'] ?? '',
            'linkedin' => $validated['linkedinUrl'] ?? '',
            'website' => $validated['websiteUrl'] ?? '',
        ];

        DB::transaction(function () use ($user, $platformUrls): void {
            foreach ($platformUrls as $platform => $url) {
                $cleanUrl = trim((string) $url);

                if ($cleanUrl === '') {
                    $user->portfolioLinks()
                        ->where('platform', $platform)
                        ->delete();
                } else {
                    $user->portfolioLinks()->updateOrCreate(
                        ['platform' => $platform],
                        ['url' => $cleanUrl]
                    );
                }
            }
        });

        session()->flash('portfolio_success', 'Tautan portofolio eksternal berhasil disimpan.');
    }

    public function render()
    {
        $user = Auth::user();
        $avatarPreviewUrl = null;

        if (filled($user?->profile_photo)) {
            $rawPhoto = trim((string) $user->profile_photo);
            $isExternal = str_starts_with($rawPhoto, 'http://') || str_starts_with($rawPhoto, 'https://');
            $normalized = ltrim((string) preg_replace('~^/?storage/~', '', $rawPhoto), '/');
            $avatarPreviewUrl = $isExternal ? $rawPhoto : asset('storage/' . $normalized);
        }

        return view('components.profile.settings', [
            'user' => $user,
            'avatarPreviewUrl' => $avatarPreviewUrl,
            'avatarInitial' => strtoupper(mb_substr((string) ($user?->name ?? 'U'), 0, 1)),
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
                    class="rounded-lg bg-tut-primary px-4 py-1.5 text-xs font-semibold text-white shadow-tut-xs"
                >
                    Pengaturan Profil
                </a>
                <a
                    href="{{ route('profile.certificates') }}"
                    class="rounded-lg px-4 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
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

        <div class="grid items-start gap-8 lg:grid-cols-12">
            {{-- STICKY SECTION ANCHOR MENU --}}
            <aside class="hidden lg:sticky lg:top-20 lg:col-span-3 lg:block">
                <div class="tut-card p-3">
                    <p class="px-3 py-2 font-mono text-[10px] font-semibold uppercase tracking-widest text-tut-muted">
                        Menu Pengaturan
                    </p>
                    <nav class="space-y-1 text-xs font-medium">
                        <a href="#section-identity" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            Identitas &amp; Avatar
                        </a>
                        <a href="#section-bio" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            Bio Profil Publik
                        </a>
                        <a href="#section-privacy" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            Privasi Profil
                        </a>
                        <a href="#section-portfolio" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            External Portfolio
                        </a>
                        <a href="#section-email" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            Ubah Email
                        </a>
                        <a href="#section-password" class="block rounded-lg px-3 py-2 text-tut-ink-soft transition-colors hover:bg-tut-primary-soft hover:text-tut-primary">
                            Ubah Password
                        </a>
                    </nav>
                </div>
            </aside>

            {{-- SETTINGS SECTIONS --}}
            <div class="space-y-6 lg:col-span-9">

                {{-- 1. ACCOUNT IDENTITY --}}
                <section id="section-identity" class="tut-card scroll-mt-24 p-6 sm:p-8" aria-labelledby="identity-settings-heading">
                    <span class="tut-eyebrow">Account Identity</span>
                    <h1 id="identity-settings-heading" class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink">
                        Identitas Akun (Nama &amp; Avatar)
                    </h1>
                    <p class="mt-1.5 text-sm text-tut-muted">
                        Perbarui nama tampilan dan foto profilmu. Username (<code class="rounded bg-tut-surface-subtle px-1.5 py-0.5 font-mono text-xs text-tut-primary">{{ '@' . ($user?->username ?? '-') }}</code>) tetap sama ketika nama diganti.
                    </p>

                    @if (session('name_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('name_success') }}
                        </div>
                    @endif

                    @if (session('avatar_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('avatar_success') }}
                        </div>
                    @endif

                    @if (session('avatar_error'))
                        <div class="mt-4 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-xs font-medium text-tut-danger">
                            {{ session('avatar_error') }}
                        </div>
                    @endif

                    <div class="mt-6 grid gap-8 border-t border-tut-border pt-6 md:grid-cols-2">
                        <form wire:submit="saveName" class="space-y-4">
                            <div>
                                <label for="account-name" class="tut-label">
                                    Nama Lengkap <span class="text-tut-danger">*</span>
                                </label>
                                <input
                                    id="account-name"
                                    type="text"
                                    wire:model="name"
                                    maxlength="255"
                                    class="tut-input"
                                >
                                @error('name')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary">
                                Simpan Nama
                            </button>
                        </form>

                        <form wire:submit="saveAvatar" class="space-y-4">
                            <div class="flex items-center gap-4">
                                @php
                                    $tempAvatarUrl = null;
                                    if ($avatar && method_exists($avatar, 'isPreviewable')) {
                                        try {
                                            if ($avatar->isPreviewable()) {
                                                $tempAvatarUrl = $avatar->temporaryUrl();
                                            }
                                        } catch (\Throwable) {
                                            $tempAvatarUrl = null;
                                        }
                                    }
                                    $displayedAvatar = $tempAvatarUrl ?? $avatarPreviewUrl;
                                @endphp

                                @if ($displayedAvatar)
                                    <img
                                        src="{{ $displayedAvatar }}"
                                        alt="Avatar {{ $user?->name }}"
                                        class="h-16 w-16 shrink-0 rounded-2xl object-cover ring-2 ring-tut-border"
                                    >
                                @else
                                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-tut-accent text-xl font-bold text-tut-ink ring-1 ring-tut-ink/10">
                                        {{ $avatarInitial }}
                                    </div>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <label for="account-avatar" class="tut-label">
                                        Foto Profil (Maks. 2 MB)
                                    </label>
                                    <input
                                        id="account-avatar"
                                        type="file"
                                        wire:model="avatar"
                                        accept=".jpg,.jpeg,.png,.webp"
                                        class="tut-input py-1.5 text-xs file:mr-2.5 file:rounded-lg file:border-0 file:bg-tut-primary-soft file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-tut-primary"
                                    >
                                </div>
                            </div>

                            <div wire:loading wire:target="avatar" class="text-xs font-semibold text-tut-primary">
                                Memuat pratinjau avatar...
                            </div>

                            @error('avatar')
                                <p class="text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror

                            <button type="submit" wire:loading.attr="disabled" class="tut-btn-accent">
                                Simpan Avatar
                            </button>
                        </form>
                    </div>
                </section>

                {{-- 2. BIO --}}
                <section id="section-bio" class="tut-card scroll-mt-24 p-6 sm:p-8">
                    <span class="tut-eyebrow">Pengaturan Profil</span>
                    <h2 class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink">
                        Bio &amp; Profil Publik
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Lengkapi bio singkat yang akan ditampilkan pada halaman profil publikmu.
                    </p>

                    @if (session('success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('success') }}
                        </div>
                    @endif

                    <form wire:submit="saveBio" class="mt-5 space-y-4">
                        <div>
                            <label for="bio" class="tut-label">Bio Singkat (maksimal 500 karakter)</label>
                            <textarea
                                id="bio"
                                wire:model="bio"
                                rows="4"
                                maxlength="500"
                                placeholder="Ceritakan minat belajarmu, keahlian, atau proyek yang sedang kamu kerjakan..."
                                class="tut-input resize-y leading-relaxed"
                            ></textarea>
                            <div class="mt-1.5 flex items-center justify-between text-xs text-tut-muted">
                                <span>Kosongkan jika ingin menghapus bio dari profil publik.</span>
                                <span class="font-mono">{{ mb_strlen($bio) }}/500</span>
                            </div>
                            @error('bio')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary">
                            Simpan Bio
                        </button>
                    </form>
                </section>

                {{-- 3. PRIVACY --}}
                <section id="section-privacy" class="tut-card scroll-mt-24 p-6 sm:p-8" aria-labelledby="privacy-settings-heading">
                    <span class="tut-eyebrow">Pengaturan Privasi</span>
                    <h2 id="privacy-settings-heading" class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink">
                        Visibilitas Profil Publik
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Atur informasi pembelajaran apa saja yang boleh ditampilkan di profil publik. Data belajarmu tidak dihapus saat disembunyikan.
                    </p>

                    @if (session('privacy_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('privacy_success') }}
                        </div>
                    @endif

                    <div class="mt-5 space-y-3.5">
                        <div class="flex flex-col justify-between gap-4 rounded-xl border border-tut-border bg-tut-background p-5 sm:flex-row sm:items-center">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-bold text-tut-ink">Tampilkan Learning Progress</h3>
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase {{ $showProgress ? 'bg-tut-success-soft text-tut-success' : 'bg-tut-surface-subtle text-tut-muted' }}">
                                        {{ $showProgress ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                    Menampilkan ringkasan Learning Milestones (Total kelas terdaftar, Kelas tuntas, dan Rasio kelulusan kuis) di profil publik.
                                </p>
                            </div>

                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $showProgress ? 'true' : 'false' }}"
                                aria-label="Toggle Tampilkan Learning Progress"
                                wire:click="toggleShowProgress"
                                wire:loading.attr="disabled"
                                class="shrink-0 {{ $showProgress ? 'tut-btn-primary' : 'tut-btn-secondary' }} py-2 text-xs"
                            >
                                {{ $showProgress ? 'Sembunyikan' : 'Tampilkan' }}
                            </button>
                        </div>

                        <div class="flex flex-col justify-between gap-4 rounded-xl border border-tut-border bg-tut-background p-5 sm:flex-row sm:items-center">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-sm font-bold text-tut-ink">Tampilkan Joined Classes</h3>
                                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase {{ $showLearning ? 'bg-tut-success-soft text-tut-success' : 'bg-tut-surface-subtle text-tut-muted' }}">
                                        {{ $showLearning ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                    Menampilkan daftar kelas published yang sedang atau pernah kamu ikuti di profil publik.
                                </p>
                            </div>

                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $showLearning ? 'true' : 'false' }}"
                                aria-label="Toggle Tampilkan Joined Classes"
                                wire:click="toggleShowLearning"
                                wire:loading.attr="disabled"
                                class="shrink-0 {{ $showLearning ? 'tut-btn-primary' : 'tut-btn-secondary' }} py-2 text-xs"
                            >
                                {{ $showLearning ? 'Sembunyikan' : 'Tampilkan' }}
                            </button>
                        </div>
                    </div>
                </section>

                {{-- 4. EXTERNAL PORTFOLIO --}}
                <section id="section-portfolio" class="tut-card scroll-mt-24 p-6 sm:p-8" aria-labelledby="portfolio-settings-heading">
                    <span class="tut-eyebrow">External Portfolio</span>
                    <h2 id="portfolio-settings-heading" class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink">
                        GitHub, LinkedIn &amp; Personal Website
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Tambahkan tautan portofolio eksternal (URL HTTP/HTTPS yang valid) untuk ditampilkan pada profil publikmu. Semua kolom bersifat opsional.
                    </p>

                    @if (session('portfolio_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('portfolio_success') }}
                        </div>
                    @endif

                    <form wire:submit="savePortfolioLinks" class="mt-5 space-y-4">
                        <div>
                            <label for="github-url" class="tut-label">URL GitHub</label>
                            <input
                                id="github-url"
                                type="url"
                                wire:model="githubUrl"
                                maxlength="500"
                                placeholder="https://github.com/username"
                                class="tut-input font-mono text-xs"
                            >
                            @error('githubUrl')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="linkedin-url" class="tut-label">URL LinkedIn</label>
                            <input
                                id="linkedin-url"
                                type="url"
                                wire:model="linkedinUrl"
                                maxlength="500"
                                placeholder="https://www.linkedin.com/in/username"
                                class="tut-input font-mono text-xs"
                            >
                            @error('linkedinUrl')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="website-url" class="tut-label">URL Personal Website / Portfolio</label>
                            <input
                                id="website-url"
                                type="url"
                                wire:model="websiteUrl"
                                maxlength="500"
                                placeholder="https://namakamu.dev"
                                class="tut-input font-mono text-xs"
                            >
                            @error('websiteUrl')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary">
                            Simpan Portfolio Links
                        </button>
                    </form>
                </section>

                {{-- 5. UPDATE EMAIL --}}
                <section id="section-email" class="tut-card scroll-mt-24 p-6 sm:p-8" aria-labelledby="email-settings-heading">
                    <span class="tut-eyebrow">Keamanan Akun</span>
                    <h2 id="email-settings-heading" class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink">
                        Ubah Alamat Email
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Masukkan password saat ini untuk mengonfirmasi perubahan alamat email.
                    </p>

                    @if (session('email_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('email_success') }}
                        </div>
                    @endif

                    <form wire:submit="updateEmail" class="mt-5 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="account-email" class="tut-label">
                                    Alamat Email <span class="text-tut-danger">*</span>
                                </label>
                                <input
                                    id="account-email"
                                    type="email"
                                    wire:model="email"
                                    maxlength="255"
                                    class="tut-input"
                                >
                                @error('email')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="email-current-password" class="tut-label">
                                    Password Saat Ini <span class="text-tut-danger">*</span>
                                </label>
                                <input
                                    id="email-current-password"
                                    type="password"
                                    wire:model="emailCurrentPassword"
                                    autocomplete="current-password"
                                    class="tut-input"
                                >
                                @error('emailCurrentPassword')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary">
                            Perbarui Email
                        </button>
                    </form>
                </section>

                {{-- 6. UPDATE PASSWORD --}}
                <section id="section-password" class="tut-card scroll-mt-24 p-6 sm:p-8" aria-labelledby="password-settings-heading">
                    <span class="tut-eyebrow">Keamanan Akun</span>
                    <h2 id="password-settings-heading" class="mt-1.5 text-xl font-bold tracking-tight text-tut-ink">
                        Ubah Password
                    </h2>
                    <p class="mt-1 text-sm text-tut-muted">
                        Gunakan password minimal 8 karakter yang kuat untuk menjaga keamanan akunmu.
                    </p>

                    @if (session('password_success'))
                        <div class="mt-4 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                            {{ session('password_success') }}
                        </div>
                    @endif

                    <form wire:submit="updatePassword" class="mt-5 space-y-4">
                        <div>
                            <label for="current-password" class="tut-label">
                                Password Saat Ini <span class="text-tut-danger">*</span>
                            </label>
                            <input
                                id="current-password"
                                type="password"
                                wire:model="currentPassword"
                                autocomplete="current-password"
                                class="tut-input"
                            >
                            @error('currentPassword')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="new-password" class="tut-label">
                                    Password Baru (min. 8 karakter) <span class="text-tut-danger">*</span>
                                </label>
                                <input
                                    id="new-password"
                                    type="password"
                                    wire:model="newPassword"
                                    autocomplete="new-password"
                                    class="tut-input"
                                >
                                @error('newPassword')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="new-password-confirmation" class="tut-label">
                                    Konfirmasi Password Baru <span class="text-tut-danger">*</span>
                                </label>
                                <input
                                    id="new-password-confirmation"
                                    type="password"
                                    wire:model="newPassword_confirmation"
                                    autocomplete="new-password"
                                    class="tut-input"
                                >
                            </div>
                        </div>

                        <button type="submit" wire:loading.attr="disabled" class="tut-btn-primary">
                            Perbarui Password
                        </button>
                    </form>
                </section>

            </div>
        </div>
    </main>
</div>