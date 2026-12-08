<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Lupa Password | TUT.EDU')]
class extends Component
{
    public string $email = '';

    public ?string $statusMessage = null;

    public function sendResetLink(): void
    {
        $this->email = trim($this->email);
        $this->statusMessage = null;

        $validated = $this->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $throttleKey = 'password-reset:' . Str::transliterate(Str::lower($validated['email']) . '|' . request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak permintaan reset password. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        RateLimiter::hit($throttleKey, 60);

        Password::sendResetLink(['email' => $validated['email']]);

        $this->statusMessage = 'Jika email terdaftar di TUT.EDU, tautan reset password telah dikirim ke alamat email tersebut.';
        $this->reset('email');
    }
};
?>

<div class="flex min-h-screen items-center justify-center bg-tut-background px-4 py-10">
    <div class="w-full max-w-md rounded-tut-lg border border-tut-border bg-tut-surface p-6 shadow-tut-card sm:p-8">
        <div class="flex items-center justify-between">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-tut-muted transition-colors hover:text-tut-primary">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke Login</span>
            </a>

            <span class="font-mono text-xs font-semibold text-tut-primary">TUT.EDU</span>
        </div>

        <div class="mt-6">
            <h1 class="text-2xl font-bold tracking-tight text-tut-ink">
                Lupa Password?
            </h1>
            <p class="mt-1.5 text-sm text-tut-muted">
                Masukkan alamat email akunmu untuk menerima tautan pengaturan ulang password.
            </p>
        </div>

        @if ($statusMessage)
            <div class="mt-5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-xs font-medium text-tut-success">
                {{ $statusMessage }}
            </div>
        @endif

        <form wire:submit="sendResetLink" class="mt-6 space-y-5">
            <div>
                <label for="reset-request-email" class="tut-label">Email Terdaftar</label>
                <input
                    id="reset-request-email"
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

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="tut-btn-primary w-full py-3"
            >
                <span wire:loading.remove wire:target="sendResetLink">Kirim Tautan Reset</span>
                <span wire:loading wire:target="sendResetLink">Mengirim...</span>
            </button>
        </form>
    </div>
</div>
