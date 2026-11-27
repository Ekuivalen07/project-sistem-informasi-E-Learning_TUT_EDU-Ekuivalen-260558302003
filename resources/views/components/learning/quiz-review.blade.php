<?php

use App\Models\QuizAttempt;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    public QuizAttempt $attempt;

    public function mount(
        int $course,
        int $quiz,
        QuizAttempt $attempt
    ): void {
        // Pastikan hanya User yang dapat mengakses halaman Review.
        abort_unless(Auth::user()?->role === 'user', 403);

        // Validasi kepemilikan dan kecocokan kelas serta Quiz.
        $this->attempt = QuizAttempt::query()
            ->whereKey($attempt->id)
            ->where('user_id', Auth::id())
            ->where('quiz_id', $quiz)
            ->whereNotNull('completed_at')
            ->whereHas('quiz', function ($query) use ($course) {
                $query->where('course_id', $course);
            })
            ->with([
                'quiz.course',
                'quiz.questions.answers',
                'answers.question.answers',
                'answers.selectedAnswer',
            ])
            ->firstOrFail();
    }

    public function render()
    {
        return view('components.learning.quiz-review', [
            'attempt' => $this->attempt,
        ])->layout('layouts.app');
    }
};

?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    @php
        $passedReview = (float) $attempt->score >= (float) $attempt->quiz->passing_score;
    @endphp

    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        {{-- BACK LINK --}}
        <a
            href="{{ route('learning.quiz-history', [
                'course' => $attempt->quiz->course_id,
                'quiz' => $attempt->quiz_id,
            ]) }}"
            class="mb-6 inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Riwayat Kuis</span>
        </a>

        {{-- SUMMARY HEADER --}}
        <section class="tut-card mb-8 p-6 sm:p-7">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="tut-eyebrow">Quiz Review</span>
                    <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink">
                        {{ $attempt->quiz->title }}
                    </h1>
                    @if ($attempt->completed_at)
                        <p class="mt-1 text-xs text-tut-muted">
                            Dikumpulkan pada {{ $attempt->completed_at->format('d M Y, H:i') }}
                        </p>
                    @endif
                </div>

                @if ($passedReview)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-success-soft px-3.5 py-1 text-xs font-semibold text-tut-success">
                        ✓ LULUS
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-tut-danger-soft px-3.5 py-1 text-xs font-semibold text-tut-danger">
                        BELUM LULUS
                    </span>
                @endif
            </div>

            <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-tut-primary/20 bg-tut-primary-soft/60 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-primary">Nilai</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-primary">
                        {{ number_format((float) $attempt->score, 2) }}%
                    </p>
                </div>

                <div class="rounded-xl border border-emerald-200 bg-tut-success-soft/60 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-success">Benar</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-success">
                        {{ $attempt->correct_answers }}
                    </p>
                </div>

                <div class="rounded-xl border border-red-200 bg-tut-danger-soft/60 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-danger">Salah</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-danger">
                        {{ $attempt->wrong_answers }}
                    </p>
                </div>

                <div class="rounded-xl border border-tut-border bg-tut-surface-subtle/70 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-tut-muted">Kosong</p>
                    <p class="mt-1 font-mono text-2xl font-bold text-tut-ink-soft">
                        {{ $attempt->unanswered }}
                    </p>
                </div>
            </div>
        </section>

        {{-- QUESTIONS BREAKDOWN --}}
        <div class="space-y-5">
            @foreach ($attempt->quiz->questions as $index => $question)
                @php
                    $userAnswer = $attempt->answers->firstWhere('question_id', $question->id);
                    $correctAnswer = $question->answers->firstWhere('is_correct', true);
                @endphp

                <article class="tut-card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-4">
                        <span class="font-mono text-xs font-semibold text-tut-ink-soft">
                            Pertanyaan {{ $index + 1 }}
                        </span>

                        @if ($userAnswer && $userAnswer->is_correct)
                            <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                ✓ BENAR
                            </span>
                        @elseif ($userAnswer)
                            <span class="inline-flex items-center gap-1 rounded-full bg-tut-danger-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-danger">
                                ✕ SALAH
                            </span>
                        @else
                            <span class="tut-badge-neutral text-[11px]">
                                KOSONG
                            </span>
                        @endif
                    </div>

                    <div class="p-6">
                        <h2 class="text-base font-bold leading-snug text-tut-ink sm:text-lg">
                            {{ $question->question }}
                        </h2>

                        <div class="mt-5 space-y-2.5">
                            @foreach ($question->answers as $answer)
                                @php
                                    $isSelected = $userAnswer && $userAnswer->selected_answer_id == $answer->id;
                                @endphp

                                <div @class([
                                    'flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3.5 text-sm',
                                    'border-emerald-300 bg-tut-success-soft/70 text-tut-ink' => $answer->is_correct,
                                    'border-red-300 bg-tut-danger-soft/70 text-tut-ink' => $isSelected && ! $answer->is_correct,
                                    'border-tut-border bg-tut-surface text-tut-ink-soft' => ! $answer->is_correct && ! $isSelected,
                                ])>
                                    <div class="flex items-center gap-3">
                                        <span @class([
                                            'flex h-7 w-7 shrink-0 items-center justify-center rounded-lg font-mono text-xs font-bold',
                                            'bg-tut-success text-white' => $answer->is_correct,
                                            'bg-tut-danger text-white' => $isSelected && ! $answer->is_correct,
                                            'border border-tut-border bg-tut-surface-subtle text-tut-muted' => ! $answer->is_correct && ! $isSelected,
                                        ])>
                                            {{ chr(64 + $loop->iteration) }}
                                        </span>

                                        <span class="{{ $answer->is_correct || $isSelected ? 'font-semibold' : 'font-medium' }}">
                                            {{ $answer->answer }}
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($isSelected)
                                            <span class="rounded-full bg-tut-primary-soft px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-tut-primary">
                                                Jawaban Kamu
                                            </span>
                                        @endif

                                        @if ($answer->is_correct)
                                            <span class="rounded-full bg-tut-success px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white">
                                                Jawaban Benar
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @if (! $userAnswer)
                            <p class="mt-4 text-xs font-medium text-tut-muted">
                                Kamu tidak memilih jawaban untuk pertanyaan ini.
                            </p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </main>
</div>