<?php

use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Locked;

new #[Layout('layouts.app')] #[Title('Quiz Taking | TUT.EDU')]
class extends Component
{
    #[Locked]
    public int $courseId;

    #[Locked]
    public int $quizId;

    #[Locked]
    public ?int $attemptId = null;

    #[Locked]
    public ?int $resultAttemptId = null;

    #[Locked]
    public int $currentQuestionIndex = 0;

    /** @var array<int, int> */
    #[Locked]
    public array $selectedAnswers = [];

    /*
    |--------------------------------------------------------------------------
    | MOUNT
    |--------------------------------------------------------------------------
    */

    public function mount(int $course, int $quiz): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->courseId = $course;
        $this->quizId = $quiz;

        $quizModel = $this->getQuiz();

        // Pastikan User sudah mengikuti kelas.
        $this->ensureEnrollment();

        // Cari percobaan yang belum selesai.
        $existingAttempt = QuizAttempt::where('quiz_id', $this->quizId)
            ->where('user_id', Auth::id())
            ->whereNull('completed_at')
            ->latest('id')
            ->first();

        if ($existingAttempt) {
            $this->attemptId = $existingAttempt->id;
            $this->selectedAnswers = $this->fetchSelectedAnswers($existingAttempt);

            return;
        }

        $completedAttempt = QuizAttempt::where('quiz_id', $this->quizId)
            ->where('user_id', Auth::id())
            ->whereNotNull('completed_at')
            ->latest('id')
            ->first();

        if ($completedAttempt) {
            $this->resultAttemptId = $completedAttempt->id;
            $this->selectedAnswers = [];

            return;
        }

        // Pengunjung pertama kali langsung memulai percobaan agar soal dan pilihan jawaban langsung tampil.
        if ($quizModel->questions()->exists()) {
            $attempt = $this->createOrResumeActiveAttempt();
            $this->attemptId = $attempt->id;
            $this->resultAttemptId = null;
            $this->currentQuestionIndex = 0;
            $this->selectedAnswers = $this->fetchSelectedAnswers($attempt);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GET QUIZ
    |--------------------------------------------------------------------------
    */

    private function getQuiz(): Quiz
    {
        return Quiz::where('course_id', $this->courseId)
            ->whereHas('course', function ($query) {
                $query->where('status', 'published');
            })
            ->with('course')
            ->findOrFail($this->quizId);
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ENROLLMENT
    |--------------------------------------------------------------------------
    */

    private function ensureEnrollment(): void
    {
        $enrolled = DB::table('enrollments')
            ->where('user_id', Auth::id())
            ->where('course_id', $this->courseId)
            ->exists();

        abort_unless($enrolled, 403, 'Kamu belum terdaftar di kelas ini.');
    }

    /*
    |--------------------------------------------------------------------------
    | GET ACTIVE ATTEMPT
    |--------------------------------------------------------------------------
    */

    private function getAttempt(): ?QuizAttempt
    {
        if (! $this->attemptId) {
            return null;
        }

        return QuizAttempt::query()
            ->whereKey($this->attemptId)
            ->where('quiz_id', $this->quizId)
            ->where('user_id', Auth::id())
            ->whereNull('completed_at')
            ->whereHas('quiz', function ($query) {
                $query->where('course_id', $this->courseId);
            })
            ->first();
    }

    private function createOrResumeActiveAttempt(): QuizAttempt
    {
        return DB::transaction(function () {
            // Kunci baris quiz agar request lain menunggu.
            Quiz::query()
                ->whereKey($this->quizId)
                ->lockForUpdate()
                ->firstOrFail();

            // Periksa apakah masih ada attempt aktif.
            $existingAttempt = QuizAttempt::query()
                ->where('quiz_id', $this->quizId)
                ->where('user_id', Auth::id())
                ->whereNull('completed_at')
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($existingAttempt) {
                return $existingAttempt;
            }

            return QuizAttempt::create([
                'quiz_id' => $this->quizId,
                'user_id' => Auth::id(),
                'score' => 0,
                'correct_answers' => 0,
                'wrong_answers' => 0,
                'unanswered' => 0,
                'started_at' => now(),
            ]);
        });
    }

    /**
     * @return array<int, int>
     */
    private function fetchSelectedAnswers(?QuizAttempt $attempt): array
    {
        if (! $attempt) {
            return [];
        }

        return $attempt->answers()
            ->pluck('selected_answer_id', 'question_id')
            ->map(fn ($value) => (int) $value)
            ->toArray();
    }

    /*
    |--------------------------------------------------------------------------
    | START QUIZ
    |--------------------------------------------------------------------------
    */

    public function startQuiz(): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $quiz = $this->getQuiz();

        // Periksa enrollment.
        $this->ensureEnrollment();

        // Pastikan quiz memiliki pertanyaan.
        abort_if(
            $quiz->questions()->count() === 0,
            422,
            'Quiz belum memiliki pertanyaan.'
        );

        // Buat percobaan atau gunakan percobaan aktif.
        $attempt = $this->createOrResumeActiveAttempt();

        $this->attemptId = $attempt->id;
        $this->resultAttemptId = null;
        $this->currentQuestionIndex = 0;
        $this->selectedAnswers = $this->fetchSelectedAnswers($attempt);
    }

    /*
    |--------------------------------------------------------------------------
    | SELECT ANSWER
    |--------------------------------------------------------------------------
    */

    public function selectAnswer(int $questionId, int $answerId): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->ensureEnrollment();

        $attempt = $this->getAttempt();

        abort_if(! $attempt, 403, 'Percobaan tidak ditemukan.');

        // Pastikan pertanyaan berasal dari quiz ini.
        $question = $attempt->quiz
            ->questions()
            ->findOrFail($questionId);

        // Pastikan jawaban berasal dari pertanyaan tersebut.
        $answer = $question->answers()
            ->where('id', $answerId)
            ->firstOrFail();

        // Simpan atau perbarui jawaban.
        $attempt->answers()->updateOrCreate(
            [
                'question_id' => $question->id,
            ],
            [
                'selected_answer_id' => $answer->id,
                'is_correct' => false,
            ]
        );

        $this->selectedAnswers[$question->id] = (int) $answer->id;
    }

    /*
    |--------------------------------------------------------------------------
    | QUESTION NAVIGATION
    |--------------------------------------------------------------------------
    */

    public function goToQuestion(int $index): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->ensureEnrollment();

        abort_unless($this->getAttempt(), 403);

        $total = $this->getQuiz()->questions()->count();

        if ($index >= 0 && $index < $total) {
            $this->currentQuestionIndex = $index;
        }
    }

    public function previousQuestion(): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->ensureEnrollment();

        abort_unless($this->getAttempt(), 403);

        if ($this->currentQuestionIndex > 0) {
            $this->currentQuestionIndex--;
        }
    }

    public function nextQuestion(): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->ensureEnrollment();

        abort_unless($this->getAttempt(), 403);

        $total = $this->getQuiz()->questions()->count();

        if ($this->currentQuestionIndex < $total - 1) {
            $this->currentQuestionIndex++;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SUBMIT QUIZ & AUTOMATIC GRADING
    |--------------------------------------------------------------------------
    */

    public function submitQuiz(): void
    {
        abort_unless(Auth::user()?->role === 'user', 403);

        $this->ensureEnrollment();

        $attempt = $this->getAttempt();

        abort_if(! $attempt, 403, 'Percobaan tidak ditemukan.');

        $quiz = $this->getQuiz();

        DB::transaction(function () use ($attempt, $quiz) {

            // Kunci percobaan agar tidak diproses dua kali bersamaan.
            $lockedAttempt = QuizAttempt::whereKey($attempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $lockedAttempt->completed_at !== null,
                422,
                'Quiz sudah dikumpulkan.'
            );

            $questions = $quiz->questions()
                ->with('answers')
                ->get();

            $totalQuestions = $questions->count();

            abort_if(
                $totalQuestions === 0,
                422,
                'Quiz belum memiliki pertanyaan.'
            );

            // Ambil jawaban User.
            $userAnswers = $lockedAttempt->answers()
                ->get()
                ->keyBy('question_id');

            $correctCount = 0;
            $wrongCount = 0;

            foreach ($questions as $question) {

                $userAnswer = $userAnswers->get($question->id);

                // Pertanyaan tidak dijawab.
                if (! $userAnswer || ! $userAnswer->selected_answer_id) {
                    continue;
                }

                // Cari kunci jawaban yang benar.
                $correctAnswer = $question->answers
                    ->firstWhere('is_correct', true);

                $isCorrect = $correctAnswer !== null
                    && (int) $userAnswer->selected_answer_id === (int) $correctAnswer->id;

                // Simpan hasil pemeriksaan.
                $userAnswer->update([
                    'is_correct' => $isCorrect,
                ]);

                if ($isCorrect) {
                    $correctCount++;
                } else {
                    $wrongCount++;
                }
            }

            $answeredCount = $correctCount + $wrongCount;

            $unansweredCount = $totalQuestions - $answeredCount;

            // Hitung nilai berdasarkan jumlah seluruh pertanyaan.
            $score = ($correctCount / $totalQuestions) * 100;

            // Simpan hasil akhir.
            $lockedAttempt->update([
                'score' => round($score, 2),
                'correct_answers' => $correctCount,
                'wrong_answers' => $wrongCount,
                'unanswered' => $unansweredCount,
                'completed_at' => now(),
            ]);
        });

        // Tampilkan halaman hasil.
        $this->resultAttemptId = $attempt->id;
        $this->attemptId = null;
        $this->selectedAnswers = [];
        $this->currentQuestionIndex = 0;
    }

    /*
    |--------------------------------------------------------------------------
    | RENDER
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $quiz = $this->getQuiz();

        $attempt = $this->getAttempt();

        $resultAttempt = $this->resultAttemptId
            ? QuizAttempt::where('id', $this->resultAttemptId)
                ->where('quiz_id', $this->quizId)
                ->where('user_id', Auth::id())
                ->whereNotNull('completed_at')
                ->first()
            : null;

        // Ambil pertanyaan dan pilihan jawaban.
        // is_correct tidak dikirim ke tampilan User.
        $questions = $quiz->questions()
            ->with([
                'answers' => fn ($query) => $query
                    ->select([
                        'id',
                        'question_id',
                        'answer',
                        'sort_order',
                    ])
                    ->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get();

        $totalQuestions = $questions->count();
        $activeIndex = $totalQuestions > 0
            ? max(0, min($this->currentQuestionIndex, $totalQuestions - 1))
            : 0;

        $currentQuestion = $questions->get($activeIndex);

        // Baca jawaban yang tersimpan secara read-only tanpa operasi tulis atau mutasi state di render().
        $selectedAnswers = $this->fetchSelectedAnswers($attempt);
        $answeredCount = count($selectedAnswers);

        return view('components.learning.quiz', [
            'quiz' => $quiz,
            'attempt' => $attempt,
            'questions' => $questions,
            'currentQuestion' => $currentQuestion,
            'totalQuestions' => $totalQuestions,
            'selectedAnswers' => $selectedAnswers,
            'answeredCount' => $answeredCount,
            'resultAttempt' => $resultAttempt,
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    <main class="tut-container py-6 sm:py-8">
        {{-- BREADCRUMB & BACK --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('learning.show', ['course' => $courseId]) }}"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
            >
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke Learning Space</span>
            </a>

            <a
                href="{{ route('learning.quiz-history', ['course' => $courseId, 'quiz' => $quiz->id]) }}"
                class="text-xs font-semibold text-tut-primary hover:underline"
            >
                Lihat Riwayat Percobaan &rarr;
            </a>
        </div>

        {{-- QUIZ HEADER CARD --}}
        <header class="tut-card p-6 sm:p-7">
            <div class="flex flex-col justify-between gap-5 lg:flex-row lg:items-center">
                <div class="min-w-0 flex-1">
                    <span class="tut-eyebrow">Learning Space / Quiz</span>
                    <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                        {{ $quiz->title }}
                    </h1>
                    <p class="mt-1 text-sm font-medium text-tut-primary">
                        {{ $quiz->course->title }}
                    </p>
                    @if ($quiz->description)
                        <p class="mt-2 max-w-2xl text-sm leading-relaxed text-tut-muted">
                            {{ $quiz->description }}
                        </p>
                    @endif
                </div>

                <div class="flex shrink-0 flex-wrap gap-3">
                    <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-3">
                        <p class="text-[11px] font-medium text-tut-muted">Jumlah Soal</p>
                        <p class="mt-0.5 font-mono text-lg font-bold text-tut-ink">{{ $totalQuestions }} Soal</p>
                    </div>
                    <div class="rounded-xl border border-tut-border bg-tut-background px-4 py-3">
                        <p class="text-[11px] font-medium text-tut-muted">Minimum Lulus</p>
                        <p class="mt-0.5 font-mono text-lg font-bold text-tut-primary">{{ number_format((float) $quiz->passing_score, 0) }}%</p>
                    </div>
                </div>
            </div>
        </header>

        @if (session('success'))
            <div class="mt-5 rounded-tut-md border border-emerald-200 bg-tut-success-soft px-4 py-3 text-sm font-medium text-tut-success">
                {{ session('success') }}
            </div>
        @endif

        @if ($resultAttempt)
            {{-- HASIL EVALUASI QUIZ --}}
            @php
                $passed = (float) $resultAttempt->score >= (float) $quiz->passing_score;
                $totalResultQuestions = $resultAttempt->correct_answers + $resultAttempt->wrong_answers + $resultAttempt->unanswered;
            @endphp

            <section class="tut-card mx-auto mt-8 max-w-3xl overflow-hidden">
                <div class="border-b border-tut-border px-6 py-8 text-center sm:px-10 {{ $passed ? 'bg-tut-success-soft/70' : 'bg-tut-danger-soft/70' }}">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl {{ $passed ? 'bg-tut-success text-white' : 'bg-tut-danger text-white' }} shadow-tut-soft">
                        @if ($passed)
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                            </svg>
                        @else
                            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008z" />
                            </svg>
                        @endif
                    </div>

                    <h2 class="mt-4 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                        {{ $passed ? 'Selamat! Kamu Lulus!' : 'Belum Lulus' }}
                    </h2>

                    <p class="mt-1.5 text-sm text-tut-ink-soft">
                        {{ $passed
                            ? 'Kamu berhasil mencapai nilai minimum kelulusan pada evaluasi ini.'
                            : 'Jangan menyerah — tinjau kembali jawabanmu lalu coba lagi.' }}
                    </p>
                </div>

                <div class="p-6 sm:p-8">
                    <div class="text-center">
                        <span class="tut-eyebrow">Hasil Evaluasi</span>
                        <p class="mt-2 font-mono text-5xl font-bold tracking-tight text-tut-ink sm:text-6xl">
                            {{ number_format((float) $resultAttempt->score, 2) }}<span class="text-2xl text-tut-muted">%</span>
                        </p>
                        <p class="mt-2 text-xs font-medium text-tut-muted">
                            Minimum kelulusan: <strong class="text-tut-ink">{{ number_format((float) $quiz->passing_score, 0) }}%</strong>
                            @if ($resultAttempt->completed_at)
                                · Dikumpulkan {{ $resultAttempt->completed_at->format('d M Y, H:i') }}
                            @endif
                        </p>
                    </div>

                    <div class="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl border border-emerald-200 bg-tut-success-soft/60 p-4 text-center">
                            <p class="text-xs font-medium text-tut-success">Benar</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-success">{{ $resultAttempt->correct_answers }}</p>
                        </div>

                        <div class="rounded-xl border border-red-200 bg-tut-danger-soft/60 p-4 text-center">
                            <p class="text-xs font-medium text-tut-danger">Salah</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-danger">{{ $resultAttempt->wrong_answers }}</p>
                        </div>

                        <div class="rounded-xl border border-tut-border bg-tut-surface-subtle/70 p-4 text-center">
                            <p class="text-xs font-medium text-tut-muted">Kosong</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-ink-soft">{{ $resultAttempt->unanswered }}</p>
                        </div>

                        <div class="rounded-xl border border-tut-primary/20 bg-tut-primary-soft/60 p-4 text-center">
                            <p class="text-xs font-medium text-tut-primary">Total Soal</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-primary">{{ $totalResultQuestions }}</p>
                        </div>
                    </div>

                    <div class="mt-8 flex flex-col gap-3 border-t border-tut-border pt-6 sm:flex-row">
                        <a
                            href="{{ route('learning.quiz-review', [
                                'course' => $courseId,
                                'quiz' => $quiz->id,
                                'attempt' => $resultAttempt->id,
                            ]) }}"
                            class="tut-btn-primary flex-1 py-3"
                        >
                            <span>Review Jawaban</span>
                        </a>

                        <button
                            type="button"
                            wire:click="startQuiz"
                            wire:loading.attr="disabled"
                            wire:target="startQuiz"
                            class="tut-btn-accent flex-1 py-3"
                        >
                            <span wire:loading.remove wire:target="startQuiz">↻ Ulangi Quiz</span>
                            <span wire:loading wire:target="startQuiz">Menyiapkan Quiz...</span>
                        </button>

                        <a
                            href="{{ route('learning.show', ['course' => $courseId]) }}"
                            class="tut-btn-secondary flex-1 py-3"
                        >
                            <span>Kembali ke Kelas</span>
                        </a>
                    </div>
                </div>
            </section>

        @elseif ($attempt)
            {{-- ACTIVE QUIZ 2-COLUMN WORKSPACE --}}
            <div class="mt-6 grid items-start gap-6 lg:grid-cols-12">

                {{-- LEFT: ACTIVE QUESTION CARD --}}
                <div class="lg:col-span-8">
                    @if ($currentQuestion)
                        <section wire:key="quiz-question-{{ $currentQuestion->id }}" class="tut-card overflow-hidden">
                            <div class="border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-5 sm:px-7">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="tut-eyebrow">
                                        Pertanyaan {{ $currentQuestionIndex + 1 }} dari {{ $totalQuestions }}
                                    </span>

                                    @if (isset($selectedAnswers[$currentQuestion->id]))
                                        <span class="inline-flex items-center gap-1 rounded-full bg-tut-success-soft px-2.5 py-0.5 text-[11px] font-semibold text-tut-success">
                                            ✓ Tersimpan
                                        </span>
                                    @else
                                        <span class="tut-badge-neutral text-[11px]">Belum dijawab</span>
                                    @endif
                                </div>

                                <h2 class="mt-3 text-lg font-bold leading-snug text-tut-ink sm:text-xl">
                                    {{ $currentQuestion->question }}
                                </h2>
                            </div>

                            {{-- ANSWER OPTIONS --}}
                            <div class="space-y-3 p-6 sm:p-7">
                                <p class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                    Pilih satu jawaban yang benar
                                </p>

                                @foreach ($currentQuestion->answers as $answer)
                                    @php
                                        $isSelected = (int) ($selectedAnswers[$currentQuestion->id] ?? 0) === $answer->id;
                                    @endphp

                                    <label
                                        wire:key="quiz-answer-{{ $answer->id }}"
                                        class="flex w-full cursor-pointer items-center gap-3.5 rounded-xl border p-4 text-left transition-all {{ $isSelected ? 'border-tut-primary bg-tut-primary-soft/60 ring-2 ring-tut-primary/15' : 'border-tut-border bg-tut-surface hover:border-tut-border-strong hover:bg-tut-background' }}"
                                    >
                                        <input
                                            type="radio"
                                            name="question_{{ $currentQuestion->id }}"
                                            value="{{ $answer->id }}"
                                            @checked($isSelected)
                                            wire:click="selectAnswer({{ $currentQuestion->id }}, {{ $answer->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="selectAnswer"
                                            class="sr-only"
                                        >

                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg font-mono text-xs font-bold transition-colors {{ $isSelected ? 'bg-tut-primary text-white' : 'border border-tut-border bg-tut-surface-subtle text-tut-ink-soft' }}">
                                            {{ chr(64 + $loop->iteration) }}
                                        </span>

                                        <span class="flex-1 text-sm leading-relaxed {{ $isSelected ? 'font-semibold text-tut-ink' : 'font-medium text-tut-ink-soft' }}">
                                            {{ $answer->answer }}
                                        </span>

                                        @if ($isSelected)
                                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-tut-primary text-white">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                </svg>
                                            </span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>

                            {{-- QUESTION STEPPER FOOTER --}}
                            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-tut-border bg-tut-surface-subtle/40 px-6 py-4 sm:px-7">
                                <button
                                    type="button"
                                    wire:click="previousQuestion"
                                    @disabled($currentQuestionIndex === 0)
                                    class="tut-btn-secondary"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                                    </svg>
                                    <span>Sebelumnya</span>
                                </button>

                                @if ($currentQuestionIndex < $totalQuestions - 1)
                                    <button
                                        type="button"
                                        wire:click="nextQuestion"
                                        class="tut-btn-primary"
                                    >
                                        <span>Berikutnya</span>
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                                        </svg>
                                    </button>
                                @else
                                    <span class="rounded-full bg-tut-primary-soft px-3 py-1 font-mono text-xs font-semibold text-tut-primary">
                                        Pertanyaan Terakhir
                                    </span>
                                @endif
                            </div>
                        </section>
                    @else
                        <section class="tut-card p-8 text-center">
                            <p class="text-sm font-semibold text-tut-muted">
                                Belum ada pertanyaan pada kuis ini.
                            </p>
                        </section>
                    @endif
                </div>

                {{-- RIGHT: STICKY PROGRESS, NAVIGATOR & SUBMIT --}}
                <aside class="space-y-5 lg:sticky lg:top-20 lg:col-span-4">
                    {{-- PROGRESS & NAVIGATOR --}}
                    <div class="tut-card p-5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-tut-ink">Progres Pengerjaan</span>
                            <span class="font-mono font-semibold text-tut-primary">{{ $answeredCount }} / {{ $totalQuestions }}</span>
                        </div>

                        <div class="mt-2.5 h-2 overflow-hidden rounded-full bg-tut-surface-subtle">
                            <div
                                class="h-full rounded-full bg-tut-primary transition-all duration-300"
                                style="width: {{ $totalQuestions ? ($answeredCount / $totalQuestions) * 100 : 0 }}%"
                            ></div>
                        </div>

                        <div class="mt-5 border-t border-tut-border pt-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-tut-muted">
                                Navigasi Nomor Soal
                            </h3>

                            <div class="mt-3 grid grid-cols-5 gap-2">
                                @foreach ($questions as $index => $item)
                                    @php
                                        $isCurrentNav = $currentQuestionIndex === $index;
                                        $isAnsweredNav = isset($selectedAnswers[$item->id]);
                                    @endphp
                                    <button
                                        type="button"
                                        wire:click="goToQuestion({{ $index }})"
                                        wire:key="quiz-nav-{{ $item->id }}"
                                        class="flex h-10 items-center justify-center rounded-lg font-mono text-xs font-semibold transition-all {{ $isCurrentNav ? 'bg-tut-primary text-white shadow-tut-xs ring-2 ring-tut-primary/25' : ($isAnsweredNav ? 'bg-tut-accent text-tut-ink hover:bg-tut-accent-hover' : 'border border-tut-border bg-tut-surface text-tut-ink-soft hover:bg-tut-surface-subtle') }}"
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

                    {{-- SUBMIT PANEL --}}
                    @if ($totalQuestions > 0)
                        <div class="tut-card p-5">
                            <h3 class="text-sm font-bold text-tut-ink">Selesaikan Evaluasi</h3>
                            <p class="mt-1 text-xs leading-relaxed text-tut-muted">
                                Jawaban tersimpan otomatis setiap kali kamu memilih opsi.
                            </p>

                            @if ($answeredCount < $totalQuestions)
                                <div class="mt-3.5 rounded-lg border border-amber-200 bg-tut-warning-soft px-3.5 py-2.5 text-xs font-medium text-tut-warning">
                                    Masih ada <strong>{{ $totalQuestions - $answeredCount }}</strong> pertanyaan yang belum dijawab.
                                </div>
                            @else
                                <div class="mt-3.5 rounded-lg border border-emerald-200 bg-tut-success-soft px-3.5 py-2.5 text-xs font-medium text-tut-success">
                                    ✓ Semua pertanyaan sudah dijawab.
                                </div>
                            @endif

                            <button
                                type="button"
                                wire:click="submitQuiz"
                                wire:confirm="Apakah kamu yakin ingin mengumpulkan quiz? Jawaban tidak dapat diubah setelah dikumpulkan."
                                wire:loading.attr="disabled"
                                wire:target="submitQuiz"
                                class="tut-btn-primary mt-4 w-full py-3"
                            >
                                <span wire:loading.remove wire:target="submitQuiz">Kumpulkan Quiz &rarr;</span>
                                <span wire:loading wire:target="submitQuiz">Memeriksa Jawaban...</span>
                            </button>
                        </div>
                    @endif
                </aside>
            </div>

        @else
            {{-- FALLBACK START SCREEN --}}
            <section class="tut-card mx-auto mt-8 max-w-xl p-8 text-center">
                @if ($totalQuestions > 0)
                    <h2 class="text-xl font-bold text-tut-ink">Siap Mengerjakan Quiz?</h2>
                    <p class="mt-2 text-sm text-tut-muted">
                        Tekan tombol di bawah untuk memulai percobaan dan memuat seluruh pertanyaan.
                    </p>

                    <button
                        type="button"
                        wire:click="startQuiz"
                        wire:loading.attr="disabled"
                        wire:target="startQuiz"
                        class="tut-btn-primary mt-6 w-full py-3"
                    >
                        <span wire:loading.remove wire:target="startQuiz">Mulai Pengerjaan &rarr;</span>
                        <span wire:loading wire:target="startQuiz">Menyiapkan Quiz...</span>
                    </button>
                @else
                    <p class="text-sm font-semibold text-tut-muted">
                        Belum ada pertanyaan pada kuis ini.
                    </p>
                @endif
            </section>
        @endif
    </main>
</div>