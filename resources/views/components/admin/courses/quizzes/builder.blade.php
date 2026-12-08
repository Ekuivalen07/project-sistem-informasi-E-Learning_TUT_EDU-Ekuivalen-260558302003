<?php

use App\Models\Quiz;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Quiz Builder | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    #[Locked]
    public int $quizId;

    public string $question = '';

    /** @var list<string> */
    public array $answers = [
        '',
        '',
        '',
        '',
    ];

    public int $correctAnswer = 0;

    // Mode edit pertanyaan
    #[Locked]
    public ?int $editingQuestionId = null;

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
            ->findOrFail($this->quizId);
    }

    public function addAnswerSlot(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (count($this->answers) >= 6) {
            return;
        }

        $this->answers[] = '';
    }

    public function removeAnswerSlot(int $index): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        if (count($this->answers) <= 2 || ! array_key_exists($index, $this->answers)) {
            return;
        }

        unset($this->answers[$index]);
        $this->answers = array_values($this->answers);

        if ($this->correctAnswer === $index) {
            $this->correctAnswer = 0;
        } elseif ($this->correctAnswer > $index) {
            $this->correctAnswer--;
        }
    }

    public function editQuestion(int $questionId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $quiz = $this->getQuiz();

        $item = $quiz->questions()
            ->with(['answers' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->findOrFail($questionId);

        $this->editingQuestionId = $item->id;

        $this->question = $item->question;

        $orderedAnswers = $item->answers->values();
        $this->answers = $orderedAnswers->pluck('answer')->map(fn ($value) => (string) $value)->all();

        if (count($this->answers) < 2) {
            $this->answers = array_pad($this->answers, 2, '');
        }

        $correctIndex = $orderedAnswers->search(
            fn ($answer) => (bool) $answer->is_correct
        );

        $this->correctAnswer = $correctIndex !== false ? (int) $correctIndex : 0;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset(
            'question',
            'editingQuestionId'
        );

        $this->answers = ['', '', '', ''];
        $this->correctAnswer = 0;

        $this->resetValidation();
    }

    public function saveQuestion(): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $this->question = trim($this->question);
        $this->answers = array_values(array_map(fn ($value) => trim((string) $value), $this->answers));
        $maxCorrectIndex = max(0, count($this->answers) - 1);

        $data = $this->validate([
            'question' => ['required', 'string', 'max:5000'],
            'answers' => ['required', 'array', 'min:2', 'max:6'],
            'answers.*' => ['required', 'string', 'max:1000'],
            'correctAnswer' => ['required', 'integer', 'min:0', "max:{$maxCorrectIndex}"],
        ], [
            'answers.min' => 'Minimal harus terdapat 2 pilihan jawaban.',
            'answers.max' => 'Maksimal hanya diperbolehkan 6 pilihan jawaban.',
        ]);

        $quiz = $this->getQuiz();

        DB::transaction(function () use ($quiz, $data): void {
            if ($this->editingQuestionId !== null) {
                $question = $quiz->questions()
                    ->findOrFail($this->editingQuestionId);

                $question->update([
                    'question' => $data['question'],
                ]);

                $existingAnswers = $question->answers()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->values();

                foreach ($data['answers'] as $index => $answerText) {
                    $payload = [
                        'answer' => $answerText,
                        'is_correct' => $index === (int) $data['correctAnswer'],
                        'sort_order' => $index + 1,
                    ];

                    $existingAnswer = $existingAnswers->get($index);

                    if ($existingAnswer) {
                        $existingAnswer->update($payload);
                    } else {
                        $question->answers()->create($payload);
                    }
                }

                if ($existingAnswers->count() > count($data['answers'])) {
                    $idsToDelete = $existingAnswers
                        ->slice(count($data['answers']))
                        ->pluck('id');

                    $question->answers()->whereIn('id', $idsToDelete)->delete();
                }
            } else {
                $question = $quiz->questions()->create([
                    'question' => $data['question'],
                    'sort_order' => ((int) $quiz->questions()->max('sort_order')) + 1,
                ]);

                foreach ($data['answers'] as $index => $answerText) {
                    $question->answers()->create([
                        'answer' => $answerText,
                        'is_correct' => $index === (int) $data['correctAnswer'],
                        'sort_order' => $index + 1,
                    ]);
                }
            }
        });

        $wasEditing = $this->editingQuestionId !== null;

        $this->reset(
            'question',
            'editingQuestionId'
        );

        $this->answers = ['', '', '', ''];
        $this->correctAnswer = 0;

        session()->flash(
            'success',
            $wasEditing
                ? 'Pertanyaan berhasil diperbarui.'
                : 'Pertanyaan berhasil ditambahkan.'
        );
    }

    public function deleteQuestion(int $questionId): void
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        $quiz = $this->getQuiz();

        if ($quiz->attempts()->exists()) {
            session()->flash('error', 'Pertanyaan tidak dapat dihapus karena kuis sudah memiliki riwayat pengerjaan peserta.');

            return;
        }

        $question = $quiz->questions()->findOrFail($questionId);

        DB::transaction(function () use ($question): void {
            $question->answers()->delete();
            $question->delete();
        });

        if ($this->editingQuestionId === $questionId) {
            $this->cancelEdit();
        }

        session()->flash('success', 'Pertanyaan berhasil dihapus.');
    }

    public function render()
    {
        $quiz = $this->getQuiz()->load([
            'course',
            'questions.answers',
        ]);

        return view('components.admin.courses.quizzes.builder', [
            'quiz' => $quiz,
        ]);
    }
};
?>

<x-admin-shell>
    {{-- TOP BAR --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <a
            href="{{ route('admin.courses.quizzes.index', ['course' => $courseId]) }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary"
        >
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke Daftar Quiz</span>
        </a>

        <a
            href="{{ route('admin.courses.quizzes.preview', ['course' => $courseId, 'quiz' => $quizId]) }}"
            class="tut-btn-primary py-2 text-xs"
        >
            Preview Quiz &rarr;
        </a>
    </div>

    {{-- QUIZ CONTEXT HEADER --}}
    <header class="tut-card mb-6 p-6">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
            <div>
                <span class="tut-eyebrow">Quiz Creator Workspace</span>
                <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                    {{ $quiz->title }}
                </h1>
                <p class="mt-1 text-sm text-tut-muted">
                    Kelas: <strong class="font-semibold text-tut-ink">{{ $quiz->course->title }}</strong>
                </p>
                @if ($quiz->description)
                    <p class="mt-2 max-w-2xl text-xs leading-relaxed text-tut-muted">
                        {{ $quiz->description }}
                    </p>
                @endif
            </div>

            <div class="flex shrink-0 flex-wrap gap-2">
                <span class="tut-badge-accent px-3 py-1 font-mono text-xs">
                    Lulus: {{ number_format((float) $quiz->passing_score, 0) }}%
                </span>
                <span class="tut-badge-neutral px-3 py-1 font-mono text-xs">
                    {{ $quiz->questions->count() }} Soal
                </span>
            </div>
        </div>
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

    {{-- QUESTION CREATOR FORM --}}
    <section class="tut-card p-6 {{ $editingQuestionId ? 'ring-2 ring-tut-primary/20' : '' }}">
        <div class="flex items-center justify-between gap-3 border-b border-tut-border pb-4">
            <div>
                <span class="tut-eyebrow">Question Creator</span>
                <h2 class="mt-0.5 text-lg font-bold text-tut-ink">
                    {{ $editingQuestionId ? 'Edit Pertanyaan' : 'Tambah Pertanyaan Baru' }}
                </h2>
            </div>
            @if ($editingQuestionId)
                <span class="tut-badge-accent text-[10px]">Mode Edit</span>
            @endif
        </div>

        <form wire:submit="saveQuestion" class="mt-5 space-y-5">
            <div>
                <label for="admin-question-text" class="tut-label">Isi Pertanyaan *</label>
                <textarea
                    id="admin-question-text"
                    wire:model="question"
                    rows="3"
                    required
                    placeholder="Tuliskan pertanyaan kuis di sini..."
                    class="tut-input resize-y leading-relaxed"
                ></textarea>
                @error('question')
                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-tut-ink">Pilihan Jawaban (2–6 Opsi)</h3>
                        <p class="text-xs text-tut-muted">
                            Isi 2 hingga 6 pilihan jawaban dan tandai satu jawaban sebagai kunci yang benar.
                        </p>
                    </div>
                    @if (count($answers) < 6)
                        <button
                            type="button"
                            wire:click="addAnswerSlot"
                            class="tut-btn-secondary px-3 py-1.5 text-xs"
                        >
                            + Tambah Pilihan
                        </button>
                    @endif
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($answers as $index => $answer)
                        @php
                            $isCorrectSlot = (int) $correctAnswer === $index;
                        @endphp
                        <div
                            wire:key="answer-input-{{ $index }}"
                            class="rounded-xl border p-4 transition-colors {{ $isCorrectSlot ? 'border-emerald-300 bg-tut-success-soft/45' : 'border-tut-border bg-tut-background' }}"
                        >
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg font-mono text-xs font-bold {{ $isCorrectSlot ? 'bg-tut-success text-white' : 'border border-tut-border bg-tut-surface text-tut-ink-soft' }}">
                                    {{ chr(65 + $index) }}
                                </span>

                                <input
                                    id="admin-answer-{{ $index }}"
                                    wire:model="answers.{{ $index }}"
                                    type="text"
                                    required
                                    maxlength="1000"
                                    placeholder="Masukkan pilihan {{ chr(65 + $index) }}"
                                    aria-label="Pilihan jawaban {{ chr(65 + $index) }}"
                                    class="tut-input min-w-0 flex-1"
                                >

                                @if (count($answers) > 2)
                                    <button
                                        type="button"
                                        wire:click="removeAnswerSlot({{ $index }})"
                                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-red-200 bg-tut-danger-soft text-xs font-bold text-tut-danger hover:bg-red-100"
                                        aria-label="Hapus pilihan {{ chr(65 + $index) }}"
                                    >
                                        &times;
                                    </button>
                                @endif
                            </div>

                            @error('answers.' . $index)
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror

                            <label class="mt-3 inline-flex cursor-pointer items-center gap-2 text-xs font-semibold {{ $isCorrectSlot ? 'text-tut-success' : 'text-tut-muted' }}">
                                <input
                                    wire:model.live="correctAnswer"
                                    type="radio"
                                    value="{{ $index }}"
                                    class="h-4 w-4 accent-tut-primary"
                                >
                                <span>Jadikan jawaban benar</span>
                            </label>
                        </div>
                    @endforeach
                </div>

                @error('answers')
                    <p class="mt-2 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
                @error('correctAnswer')
                    <p class="mt-2 text-xs font-medium text-tut-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap gap-3 border-t border-tut-border pt-4">
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="saveQuestion"
                    class="tut-btn-primary px-6"
                >
                    <span wire:loading.remove wire:target="saveQuestion">
                        {{ $editingQuestionId ? 'Simpan Perubahan' : '+ Simpan Pertanyaan' }}
                    </span>
                    <span wire:loading wire:target="saveQuestion">Menyimpan...</span>
                </button>

                @if ($editingQuestionId)
                    <button type="button" wire:click="cancelEdit" class="tut-btn-secondary">
                        Batal Edit
                    </button>
                @endif
            </div>
        </form>
    </section>

    {{-- QUESTION LIBRARY --}}
    <section class="mt-10">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <span class="tut-eyebrow">Question Library</span>
                <h2 class="mt-1 text-xl font-bold text-tut-ink">Daftar Pertanyaan</h2>
            </div>
            <span class="font-mono text-xs text-tut-muted">{{ $quiz->questions->count() }} Pertanyaan</span>
        </div>

        <div class="space-y-4">
            @forelse ($quiz->questions as $item)
                <article wire:key="question-{{ $item->id }}" class="tut-card overflow-hidden">
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-4">
                        <div class="min-w-0 flex-1">
                            <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                Pertanyaan {{ $loop->iteration }}
                            </span>
                            <h3 class="mt-1 text-base font-bold leading-snug text-tut-ink">
                                {{ $item->question }}
                            </h3>
                        </div>

                        <div class="flex shrink-0 gap-2">
                            <button
                                type="button"
                                wire:click="editQuestion({{ $item->id }})"
                                class="tut-btn-secondary px-3 py-1.5 text-xs"
                            >
                                Edit
                            </button>

                            <button
                                type="button"
                                wire:click="deleteQuestion({{ $item->id }})"
                                wire:confirm="Yakin ingin menghapus pertanyaan beserta semua pilihan jawabannya?"
                                class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>

                    <div class="space-y-2 p-5 sm:p-6">
                        @foreach ($item->answers as $answer)
                            <div class="flex items-center gap-3 rounded-xl border px-3.5 py-2.5 text-sm {{ $answer->is_correct ? 'border-emerald-300 bg-tut-success-soft/65' : 'border-tut-border bg-tut-background' }}">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg font-mono text-xs font-bold {{ $answer->is_correct ? 'bg-tut-success text-white' : 'border border-tut-border bg-tut-surface text-tut-muted' }}">
                                    {{ chr(64 + $answer->sort_order) }}
                                </span>

                                <p class="flex-1 {{ $answer->is_correct ? 'font-semibold text-tut-ink' : 'font-medium text-tut-ink-soft' }}">
                                    {{ $answer->answer }}
                                </p>

                                @if ($answer->is_correct)
                                    <span class="rounded-full bg-tut-success px-2.5 py-0.5 text-[10px] font-semibold text-white">
                                        ✓ Benar
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="rounded-tut-card border border-dashed border-tut-border-strong bg-tut-surface p-10 text-center">
                    <h3 class="text-base font-bold text-tut-ink">Belum Ada Pertanyaan</h3>
                    <p class="mt-1 text-xs text-tut-muted">
                        Tambahkan pertanyaan pertama menggunakan formulir di atas.
                    </p>
                </div>
            @endforelse
        </div>
    </section>
</x-admin-shell>