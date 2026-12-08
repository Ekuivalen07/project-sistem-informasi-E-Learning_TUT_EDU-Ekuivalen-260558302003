<?php

use App\Models\Course;
use App\Models\QuizAnswer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Quiz Management | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    public string $quizTitle = '';
    public string $quizDescription = '';
    public string $passingScore = '70';

    public function mount(int $course): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->courseId = $course;

        Course::findOrFail($course);
    }

    public function saveQuiz(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $data = $this->validate([
            'quizTitle' => ['required', 'string', 'max:200'],
            'quizDescription' => ['nullable', 'string', 'max:2000'],
            'passingScore' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $course = Course::findOrFail($this->courseId);

        $course->quizzes()->create([
            'title' => $data['quizTitle'],
            'description' => $data['quizDescription'],
            'passing_score' => $data['passingScore'],
        ]);

        $this->reset('quizTitle', 'quizDescription');
        $this->passingScore = '70';

        session()->flash('success', 'Quiz berhasil dibuat.');
    }

    public function deleteQuiz(int $quizId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $course = Course::findOrFail($this->courseId);

        $quiz = $course->quizzes()->findOrFail($quizId);

        if ($quiz->attempts()->exists()) {
            session()->flash('error', 'Quiz tidak dapat dihapus karena sudah memiliki riwayat pengerjaan peserta.');

            return;
        }

        DB::transaction(function () use ($quiz): void {
            $questionIds = $quiz->questions()->pluck('id');

            if ($questionIds->isNotEmpty()) {
                QuizAnswer::whereIn('question_id', $questionIds)->delete();
                $quiz->questions()->delete();
            }

            $quiz->delete();
        });

        session()->flash('success', 'Quiz berhasil dihapus.');
    }

    public function render()
    {
        $course = Course::with([
            'category',
            'quizzes.questions',
            'quizzes.attempts',
        ])->findOrFail($this->courseId);

        return view('components.admin.courses.quizzes.index', [
            'course' => $course,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- TOP BAR & WORKSPACE TABS --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a
            href="{{ route('admin.courses.curriculum', ['course' => $courseId]) }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Kurikulum</span>
        </a>

        <div class="inline-flex items-center rounded-xl border border-tut-border bg-tut-surface p-1 shadow-tut-xs">
            <a
                href="{{ route('admin.courses.curriculum', ['course' => $courseId]) }}"
                class="rounded-lg px-3.5 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink"
            >
                Kurikulum
            </a>
            <a
                href="{{ route('admin.courses.quizzes.index', ['course' => $courseId]) }}"
                class="rounded-lg bg-tut-primary px-3.5 py-1.5 text-xs font-semibold text-white shadow-tut-xs"
            >
                Quiz Management
            </a>
        </div>
    </div>

    {{-- HEADER --}}
    <header class="tut-card mb-6 p-6">
        <span class="tut-eyebrow">Admin Workspace</span>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
            Quiz Management
        </h1>
        <p class="mt-1 text-sm text-tut-muted">
            Kelola evaluasi pembelajaran untuk kelas: <strong class="font-semibold text-tut-ink">{{ $course->title }}</strong>
        </p>
    </header>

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

    {{-- CREATE QUIZ FORM --}}
    <section class="tut-card p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border pb-4">
            <div>
                <span class="tut-eyebrow">Quiz Creator</span>
                <h2 class="mt-0.5 text-lg font-bold text-tut-ink">Buat Quiz Baru</h2>
            </div>
            <span class="tut-badge-primary font-mono text-[10px] uppercase">Admin</span>
        </div>

        <form wire:submit="saveQuiz" class="mt-5 space-y-4">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="md:col-span-2">
                    <label for="admin-quiz-title" class="tut-label">Judul Quiz *</label>
                    <input
                        id="admin-quiz-title"
                        wire:model="quizTitle"
                        type="text"
                        required
                        maxlength="200"
                        placeholder="Contoh: Evaluasi Dasar HTML"
                        class="tut-input"
                    >
                    @error('quizTitle')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="admin-quiz-passing-score" class="tut-label">Nilai Minimum Kelulusan (%) *</label>
                    <div class="relative">
                        <input
                            id="admin-quiz-passing-score"
                            wire:model="passingScore"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            required
                            class="tut-input pr-10 font-mono"
                        >
                        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3.5 font-mono text-xs font-bold text-tut-muted">%</span>
                    </div>
                    @error('passingScore')
                        <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="admin-quiz-description" class="tut-label">Deskripsi Quiz</label>
                <textarea
                    id="admin-quiz-description"
                    wire:model="quizDescription"
                    rows="3"
                    placeholder="Jelaskan tujuan dan materi yang akan dievaluasi..."
                    class="tut-input resize-y"
                ></textarea>
                @error('quizDescription')
                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
            </div>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="saveQuiz"
                class="tut-btn-primary px-6"
            >
                <span wire:loading.remove wire:target="saveQuiz">+ Simpan Quiz</span>
                <span wire:loading wire:target="saveQuiz">Menyimpan...</span>
            </button>
        </form>
    </section>

    {{-- QUIZ LIBRARY --}}
    <section class="mt-10">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <span class="tut-eyebrow">Quiz Library</span>
                <h2 class="mt-1 text-xl font-bold text-tut-ink">Daftar Quiz</h2>
            </div>
            <span class="font-mono text-xs text-tut-muted">{{ $course->quizzes->count() }} Quiz</span>
        </div>

        <div class="space-y-5">
            @forelse ($course->quizzes as $quiz)
                <article wire:key="quiz-{{ $quiz->id }}" class="tut-card overflow-hidden">
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-4">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                Quiz #{{ $loop->iteration }}
                            </span>
                            <h3 class="mt-1 text-lg font-bold text-tut-ink">{{ $quiz->title }}</h3>
                            <p class="mt-1 text-xs text-tut-muted">
                                {{ $quiz->description ?: 'Tidak ada deskripsi.' }}
                            </p>
                        </div>

                        <button
                            type="button"
                            wire:click="deleteQuiz({{ $quiz->id }})"
                            wire:confirm="Yakin ingin menghapus quiz ini beserta pertanyaan dan riwayat pengerjaannya?"
                            wire:loading.attr="disabled"
                            class="inline-flex shrink-0 items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                        >
                            Hapus Quiz
                        </button>
                    </div>

                    <div class="grid gap-3 p-6 sm:grid-cols-3">
                        <div class="rounded-xl border border-tut-border bg-tut-background p-4">
                            <p class="text-xs font-medium text-tut-muted">Pertanyaan</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $quiz->questions->count() }}</p>
                        </div>

                        <div class="rounded-xl border border-tut-border bg-tut-background p-4">
                            <p class="text-xs font-medium text-tut-muted">Percobaan</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-ink">{{ $quiz->attempts->count() }}</p>
                        </div>

                        <div class="rounded-xl border border-tut-border bg-tut-background p-4">
                            <p class="text-xs font-medium text-tut-muted">Passing Score</p>
                            <p class="mt-1 font-mono text-2xl font-bold text-tut-primary">{{ number_format((float) $quiz->passing_score, 0) }}%</p>
                        </div>
                    </div>

                    <div class="flex flex-col justify-between gap-3 border-t border-tut-border bg-tut-surface-subtle/30 px-6 py-4 sm:flex-row sm:items-center">
                        <p class="text-xs text-tut-muted">
                            Dibuat pada: <span class="font-mono text-tut-ink-soft">{{ $quiz->created_at?->format('d M Y, H:i') }}</span>
                        </p>

                        <div class="flex flex-wrap items-center gap-2">
                            <a
                                href="{{ route('admin.courses.quizzes.preview', ['course' => $courseId, 'quiz' => $quiz->id]) }}"
                                class="tut-btn-secondary py-2 text-xs"
                            >
                                Preview Quiz
                            </a>

                            <a
                                href="{{ route('admin.courses.quizzes.builder', ['course' => $courseId, 'quiz' => $quiz->id]) }}"
                                class="tut-btn-primary py-2 text-xs"
                            >
                                Kelola Pertanyaan &rarr;
                            </a>
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-12 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-tut-primary-soft text-tut-primary">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-base font-bold text-tut-ink">Belum Ada Quiz</h3>
                    <p class="mt-1 text-xs text-tut-muted">
                        Mulai buat quiz pertama di atas untuk mengevaluasi pemahaman peserta kelas ini.
                    </p>
                </div>
            @endforelse
        </div>
    </section>
</x-admin-shell>