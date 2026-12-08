<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Daftar Akun | TUT.EDU')]
class extends Component
{
    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function register()
    {
        $throttleKey = 'register:' . request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan pendaftaran. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        $this->name = trim($this->name);
        $this->username = Str::lower(trim($this->username));
        $this->email = trim($this->email);

        $validated = $this->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => [
                    'required',
                    'string',
                    'min:3',
                    'max:50',
                    'regex:/^[a-z0-9_-]+$/',
                    Rule::unique('users', 'username'),
                ],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', Password::min(8), 'confirmed'],
            ],
            [
                'username.required' => 'Username wajib diisi.',
                'username.string' => 'Format username tidak valid.',
                'username.min' => 'Username minimal terdiri dari 3 karakter.',
                'username.max' => 'Username maksimal terdiri dari 50 karakter.',
                'username.regex' => 'Username hanya boleh berisi huruf, angka, underscore (_), dan hyphen (-).',
                'username.unique' => 'Username sudah digunakan. Silakan pilih username lain.',
            ]
        );

        RateLimiter::hit($throttleKey, 60);

        $user = User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'user',
        ]);

        Auth::login($user);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        return $this->redirect('/dashboard', navigate: true);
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
                    Mulai Perjalananmu
                </span>
                <h2 class="mt-4 text-2xl font-bold leading-snug tracking-tight lg:text-3xl">
                    Satu akun untuk belajar, berkarya, dan membangun portofolio IT.
                </h2>

                <ul class="mt-5 space-y-2.5 text-sm text-white/85">
                    <li class="flex items-center gap-2.5">
                        <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                        Akses kelas Official &amp; Komunitas
                    </li>
                    <li class="flex items-center gap-2.5">
                        <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                        Bantuan belajar &amp; debugging dengan TUT AI
                    </li>
                    <li class="flex items-center gap-2.5">
                        <span class="h-1.5 w-1.5 rounded-full bg-tut-accent"></span>
                        Profil portofolio publik dengan URL khususmu
                    </li>
                </ul>
            </div>

            <div class="rounded-xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm">
                <p class="font-mono text-[11px] text-tut-accent">/profile/username-kamu</p>
                <p class="mt-1 text-xs text-white/85">
                    Username kamu langsung menjadi alamat portofolio publik di TUT.EDU.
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

            <div class="mt-5">
                <h1 class="text-2xl font-bold tracking-tight text-tut-ink">
                    Buat akun baru
                </h1>
                <p class="mt-1.5 text-sm text-tut-muted">
                    Isi data di bawah untuk mulai belajar dan berbagi di TUT.EDU.
                </p>
            </div>

            <form wire:submit="register" class="mt-6 space-y-4">
                <!-- Full Name -->
                <div>
                    <label for="name" class="tut-label">Nama Lengkap</label>
                    <input
                        id="name"
                        type="text"
                        wire:model="name"
                        autocomplete="name"
                        placeholder="Contoh: Valen Firdaus"
                        required
                        class="tut-input"
                    >
                    @error('name')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Username -->
                <div>
                    <label for="username" class="tut-label">Username</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 font-mono text-sm text-tut-muted">@</span>
                        <input
                            id="username"
                            type="text"
                            wire:model="username"
                            autocomplete="username"
                            placeholder="valen_dev"
                            minlength="3"
                            maxlength="50"
                            required
                            class="tut-input pl-8 font-mono"
                        >
                    </div>
                    <p class="mt-1 text-[11px] text-tut-muted">
                        3–50 karakter: huruf kecil, angka, underscore (_), atau hyphen (-).
                    </p>
                    @error('username')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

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

                <!-- Password Grid -->
                <div class="grid gap-4 sm:grid-cols-2" x-data="{ showPassword: false }">
                    <div>
                        <label for="password" class="tut-label">Password</label>
                        <div class="relative">
                            <input
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                wire:model="password"
                                autocomplete="new-password"
                                placeholder="Min. 8 karakter"
                                required
                                class="tut-input pr-10"
                            >
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-tut-muted hover:text-tut-ink"
                                aria-label="Toggle password"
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
                    </div>

                    <div>
                        <label for="password_confirmation" class="tut-label">Konfirmasi Password</label>
                        <input
                            id="password_confirmation"
                            :type="showPassword ? 'text' : 'password'"
                            wire:model="password_confirmation"
                            autocomplete="new-password"
                            placeholder="Ulangi password"
                            required
                            class="tut-input"
                        >
                    </div>

                    @error('password')
                        <p class="text-xs font-medium text-tut-danger sm:col-span-2">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Submit -->
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="tut-btn-primary mt-2 w-full py-3"
                >
                    <span wire:loading.remove wire:target="register">Buat Akun Sekarang</span>
                    <span wire:loading wire:target="register">Membuat akun...</span>
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-tut-muted">
                Sudah punya akun?
                <a href="{{ route('login') }}" class="font-semibold text-tut-primary hover:underline">
                    Masuk di sini
                </a>
            </p>
        </div>

    </div>
</div>
