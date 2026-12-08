<?php

use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    public Quiz $quiz;

    public function mount(int $course, Quiz $quiz): void
    {
        // Pastikan pengguna sudah login (user maupun admin yang terdaftar di kelas).
        abort_unless(Auth::check(), 403);

        // Pastikan Quiz benar-benar berasal dari kelas pada URL.
        abort_unless(
            (int) $quiz->course_id === $course,
            404
        );

        $this->quiz = $quiz->load('course');

        // Pastikan User sudah mengikuti kelas tersebut.
        $isEnrolled = $this->quiz->course
            ->enrollments()
            ->where('user_id', Auth::id())
            ->exists();

        abort_unless($isEnrolled, 403);
    }

    public function getAttempts()
    {
        return QuizAttempt::query()
            ->where('quiz_id', $this->quiz->id)
            ->where('user_id', Auth::id())
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->get();
    }

    public function render()
    {
        return view('components.learning.quiz-history', [
            'attempts' => $this->getAttempts(),
        ])->layout('layouts.app');
    }
};

?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
        {{-- TOP BAR --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('learning.show', ['course' => $quiz->course_id]) }}"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
            >
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke Learning Space</span>
            </a>

            <a
                href="{{ route('learning.quiz', ['course' => $quiz->course_id, 'quiz' => $quiz->id]) }}"
                class="tut-btn-primary py-2 text-xs"
            >
                Kerjakan / Ulangi Quiz &rarr;
            </a>
        </div>

        {{-- HEADER --}}
        <header class="mb-7">
            <span class="tut-eyebrow">Quiz History</span>
            <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                Riwayat Pengerjaan Kuis
            </h1>
            <p class="mt-1.5 text-sm text-tut-muted">
                {{ $quiz->title }} · Minimum kelulusan <strong class="font-mono text-tut-ink">{{ number_format((float) $quiz->passing_score, 0) }}%</strong>
            </p>
        </header>

        {{-- ATTEMPTS LIST --}}
        <section class="tut-card overflow-hidden">
            @forelse ($attempts as $attempt)
                @php
                    $isPassed = (float) $attempt->score >= (float) $quiz->passing_score;
                @endphp

                <div class="flex flex-col gap-5 border-b border-tut-border p-5 transition-colors last:border-b-0 hover:bg-tut-background/60 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                    <div>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="rounded-md bg-tut-surface-subtle px-2 py-0.5 font-mono text-xs font-semibold text-tut-ink-soft">
                                Percobaan #{{ $loop->iteration }}
                            </span>

                            @if ($isPassed)
                                <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                    ✓ LULUS
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                    BELUM LULUS
                                </span>
                            @endif

                            <span class="text-xs text-tut-muted">
                                {{ $attempt->completed_at?->format('d M Y, H:i') }}
                            </span>
                        </div>

                        <p class="mt-2.5 font-mono text-3xl font-bold tracking-tight text-tut-ink">
                            {{ number_format((float) $attempt->score, 2) }}%
                        </p>

                        <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-tut-muted">
                            <span>Benar: <strong class="font-semibold text-tut-success">{{ $attempt->correct_answers }}</strong></span>
                            <span class="text-tut-border-strong">·</span>
                            <span>Salah: <strong class="font-semibold text-tut-danger">{{ $attempt->wrong_answers }}</strong></span>
                            <span class="text-tut-border-strong">·</span>
                            <span>Kosong: <strong class="font-semibold text-tut-ink-soft">{{ $attempt->unanswered }}</strong></span>
                        </div>
                    </div>

                    <div class="shrink-0">
                        <a
                            href="{{ route('learning.quiz-review', [
                                'course' => $quiz->course_id,
                                'quiz' => $quiz->id,
                                'attempt' => $attempt->id,
                            ]) }}"
                            class="tut-btn-secondary w-full sm:w-auto"
                        >
                            <span>Review Jawaban</span>
                            <svg class="h-4 w-4 text-tut-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    </div>
                </div>
            @empty
                <div class="px-6 py-14 text-center">
                    <h3 class="text-base font-bold text-tut-ink">Belum Ada Riwayat</h3>
                    <p class="mt-1 text-sm text-tut-muted">
                        Kamu belum menyelesaikan percobaan apa pun untuk kuis ini.
                    </p>
                    <a
                        href="{{ route('learning.quiz', ['course' => $quiz->course_id, 'quiz' => $quiz->id]) }}"
                        class="tut-btn-primary mt-5"
                    >
                        Mulai Quiz Sekarang
                    </a>
                </div>
            @endforelse
        </section>
    </main>
</div>