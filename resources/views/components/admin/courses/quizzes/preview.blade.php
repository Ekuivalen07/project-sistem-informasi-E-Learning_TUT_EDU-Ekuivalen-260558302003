<?php

use App\Models\Quiz;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Preview Quiz | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    #[Locked]
    public int $quizId;

    public int $currentQuestionIndex = 0;

    // Jawaban hanya disimpan sementara di state Livewire.
    public array $selectedAnswers = [];

    public function mount(int $course, int $quiz): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->courseId = $course;
        $this->quizId = $quiz;

        $this->getQuiz();
    }

    private function getQuiz(): Quiz
    {
        return Quiz::where('course_id', $this->courseId)
            ->with([
                'course',
                'questions' => fn ($query) => $query->orderBy('sort_order'),
                'questions.answers' => fn ($query) => $query->orderBy('sort_order'),
            ])
            ->findOrFail($this->quizId);
    }

    public function goToQuestion(int $index): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $quiz = $this->getQuiz();

        if ($index < 0 || $index >= $quiz->questions->count()) {
            return;
        }

        $this->currentQuestionIndex = $index;
    }

    public function previousQuestion(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if ($this->currentQuestionIndex > 0) {
            $this->currentQuestionIndex--;
        }
    }

    public function nextQuestion(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $quiz = $this->getQuiz();

        if ($this->currentQuestionIndex < $quiz->questions->count() - 1) {
            $this->currentQuestionIndex++;
        }
    }

    public function render()
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $quiz = $this->getQuiz();

        $questions = $quiz->questions;

        $totalQuestions = $questions->count();

        $currentQuestion = $questions->get(
            $this->currentQuestionIndex
        );

        $answeredCount = collect($this->selectedAnswers)
            ->filter(fn ($answer) => filled($answer))
            ->count();

        return view('components.admin.courses.quizzes.preview', [
            'quiz' => $quiz,
            'questions' => $questions,
            'currentQuestion' => $currentQuestion,
            'totalQuestions' => $totalQuestions,
            'answeredCount' => $answeredCount,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- TOP BAR --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <a
            href="{{ route('admin.courses.quizzes.builder', ['course' => $courseId, 'quiz' => $quizId]) }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Quiz Builder</span>
        </a>

        <span class="tut-badge-accent px-3 py-1 font-mono text-[11px] uppercase">
            Mode Preview
        </span>
    </div>

    {{-- QUIZ HEADER --}}
    <header class="tut-card p-6">
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <div>
                <span class="tut-eyebrow">Quiz Preview · {{ $quiz->course->title }}</span>
                <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                    {{ $quiz->title }}
                </h1>
                <p class="mt-1.5 text-sm text-tut-muted">
                    {{ $quiz->description ?: 'Simulasi tampilan kuis dari sisi peserta.' }}
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap gap-3">
                <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-2.5">
                    <p class="text-[11px] font-medium text-tut-muted">Jumlah Soal</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-tut-ink">{{ $totalQuestions }} Soal</p>
                </div>
                <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-2.5">
                    <p class="text-[11px] font-medium text-tut-muted">Passing Score</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-tut-primary">{{ number_format((float) $quiz->passing_score, 0) }}%</p>
                </div>
            </div>
        </div>
    </header>

    @if ($totalQuestions > 0)
        {{-- 2-COLUMN PREVIEW WORKSPACE (IDENTIK DENGAN SISI PESERTA) --}}
        <div class="mt-6 grid items-start gap-6 lg:grid-cols-12">
            {{-- LEFT: QUESTION CARD --}}
            <div class="lg:col-span-8">
                @if ($currentQuestion)
                    <section wire:key="preview-question-{{ $currentQuestion->id }}" class="tut-card overflow-hidden">
                        <div class="border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-5">
                            <span class="tut-eyebrow">
                                Pertanyaan {{ $currentQuestionIndex + 1 }} dari {{ $totalQuestions }}
                            </span>
                            <h2 class="mt-2.5 text-lg font-bold leading-snug text-tut-ink sm:text-xl">
                                {{ $currentQuestion->question }}
                            </h2>
                        </div>

                        <div class="space-y-3 p-6">
                            <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                Pilih salah satu jawaban
                            </p>

                            @foreach ($currentQuestion->answers as $answer)
                                @php
                                    $isSelectedPreview = (string) ($selectedAnswers[$currentQuestion->id] ?? '') === (string) $answer->id;
                                @endphp
                                <label
                                    wire:key="preview-answer-{{ $answer->id }}"
                                    class="flex cursor-pointer items-center gap-3.5 rounded-xl border p-4 transition-all {{ $isSelectedPreview ? 'border-tut-primary bg-tut-primary-soft/60 ring-2 ring-tut-primary/15' : 'border-tut-border bg-tut-surface hover:border-tut-border-strong hover:bg-tut-background' }}"
                                >
                                    <input
                                        type="radio"
                                        wire:model.live="selectedAnswers.{{ $currentQuestion->id }}"
                                        value="{{ $answer->id }}"
                                        class="sr-only"
                                    >

                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg font-mono text-xs font-bold {{ $isSelectedPreview ? 'bg-tut-primary text-white' : 'border border-tut-border bg-tut-surface-subtle text-tut-ink-soft' }}">
                                        {{ chr(64 + $loop->iteration) }}
                                    </span>

                                    <span class="flex-1 text-sm {{ $isSelectedPreview ? 'font-semibold text-tut-ink' : 'font-medium text-tut-ink-soft' }}">
                                        {{ $answer->answer }}
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-tut-border bg-tut-surface-subtle/40 px-6 py-4">
                            <button
                                type="button"
                                wire:click="previousQuestion"
                                @disabled($currentQuestionIndex === 0)
                                class="tut-btn-secondary"
                            >
                                &larr; Sebelumnya
                            </button>

                            @if ($currentQuestionIndex < $totalQuestions - 1)
                                <button type="button" wire:click="nextQuestion" class="tut-btn-primary">
                                    Berikutnya &rarr;
                                </button>
                            @else
                                <span class="rounded-full bg-tut-primary-soft px-3 py-1 font-mono text-xs font-semibold text-tut-primary">
                                    Pertanyaan Terakhir ✓
                                </span>
                            @endif
                        </div>
                    </section>
                @endif
            </div>

            {{-- RIGHT: PROGRESS, NAVIGATOR & NOTICE --}}
            <aside class="space-y-5 lg:sticky lg:top-8 lg:col-span-4">
                <div class="tut-card p-5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-tut-ink">Progres Preview</span>
                        <span class="font-mono font-semibold text-tut-primary">{{ $answeredCount }} / {{ $totalQuestions }}</span>
                    </div>

                    <div class="mt-2.5 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                        <div
                            class="h-full rounded-full bg-tut-primary transition-all duration-300"
                            style="width: {{ ($answeredCount / $totalQuestions) * 100 }}%"
                        ></div>
                    </div>

                    <div class="mt-5 border-t border-tut-border pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                            Navigasi Pertanyaan
                        </h3>

                        <div class="mt-3 grid grid-cols-5 gap-2">
                            @foreach ($questions as $index => $questionItem)
                                @php
                                    $isCurrentPreview = $currentQuestionIndex === $index;
                                    $isAnsweredPreview = filled($selectedAnswers[$questionItem->id] ?? null);
                                @endphp
                                <button
                                    type="button"
                                    wire:click="goToQuestion({{ $index }})"
                                    wire:key="preview-nav-{{ $questionItem->id }}"
                                    class="flex h-10 items-center justify-center rounded-lg font-mono text-xs font-semibold transition-all {{ $isCurrentPreview ? 'bg-tut-primary text-white shadow-tut-xs' : ($isAnsweredPreview ? 'bg-tut-accent text-tut-ink' : 'border border-tut-border bg-tut-surface text-tut-ink-soft hover:bg-tut-surface-subtle') }}"
                                >
                                    {{ $index + 1 }}
                                </button>
                            @endforeach
                        </div>

                        <div class="mt-4 flex flex-wrap gap-3 text-[11px] text-tut-muted">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-sm bg-tut-primary"></span> Aktif
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-sm bg-tut-accent ring-1 ring-tut-ink/15"></span> Dijawab
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-sm border border-tut-border-strong bg-tut-surface"></span> Belum
                            </span>
                        </div>
                    </div>
                </div>

                <div class="rounded-tut-card border border-tut-primary/20 bg-tut-primary-soft/60 p-5 text-xs">
                    <p class="font-semibold text-tut-primary">Informasi Mode Preview</p>
                    <p class="mt-1.5 leading-relaxed text-tut-ink-soft">
                        Jawaban yang dipilih hanya untuk simulasi tampilan. Nilai tidak dihitung, kunci jawaban tidak ditampilkan, dan tidak ada riwayat percobaan yang disimpan.
                    </p>
                </div>
            </aside>
        </div>
    @else
        <section class="mt-6 rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
            <h3 class="text-base font-bold text-tut-ink">Belum Ada Pertanyaan</h3>
            <p class="mt-1 text-xs text-tut-muted">
                Tambahkan pertanyaan melalui Quiz Builder sebelum melakukan preview.
            </p>
            <a
                href="{{ route('admin.courses.quizzes.builder', ['course' => $courseId, 'quiz' => $quizId]) }}"
                class="tut-btn-primary mt-5"
            >
                Buka Quiz Builder &rarr;
            </a>
        </section>
    @endif
</x-admin-shell>