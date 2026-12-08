<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Masuk | TUT.EDU')]
class extends Component
{
    public string $email = '';
    public string $password = '';
    public bool $remember = false;

    public function login()
    {
        $this->email = trim($this->email);

        $validated = $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = 'login:' . Str::transliterate(Str::lower($validated['email']) . '|' . request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        if (! Auth::attempt([
            'email' => $validated['email'],
            'password' => $validated['password'],
        ], $this->remember)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'Email atau password yang kamu masukkan salah.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        if ((Auth::user()?->status ?? 'active') === 'blocked') {
            Auth::logout();

            if (request()->hasSession()) {
                request()->session()->invalidate();
                request()->session()->regenerateToken();
            }

            throw ValidationException::withMessages([
                'email' => 'Akun kamu sedang diblokir oleh Admin dan tidak dapat login.',
            ]);
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        if (Auth::user()->role === 'admin') {
            return $this->redirectIntended('/admin', navigate: true);
        }

        return $this->redirectIntended('/dashboard', navigate: true);
    }
};
?>

<div class="flex min-h-screen items-center justify-center bg-tut-background px-4 py-10">
    <div class="w-full max-w-4xl overflow-hidden rounded-tut-lg border border-tut-border bg-tut-surface shadow-tut-card md:grid md:grid-cols-12">

        <!-- Left Brand Panel -->
        <div class="tut-hero-surface relative hidden flex-col justify-between p-9 text-white md:col-span-5 md:flex">
            <div>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-tut-accent font-mono text-sm font-bold text-tut-ink">
                        T.
                    </div>
                    <span class="text-lg font-bold tracking-tight text-white">TUT.EDU</span>
                </a>
            </div>

            <div class="my-auto py-8">
                <span class="inline-flex rounded-full bg-white/15 px-3 py-1 font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-accent ring-1 ring-white/20">
                    Learn · Build · Share
                </span>
                <h2 class="mt-4 text-2xl font-bold leading-snug tracking-tight lg:text-3xl">
                    Lanjutkan progres belajarmu di satu ruang kerja modern.
                </h2>
                <p class="mt-3 text-sm leading-relaxed text-white/80">
                    Akses katalog kelas IT, konsultasi dengan TUT AI, kelola kelas buatanmu, dan perbarui portofolio publikmu.
                </p>
            </div>

            <div class="rounded-xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm">
                <p class="font-mono text-[11px] uppercase tracking-wider text-tut-accent">TUT.EDU Ecosystem</p>
                <p class="mt-1 text-xs text-white/85">
                    Dari belajar materi hingga membuktikan kompetensi secara publik.
                </p>
            </div>
        </div>

        <!-- Right Form Panel -->
        <div class="p-6 sm:p-10 md:col-span-7">
            <div class="flex items-center justify-between">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-tut-muted transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>Beranda</span>
                </a>

                <span class="font-mono text-xs font-semibold text-tut-primary md:hidden">TUT.EDU</span>
            </div>

            <div class="mt-6">
                <h1 class="text-2xl font-bold tracking-tight text-tut-ink">
                    Selamat datang kembali
                </h1>
                <p class="mt-1.5 text-sm text-tut-muted">
                    Masuk ke akun TUT.EDU kamu untuk melanjutkan belajar.
                </p>
            </div>

            @if (session('status'))
                <div class="mt-5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('blocked_error'))
                <div class="mt-5 rounded-tut-md border border-red-200 bg-tut-danger-soft px-4 py-3 text-xs font-medium text-tut-danger">
                    {{ session('blocked_error') }}
                </div>
            @endif

            <form wire:submit="login" class="mt-7 space-y-5">
                <!-- Email -->
                <div>
                    <label for="email" class="tut-label">Email</label>
                    <input
                        id="email"
                        type="email"
                        wire:model="email"
                        autocomplete="email"
                        placeholder="nama@email.com"
                        required
                        class="tut-input"
                    >
                    @error('email')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Password -->
                <div x-data="{ showPassword: false }">
                    <label for="password" class="tut-label">Password</label>
                    <div class="relative">
                        <input
                            id="password"
                            :type="showPassword ? 'text' : 'password'"
                            wire:model="password"
                            autocomplete="current-password"
                            placeholder="Masukkan password kamu"
                            required
                            class="tut-input pr-11"
                        >
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-tut-muted transition-colors hover:text-tut-ink"
                            :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                        >
                            <svg x-show="!showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg x-cloak x-show="showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Remember Me & Forgot Password -->
                <div class="flex items-center justify-between gap-3">
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-tut-ink-soft">
                        <input
                            type="checkbox"
                            wire:model="remember"
                            class="h-4 w-4 rounded border-tut-border-strong text-tut-primary accent-tut-primary focus:ring-tut-primary/30"
                        >
                        <span>Ingat saya</span>
                    </label>

                    <a href="{{ route('password.request') }}" class="text-xs font-semibold text-tut-primary hover:underline">
                        Lupa password?
                    </a>
                </div>

                <!-- Submit -->
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="tut-btn-primary w-full py-3"
                >
                    <span wire:loading.remove wire:target="login">Masuk ke Akun</span>
                    <span wire:loading wire:target="login">Memproses login...</span>
                </button>
            </form>

            <p class="mt-7 text-center text-sm text-tut-muted">
                Belum punya akun?
                <a href="{{ route('register') }}" class="font-semibold text-tut-primary hover:underline">
                    Daftar sekarang
                </a>
            </p>
        </div>

    </div>
</div>
