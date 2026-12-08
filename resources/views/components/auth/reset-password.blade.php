<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Reset Password | TUT.EDU')]
class extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    public function resetPassword()
    {
        $this->email = trim($this->email);

        $validated = $this->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
        ]);

        $throttleKey = 'password-update:' . Str::transliterate(Str::lower($validated['email']) . '|' . request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan reset password. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        $status = Password::reset(
            [
                'token' => $this->token,
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $this->password_confirmation,
            ],
            function ($user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'Token reset password tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        session()->flash('status', 'Password berhasil diperbarui. Silakan masuk dengan password barumu.');

        return $this->redirectRoute('login', navigate: true);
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
                Atur Ulang Password
            </h1>
            <p class="mt-1.5 text-sm text-tut-muted">
                Buat password baru minimal 8 karakter untuk akun TUT.EDU kamu.
            </p>
        </div>

        <form wire:submit="resetPassword" class="mt-6 space-y-4">
            <div>
                <label for="reset-email" class="tut-label">Email</label>
                <input
                    id="reset-email"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                    required
                    class="tut-input"
                >
                @error('email')
                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reset-password" class="tut-label">Password Baru</label>
                <input
                    id="reset-password"
                    type="password"
                    wire:model="password"
                    autocomplete="new-password"
                    placeholder="Min. 8 karakter"
                    required
                    class="tut-input"
                >
                @error('password')
                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reset-password-confirmation" class="tut-label">Konfirmasi Password Baru</label>
                <input
                    id="reset-password-confirmation"
                    type="password"
                    wire:model="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Ulangi password baru"
                    required
                    class="tut-input"
                >
            </div>

            <button
                type="submit"
                wire:loading.attr="disabled"
                class="tut-btn-primary w-full py-3"
            >
                <span wire:loading.remove wire:target="resetPassword">Simpan Password Baru</span>
                <span wire:loading wire:target="resetPassword">Menyimpan...</span>
            </button>
        </form>
    </div>
</div>
