<?php

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizQuestion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.app')] #[Title('Kelola Kuis | TUT.EDU')]
class extends Component {
    #[Locked]
    public int $courseId;

    #[Locked]
    public ?int $selectedQuizId = null;

    #[Locked]
    public ?int $editingQuizId = null;

    public string $quizTitle = '';
    public string $quizDescription = '';
    public string $passingScore = '70';

    #[Locked]
    public ?int $editingQuestionId = null;

    public string $questionText = '';
    public array $answerOptions = ['', '', '', ''];
    public int $correctOptionIndex = 0;

    #[Locked]
    public ?int $editingAnswerId = null;

    public string $editingAnswerText = '';

    #[Locked]
    public ?int $addingAnswerQuestionId = null;

    public string $newAnswerText = '';

    public function mount(int $course): void
    {
        $this->courseId = $course;
        $courseModel = $this->ownedCourse();

        $firstQuiz = $courseModel->quizzes()->orderBy('id')->first();
        if ($firstQuiz) {
            $this->selectedQuizId = $firstQuiz->id;
        }
    }

    private function ownedCourse(): Course
    {
        if (! Auth::check()) {
            abort(403);
        }

        $course = Course::findOrFail($this->courseId);

        if (Auth::user()->role !== 'admin' && (int) $course->creator_id !== (int) Auth::id()) {
            abort(403);
        }

        return $course;
    }

    private function editableCourse(): Course
    {
        $course = $this->ownedCourse();

        if (Auth::user()->role !== 'admin' && ! in_array($course->status, ['draft', 'rejected'], true)) {
            abort(403);
        }

        return $course;
    }

    private function selectedQuiz(Course $course): Quiz
    {
        if ($this->selectedQuizId === null) {
            abort(404);
        }

        return $course->quizzes()->findOrFail($this->selectedQuizId);
    }

    public function selectQuiz(int $quizId): void
    {
        $course = $this->ownedCourse();
        $quiz = $course->quizzes()->findOrFail($quizId);

        $this->selectedQuizId = $quiz->id;
        $this->cancelQuestionEdit();
        $this->cancelAnswerEdit();
        $this->cancelAddAnswer();
    }

    public function editQuiz(int $quizId): void
    {
        $course = $this->editableCourse();
        $quiz = $course->quizzes()->findOrFail($quizId);

        $this->editingQuizId = $quiz->id;
        $this->quizTitle = $quiz->title;
        $this->quizDescription = $quiz->description ?? '';
        $this->passingScore = rtrim(rtrim((string) $quiz->passing_score, '0'), '.');
        if ($this->passingScore === '') {
            $this->passingScore = '0';
        }

        $this->resetValidation();
    }

    public function cancelQuizEdit(): void
    {
        $this->editingQuizId = null;
        $this->quizTitle = '';
        $this->quizDescription = '';
        $this->passingScore = '70';
        $this->resetValidation();
    }

    public function saveQuiz(): void
    {
        $course = $this->editableCourse();

        $this->quizTitle = trim($this->quizTitle);
        $this->quizDescription = trim($this->quizDescription);

        $validated = $this->validate([
            'quizTitle' => ['required', 'string', 'max:200'],
            'quizDescription' => ['nullable', 'string', 'max:2000'],
            'passingScore' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'quizTitle.required' => 'Judul kuis wajib diisi.',
            'passingScore.required' => 'Passing score wajib diisi.',
            'passingScore.min' => 'Passing score minimal 0.',
            'passingScore.max' => 'Passing score maksimal 100.',
        ]);

        $payload = [
            'title' => $validated['quizTitle'],
            'description' => $validated['quizDescription'] !== '' ? $validated['quizDescription'] : null,
            'passing_score' => $validated['passingScore'],
        ];

        if ($this->editingQuizId !== null) {
            $quiz = $course->quizzes()->findOrFail($this->editingQuizId);
            $quiz->update($payload);
            $this->selectedQuizId = $quiz->id;
            $message = 'Kuis berhasil diperbarui.';
        } else {
            $quiz = $course->quizzes()->create($payload);
            $this->selectedQuizId = $quiz->id;
            $message = 'Kuis berhasil dibuat.';
        }

        $this->cancelQuizEdit();
        session()->flash('success', $message);
    }

    public function deleteQuiz(int $quizId): void
    {
        $course = $this->editableCourse();
        $quiz = $course->quizzes()->findOrFail($quizId);

        if ($quiz->attempts()->exists()) {
            session()->flash('error', 'Kuis tidak dapat dihapus karena sudah memiliki riwayat pengerjaan peserta.');
            return;
        }

        DB::transaction(function () use ($quiz) {
            $questionIds = $quiz->questions()->pluck('id');
            if ($questionIds->isNotEmpty()) {
                QuizAnswer::whereIn('question_id', $questionIds)->delete();
                $quiz->questions()->delete();
            }
            $quiz->delete();
        });

        if ($this->editingQuizId === $quizId) {
            $this->cancelQuizEdit();
        }

        if ($this->selectedQuizId === $quizId) {
            $nextQuiz = $course->quizzes()->orderBy('id')->first();
            $this->selectedQuizId = $nextQuiz?->id;
            $this->cancelQuestionEdit();
            $this->cancelAnswerEdit();
            $this->cancelAddAnswer();
        }

        session()->flash('success', 'Kuis berhasil dihapus.');
    }

    public function addAnswerSlot(): void
    {
        $this->editableCourse();

        if (count($this->answerOptions) >= 6) {
            return;
        }

        $this->answerOptions[] = '';
    }

    public function removeAnswerSlot(int $index): void
    {
        $this->editableCourse();

        if (count($this->answerOptions) <= 2 || ! array_key_exists($index, $this->answerOptions)) {
            return;
        }

        unset($this->answerOptions[$index]);
        $this->answerOptions = array_values($this->answerOptions);

        if ($this->correctOptionIndex === $index) {
            $this->correctOptionIndex = 0;
        } elseif ($this->correctOptionIndex > $index) {
            $this->correctOptionIndex--;
        }
    }

    public function editQuestion(int $questionId): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);

        $item = $quiz->questions()
            ->with(['answers' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->findOrFail($questionId);

        $this->editingQuestionId = $item->id;
        $this->questionText = $item->question;

        $orderedAnswers = $item->answers->values();
        $this->answerOptions = $orderedAnswers->pluck('answer')->all();
        if (count($this->answerOptions) < 2) {
            $this->answerOptions = array_pad($this->answerOptions, 2, '');
        }

        $correctIdx = $orderedAnswers->search(fn ($ans) => (bool) $ans->is_correct);
        $this->correctOptionIndex = $correctIdx !== false ? (int) $correctIdx : 0;

        $this->resetValidation();
    }

    public function cancelQuestionEdit(): void
    {
        $this->editingQuestionId = null;
        $this->questionText = '';
        $this->answerOptions = ['', '', '', ''];
        $this->correctOptionIndex = 0;
        $this->resetValidation();
    }

    public function saveQuestion(): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);

        $this->questionText = trim($this->questionText);
        $this->answerOptions = array_map(
            fn ($opt) => trim((string) $opt),
            array_values($this->answerOptions)
        );

        $maxIndex = max(0, count($this->answerOptions) - 1);

        $data = $this->validate([
            'questionText' => ['required', 'string', 'max:5000'],
            'answerOptions' => ['required', 'array', 'min:2', 'max:6'],
            'answerOptions.*' => ['required', 'string', 'max:1000'],
            'correctOptionIndex' => ['required', 'integer', 'min:0', 'max:' . $maxIndex],
        ], [
            'questionText.required' => 'Teks pertanyaan wajib diisi.',
            'answerOptions.min' => 'Minimal harus ada 2 pilihan jawaban.',
            'answerOptions.*.required' => 'Semua pilihan jawaban wajib diisi.',
        ]);

        if ($this->editingQuestionId !== null) {
            $existingQuestion = $quiz->questions()
                ->with(['answers' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
                ->findOrFail($this->editingQuestionId);

            $existingAnswers = $existingQuestion->answers->values();
            if ($existingAnswers->count() > count($data['answerOptions'])) {
                $toRemove = $existingAnswers->slice(count($data['answerOptions']));
                $hasAttemptReferences = QuizAnswer::whereIn('id', $toRemove->pluck('id'))
                    ->whereHas('attemptAnswers')
                    ->exists();

                if ($hasAttemptReferences) {
                    $this->addError('answerOptions', 'Sebagian pilihan jawaban tidak dapat dihapus karena sudah tercatat pada riwayat pengerjaan peserta.');
                    return;
                }
            }
        }

        DB::transaction(function () use ($quiz, $data) {
            if ($this->editingQuestionId !== null) {
                $question = $quiz->questions()
                    ->with(['answers' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
                    ->findOrFail($this->editingQuestionId);

                $question->update([
                    'question' => $data['questionText'],
                ]);

                $existingAnswers = $question->answers->values();

                foreach ($data['answerOptions'] as $index => $answerText) {
                    $isCorrect = $index === (int) $data['correctOptionIndex'];
                    $existingAnswer = $existingAnswers->get($index);

                    if ($existingAnswer) {
                        $existingAnswer->update([
                            'answer' => $answerText,
                            'is_correct' => $isCorrect,
                            'sort_order' => $index + 1,
                        ]);
                    } else {
                        $question->answers()->create([
                            'answer' => $answerText,
                            'is_correct' => $isCorrect,
                            'sort_order' => $index + 1,
                        ]);
                    }
                }

                if ($existingAnswers->count() > count($data['answerOptions'])) {
                    $excessIds = $existingAnswers->slice(count($data['answerOptions']))->pluck('id');
                    QuizAnswer::whereIn('id', $excessIds)->delete();
                }
            } else {
                $question = $quiz->questions()->create([
                    'question' => $data['questionText'],
                    'sort_order' => ((int) $quiz->questions()->max('sort_order')) + 1,
                ]);

                foreach ($data['answerOptions'] as $index => $answerText) {
                    $question->answers()->create([
                        'answer' => $answerText,
                        'is_correct' => $index === (int) $data['correctOptionIndex'],
                        'sort_order' => $index + 1,
                    ]);
                }
            }
        });

        $wasEditing = $this->editingQuestionId !== null;
        $this->cancelQuestionEdit();

        session()->flash(
            'success',
            $wasEditing ? 'Pertanyaan berhasil diperbarui.' : 'Pertanyaan berhasil ditambahkan.'
        );
    }

    public function deleteQuestion(int $questionId): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);
        $question = $quiz->questions()->findOrFail($questionId);

        if ($quiz->attempts()->exists() || $question->attemptAnswers()->exists()) {
            session()->flash('error', 'Pertanyaan tidak dapat dihapus karena kuis sudah memiliki riwayat pengerjaan peserta.');
            return;
        }

        DB::transaction(function () use ($quiz, $question) {
            $question->answers()->delete();
            $question->delete();

            $remaining = $quiz->questions()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($remaining->values() as $index => $item) {
                $expectedOrder = $index + 1;
                if ((int) $item->sort_order !== $expectedOrder) {
                    $item->update(['sort_order' => $expectedOrder]);
                }
            }
        });

        if ($this->editingQuestionId === $questionId) {
            $this->cancelQuestionEdit();
        }

        session()->flash('success', 'Pertanyaan berhasil dihapus.');
    }

    public function moveQuestionUp(int $questionId): void
    {
        $this->reorderQuestion($questionId, 'up');
    }

    public function moveQuestionDown(int $questionId): void
    {
        $this->reorderQuestion($questionId, 'down');
    }

    private function reorderQuestion(int $questionId, string $direction): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);

        DB::transaction(function () use ($quiz, $questionId, $direction) {
            $questions = $quiz->questions()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $orders = $questions->pluck('sort_order');
            if ($orders->count() !== $orders->unique()->count()) {
                foreach ($questions->values() as $index => $item) {
                    $normalized = $index + 1;
                    if ((int) $item->sort_order !== $normalized) {
                        $item->update(['sort_order' => $normalized]);
                        $item->sort_order = $normalized;
                    }
                }
            }

            $currentIndex = $questions->search(fn ($item) => $item->id === $questionId);
            if ($currentIndex === false) {
                abort(404);
            }

            $targetIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;
            if ($targetIndex < 0 || $targetIndex >= $questions->count()) {
                return;
            }

            $current = $questions[$currentIndex];
            $target = $questions[$targetIndex];

            $tempOrder = ((int) $questions->max('sort_order')) + 1;
            $currentOrder = $current->sort_order;
            $targetOrder = $target->sort_order;

            $current->update(['sort_order' => $tempOrder]);
            $target->update(['sort_order' => $currentOrder]);
            $current->update(['sort_order' => $targetOrder]);
        });
    }

    private function findOwnedAnswer(Course $course, int $answerId): QuizAnswer
    {
        $quiz = $this->selectedQuiz($course);

        return QuizAnswer::whereIn(
            'question_id',
            $quiz->questions()->select('id')
        )->findOrFail($answerId);
    }

    public function openAddAnswer(int $questionId): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);
        $quiz->questions()->findOrFail($questionId);

        $this->addingAnswerQuestionId = $questionId;
        $this->newAnswerText = '';
        $this->resetValidation();
    }

    public function cancelAddAnswer(): void
    {
        $this->addingAnswerQuestionId = null;
        $this->newAnswerText = '';
        $this->resetValidation();
    }

    public function addAnswer(): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);

        if ($this->addingAnswerQuestionId === null) {
            abort(404);
        }

        $question = $quiz->questions()->findOrFail($this->addingAnswerQuestionId);

        if ($question->answers()->count() >= 6) {
            session()->flash('error', 'Maksimal 6 pilihan jawaban per pertanyaan.');
            return;
        }

        $this->newAnswerText = trim($this->newAnswerText);
        $validated = $this->validate([
            'newAnswerText' => ['required', 'string', 'max:1000'],
        ], [
            'newAnswerText.required' => 'Teks pilihan jawaban wajib diisi.',
        ]);

        $nextOrder = ((int) $question->answers()->max('sort_order')) + 1;

        $question->answers()->create([
            'answer' => $validated['newAnswerText'],
            'is_correct' => false,
            'sort_order' => $nextOrder,
        ]);

        $this->cancelAddAnswer();
        session()->flash('success', 'Pilihan jawaban berhasil ditambahkan.');
    }

    public function editAnswer(int $answerId): void
    {
        $course = $this->editableCourse();
        $answer = $this->findOwnedAnswer($course, $answerId);

        $this->editingAnswerId = $answer->id;
        $this->editingAnswerText = $answer->answer;
        $this->resetValidation();
    }

    public function cancelAnswerEdit(): void
    {
        $this->editingAnswerId = null;
        $this->editingAnswerText = '';
        $this->resetValidation();
    }

    public function saveAnswer(): void
    {
        $course = $this->editableCourse();

        if ($this->editingAnswerId === null) {
            abort(404);
        }

        $answer = $this->findOwnedAnswer($course, $this->editingAnswerId);

        $this->editingAnswerText = trim($this->editingAnswerText);
        $validated = $this->validate([
            'editingAnswerText' => ['required', 'string', 'max:1000'],
        ], [
            'editingAnswerText.required' => 'Teks pilihan jawaban wajib diisi.',
        ]);

        $answer->update([
            'answer' => $validated['editingAnswerText'],
        ]);

        $this->cancelAnswerEdit();
        session()->flash('success', 'Pilihan jawaban berhasil diperbarui.');
    }

    public function setCorrectAnswer(int $questionId, int $answerId): void
    {
        $course = $this->editableCourse();
        $quiz = $this->selectedQuiz($course);

        $question = $quiz->questions()->findOrFail($questionId);
        $answer = $question->answers()->findOrFail($answerId);

        DB::transaction(function () use ($question, $answer) {
            $question->answers()->update(['is_correct' => false]);
            $answer->update(['is_correct' => true]);
        });

        session()->flash('success', 'Jawaban benar berhasil diperbarui.');
    }

    public function deleteAnswer(int $answerId): void
    {
        $course = $this->editableCourse();
        $answer = $this->findOwnedAnswer($course, $answerId);
        $question = $answer->question;

        if ($question->answers()->count() <= 2) {
            session()->flash('error', 'Setiap pertanyaan minimal harus memiliki 2 pilihan jawaban.');
            return;
        }

        if ($answer->is_correct) {
            session()->flash('error', 'Pilih jawaban benar lain terlebih dahulu sebelum menghapus jawaban ini.');
            return;
        }

        if ($answer->attemptAnswers()->exists()) {
            session()->flash('error', 'Pilihan jawaban tidak dapat dihapus karena sudah tercatat pada riwayat pengerjaan peserta.');
            return;
        }

        DB::transaction(function () use ($question, $answer) {
            $answer->delete();

            $remaining = $question->answers()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($remaining->values() as $index => $item) {
                $expectedOrder = $index + 1;
                if ((int) $item->sort_order !== $expectedOrder) {
                    $item->update(['sort_order' => $expectedOrder]);
                }
            }
        });

        if ($this->editingAnswerId === $answerId) {
            $this->cancelAnswerEdit();
        }

        session()->flash('success', 'Pilihan jawaban berhasil dihapus.');
    }

    public function moveAnswerUp(int $answerId): void
    {
        $this->reorderAnswer($answerId, 'up');
    }

    public function moveAnswerDown(int $answerId): void
    {
        $this->reorderAnswer($answerId, 'down');
    }

    private function reorderAnswer(int $answerId, string $direction): void
    {
        $course = $this->editableCourse();
        $answer = $this->findOwnedAnswer($course, $answerId);

        DB::transaction(function () use ($answer, $direction) {
            $answers = QuizAnswer::where('question_id', $answer->question_id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $orders = $answers->pluck('sort_order');
            if ($orders->count() !== $orders->unique()->count()) {
                foreach ($answers->values() as $index => $item) {
                    $normalized = $index + 1;
                    if ((int) $item->sort_order !== $normalized) {
                        $item->update(['sort_order' => $normalized]);
                        $item->sort_order = $normalized;
                    }
                }
            }

            $currentIndex = $answers->search(fn ($item) => $item->id === $answer->id);
            if ($currentIndex === false) {
                abort(404);
            }

            $targetIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;
            if ($targetIndex < 0 || $targetIndex >= $answers->count()) {
                return;
            }

            $current = $answers[$currentIndex];
            $target = $answers[$targetIndex];

            $tempOrder = ((int) $answers->max('sort_order')) + 1;
            $currentOrder = $current->sort_order;
            $targetOrder = $target->sort_order;

            $current->update(['sort_order' => $tempOrder]);
            $target->update(['sort_order' => $currentOrder]);
            $current->update(['sort_order' => $targetOrder]);
        });
    }

    public function render()
    {
        $course = $this->ownedCourse();

        $course->load([
            'category',
            'quizzes' => fn ($q) => $q->withCount(['questions', 'attempts'])->orderBy('id'),
        ]);

        $canEditQuizzes = Auth::user()?->role === 'admin'
            || in_array($course->status, ['draft', 'rejected'], true);

        $activeQuiz = null;
        if ($this->selectedQuizId !== null) {
            $activeQuiz = $course->quizzes()
                ->with([
                    'questions' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                    'questions.answers' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                ])
                ->withCount('attempts')
                ->find($this->selectedQuizId);
        }

        return view('components.courses.quizzes', [
            'course' => $course,
            'activeQuiz' => $activeQuiz,
            'canEditQuizzes' => $canEditQuizzes,
        ]);
    }
};
?>

<div class="min-h-screen bg-tut-background text-tut-ink">
    <x-user-navbar />

    @php
        $statusBadgeClass = match ($course->status) {
            'published' => 'bg-tut-success-soft text-tut-success',
            'pending' => 'bg-tut-warning-soft text-tut-warning',
            'rejected' => 'bg-tut-danger-soft text-tut-danger',
            'draft' => 'bg-tut-primary-soft text-tut-primary',
            'archived' => 'bg-slate-800 text-white',
            default => 'bg-tut-surface-subtle text-tut-ink-soft',
        };
    @endphp

    <main class="tut-container py-6 sm:py-8">
        {{-- TOP NAVIGATION & STUDIO TABS --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            @if ($course->course_type === 'official' && auth()->user()?->role === 'admin')
                <a href="{{ route('admin.official-classes.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>Kembali ke Official Class Studio</span>
                </a>
            @else
                <a href="{{ route('courses.my-classes') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-tut-muted transition-colors hover:text-tut-primary">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    <span>Kembali ke My Classes</span>
                </a>
            @endif

            <div class="inline-flex items-center rounded-xl border border-tut-border bg-tut-surface p-1 shadow-tut-xs">
                <a href="{{ route('courses.curriculum', ['course' => $course->id]) }}"
                   class="rounded-lg px-4 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:bg-tut-surface-subtle hover:text-tut-ink">
                    Kelola Materi
                </a>

                <a href="{{ route('courses.quizzes', ['course' => $course->id]) }}"
                   class="rounded-lg bg-tut-primary px-4 py-1.5 text-xs font-semibold text-white shadow-tut-xs">
                    Kelola Kuis
                </a>
            </div>
        </div>

        {{-- HEADER --}}
        <header class="tut-card mb-6 p-6 sm:p-7">
            <div class="flex flex-wrap items-center gap-2">
                <span class="tut-eyebrow">Quiz Designer</span>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase {{ $statusBadgeClass }}">
                    {{ $course->status }}
                </span>
            </div>

            <h1 class="mt-2 text-2xl font-bold tracking-tight text-tut-ink sm:text-3xl">
                {{ $course->title }}
            </h1>

            <p class="mt-1.5 text-sm text-tut-muted">
                @if ($course->category)
                    Kategori: <strong class="font-semibold text-tut-ink">{{ $course->category->name }}</strong> ·
                @endif
                {{ $course->quizzes->count() }} Kuis Evaluasi
            </p>
        </header>

        {{-- FLASH ALERTS --}}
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

        @if (! $canEditQuizzes)
            <div class="mb-6 rounded-tut-card border border-amber-200 bg-tut-warning-soft/70 p-5">
                <p class="text-sm font-bold text-tut-warning">Kuis Terkunci</p>
                <p class="mt-1 text-xs text-tut-ink-soft">
                    Kuis hanya dapat diubah saat status kelas masih <strong>draft</strong> atau <strong>rejected</strong>.
                </p>
            </div>
        @endif

        {{-- TOP GRID: CREATE/EDIT QUIZ + QUIZ LIST --}}
        <div class="grid items-start gap-6 lg:grid-cols-12">
            @if ($canEditQuizzes)
                <section class="tut-card p-6 lg:col-span-5">
                    <div class="flex items-center justify-between gap-2 border-b border-tut-border pb-4">
                        <h2 class="text-lg font-bold text-tut-ink">
                            {{ $editingQuizId ? 'Edit Kuis' : 'Buat Kuis Baru' }}
                        </h2>
                        @if ($editingQuizId)
                            <span class="tut-badge-accent text-[10px]">Mode Edit</span>
                        @endif
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-tut-muted">
                        Atur judul, deskripsi, dan nilai kelulusan minimum (passing score) untuk evaluasi kelas.
                    </p>

                    <form wire:submit="saveQuiz" class="mt-5 space-y-4">
                        <div>
                            <label for="creator-quiz-title" class="tut-label">Judul Kuis *</label>
                            <input
                                id="creator-quiz-title"
                                wire:model="quizTitle"
                                type="text"
                                placeholder="Contoh: Evaluasi Dasar Laravel"
                                class="tut-input"
                            >
                            @error('quizTitle')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="creator-quiz-description" class="tut-label">Deskripsi Kuis</label>
                            <textarea
                                id="creator-quiz-description"
                                wire:model="quizDescription"
                                rows="3"
                                placeholder="Ringkasan materi yang diujikan..."
                                class="tut-input resize-y"
                            ></textarea>
                            @error('quizDescription')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="creator-quiz-passing-score" class="tut-label">Passing Score (0 - 100) *</label>
                            <input
                                id="creator-quiz-passing-score"
                                wire:model="passingScore"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                class="tut-input font-mono"
                            >
                            @error('passingScore')
                                <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-2 pt-1">
                            <button type="submit" class="tut-btn-primary w-full">
                                {{ $editingQuizId ? 'Simpan Perubahan Kuis' : '+ Simpan Kuis' }}
                            </button>

                            @if ($editingQuizId)
                                <button type="button" wire:click="cancelQuizEdit" class="tut-btn-secondary w-full">
                                    Batal Edit
                                </button>
                            @endif
                        </div>
                    </form>
                </section>
            @endif

            {{-- QUIZ LIST --}}
            <section class="tut-card p-6 {{ $canEditQuizzes ? 'lg:col-span-7' : 'lg:col-span-12' }}">
                <div class="border-b border-tut-border pb-4">
                    <h2 class="text-lg font-bold text-tut-ink">Daftar Kuis Kelas</h2>
                    <p class="mt-1 text-xs text-tut-muted">
                        Pilih salah satu kuis di bawah untuk mengelola pertanyaan dan kunci jawabannya.
                    </p>
                </div>

                <div class="mt-5 space-y-3.5">
                    @forelse ($course->quizzes as $quiz)
                        @php
                            $isSelectedQuiz = $selectedQuizId === $quiz->id;
                        @endphp
                        <article
                            wire:key="quiz-card-{{ $quiz->id }}"
                            class="rounded-xl border p-4 transition-all {{ $isSelectedQuiz ? 'border-tut-primary bg-tut-primary-soft/45 ring-2 ring-tut-primary/10' : 'border-tut-border bg-tut-surface hover:border-tut-border-strong' }}"
                        >
                            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-base font-bold text-tut-ink">{{ $quiz->title }}</h3>
                                    @if ($quiz->description)
                                        <p class="mt-1 text-xs leading-relaxed text-tut-muted">{{ $quiz->description }}</p>
                                    @endif

                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <span class="tut-badge-accent font-mono text-[11px]">
                                            Lulus: {{ (float) $quiz->passing_score }}%
                                        </span>
                                        <span class="tut-badge-neutral font-mono text-[11px]">
                                            {{ $quiz->questions_count }} Pertanyaan
                                        </span>
                                        <span class="tut-badge-neutral font-mono text-[11px]">
                                            {{ $quiz->attempts_count }} Attempt
                                        </span>
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="selectQuiz({{ $quiz->id }})"
                                        class="{{ $isSelectedQuiz ? 'tut-btn-primary' : 'tut-btn-secondary' }} px-3 py-1.5 text-xs"
                                    >
                                        {{ $isSelectedQuiz ? 'Sedang Dibuka' : 'Kelola Soal' }}
                                    </button>

                                    @if ($canEditQuizzes)
                                        <button
                                            type="button"
                                            wire:click="editQuiz({{ $quiz->id }})"
                                            class="tut-btn-secondary px-3 py-1.5 text-xs"
                                        >
                                            Edit
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="deleteQuiz({{ $quiz->id }})"
                                            wire:confirm="Yakin ingin menghapus kuis ini?"
                                            class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger transition-colors hover:bg-red-100"
                                        >
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-8 text-center text-xs text-tut-muted">
                            Belum ada kuis pada kelas ini. Mulai dengan membuat kuis pertama di panel kiri.
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

        {{-- QUESTION & ANSWER DESIGNER --}}
        @if ($activeQuiz)
            <section class="tut-card mt-8 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tut-border bg-tut-surface-subtle/60 px-6 py-5">
                    <div>
                        <span class="tut-eyebrow">Question &amp; Answer Designer</span>
                        <h2 class="mt-0.5 text-xl font-bold text-tut-ink">
                            {{ $activeQuiz->title }}
                        </h2>
                    </div>

                    <span class="tut-badge-accent px-3 py-1 font-mono text-xs">
                        Passing Score: {{ (float) $activeQuiz->passing_score }}%
                    </span>
                </div>

                <div class="p-6">
                    {{-- ADD / EDIT QUESTION FORM --}}
                    @if ($canEditQuizzes)
                        <form wire:submit="saveQuestion" class="rounded-xl border border-tut-border bg-tut-background p-5">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="text-base font-bold text-tut-ink">
                                    {{ $editingQuestionId ? 'Edit Pertanyaan' : '+ Tambah Pertanyaan Baru' }}
                                </h3>
                                @if ($editingQuestionId)
                                    <span class="tut-badge-accent text-[10px]">Mode Edit</span>
                                @endif
                            </div>

                            <div class="mt-4">
                                <label for="creator-question-text" class="tut-label">Pertanyaan *</label>
                                <textarea
                                    id="creator-question-text"
                                    wire:model="questionText"
                                    rows="3"
                                    placeholder="Tulis pertanyaan kuis di sini..."
                                    class="tut-input resize-y"
                                ></textarea>
                                @error('questionText')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mt-5">
                                <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                    <label class="tut-label mb-0">Pilihan Jawaban &amp; Kunci Benar *</label>
                                    @if (count($answerOptions) < 6)
                                        <button
                                            type="button"
                                            wire:click="addAnswerSlot"
                                            class="tut-btn-secondary px-3 py-1 text-xs"
                                        >
                                            + Tambah Pilihan
                                        </button>
                                    @endif
                                </div>

                                <div class="space-y-2.5">
                                    @foreach ($answerOptions as $index => $optionText)
                                        <div wire:key="option-slot-{{ $index }}" class="flex flex-wrap items-center gap-2">
                                            <label class="flex cursor-pointer items-center gap-2 rounded-tut-md border {{ (int) $correctOptionIndex === $index ? 'border-emerald-300 bg-tut-success-soft text-tut-success' : 'border-tut-border bg-tut-surface text-tut-ink-soft' }} px-3 py-2.5 text-xs font-semibold transition-colors">
                                                <input
                                                    type="radio"
                                                    wire:model="correctOptionIndex"
                                                    value="{{ $index }}"
                                                    class="h-4 w-4 accent-tut-primary"
                                                >
                                                <span>Benar</span>
                                            </label>

                                            <input
                                                type="text"
                                                wire:model="answerOptions.{{ $index }}"
                                                placeholder="Pilihan jawaban {{ chr(65 + $index) }}"
                                                class="tut-input min-w-0 flex-1"
                                            >

                                            @if (count($answerOptions) > 2)
                                                <button
                                                    type="button"
                                                    wire:click="removeAnswerSlot({{ $index }})"
                                                    class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-2.5 text-xs font-semibold text-tut-danger hover:bg-red-100"
                                                >
                                                    Hapus
                                                </button>
                                            @endif
                                        </div>
                                        @error('answerOptions.' . $index)
                                            <p class="text-xs font-medium text-tut-danger">{{ $message }}</p>
                                        @enderror
                                    @endforeach
                                </div>

                                @error('answerOptions')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                                @error('correctOptionIndex')
                                    <p class="mt-1.5 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="mt-5 flex flex-wrap gap-3">
                                <button type="submit" class="tut-btn-primary px-5">
                                    {{ $editingQuestionId ? 'Simpan Perubahan Pertanyaan' : '+ Simpan Pertanyaan' }}
                                </button>

                                @if ($editingQuestionId)
                                    <button type="button" wire:click="cancelQuestionEdit" class="tut-btn-secondary">
                                        Batal Edit
                                    </button>
                                @endif
                            </div>
                        </form>
                    @endif

                    {{-- QUESTIONS LIST --}}
                    <div class="mt-6 space-y-4">
                        @forelse ($activeQuiz->questions as $questionItem)
                            <article wire:key="question-card-{{ $questionItem->id }}" class="rounded-xl border border-tut-border bg-tut-surface p-5 shadow-tut-xs">
                                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                    <div class="min-w-0 flex-1">
                                        <span class="font-mono text-[11px] font-semibold uppercase tracking-wider text-tut-primary">
                                            Pertanyaan {{ $loop->iteration }}
                                        </span>
                                        <h4 class="mt-1 text-base font-bold leading-snug text-tut-ink">
                                            {{ $questionItem->question }}
                                        </h4>
                                    </div>

                                    @if ($canEditQuizzes)
                                        <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                wire:click="moveQuestionUp({{ $questionItem->id }})"
                                                @disabled($loop->first)
                                                class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                                title="Pindah ke atas"
                                            >
                                                ↑
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="moveQuestionDown({{ $questionItem->id }})"
                                                @disabled($loop->last)
                                                class="tut-btn-secondary px-2.5 py-1.5 text-xs"
                                                title="Pindah ke bawah"
                                            >
                                                ↓
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="editQuestion({{ $questionItem->id }})"
                                                class="tut-btn-secondary px-3 py-1.5 text-xs"
                                            >
                                                Edit
                                            </button>

                                            <button
                                                type="button"
                                                wire:click="deleteQuestion({{ $questionItem->id }})"
                                                wire:confirm="Hapus pertanyaan ini?"
                                                class="inline-flex items-center justify-center rounded-tut-md border border-red-200 bg-tut-danger-soft px-3 py-1.5 text-xs font-semibold text-tut-danger hover:bg-red-100"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    @endif
                                </div>

                                {{-- ANSWERS --}}
                                <div class="mt-4 space-y-2">
                                    @foreach ($questionItem->answers as $answerItem)
                                        <div
                                            wire:key="answer-row-{{ $answerItem->id }}"
                                            class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl border px-3.5 py-2.5 text-sm {{ $answerItem->is_correct ? 'border-emerald-300 bg-tut-success-soft/65' : 'border-tut-border bg-tut-background' }}"
                                        >
                                            <div class="min-w-0 flex-1">
                                                @if ($editingAnswerId === $answerItem->id && $canEditQuizzes)
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <input
                                                            type="text"
                                                            wire:model="editingAnswerText"
                                                            class="tut-input min-w-0 flex-1 py-1.5 text-xs"
                                                        >
                                                        <button type="button" wire:click="saveAnswer" class="tut-btn-primary px-3 py-1.5 text-xs">
                                                            Simpan
                                                        </button>
                                                        <button type="button" wire:click="cancelAnswerEdit" class="tut-btn-secondary px-3 py-1.5 text-xs">
                                                            Batal
                                                        </button>
                                                    </div>
                                                    @error('editingAnswerText')
                                                        <p class="mt-1 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                                    @enderror
                                                @else
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md font-mono text-[11px] font-bold {{ $answerItem->is_correct ? 'bg-tut-success text-white' : 'border border-tut-border bg-tut-surface text-tut-muted' }}">
                                                            {{ chr(64 + $loop->iteration) }}
                                                        </span>
                                                        <span class="{{ $answerItem->is_correct ? 'font-semibold text-tut-ink' : 'font-medium text-tut-ink-soft' }}">
                                                            {{ $answerItem->answer }}
                                                        </span>
                                                        @if ($answerItem->is_correct)
                                                            <span class="rounded-full bg-tut-success px-2 py-0.5 text-[10px] font-semibold text-white">
                                                                ✓ Kunci Benar
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>

                                            @if ($canEditQuizzes && $editingAnswerId !== $answerItem->id)
                                                <div class="flex shrink-0 flex-wrap items-center gap-1">
                                                    @if (! $answerItem->is_correct)
                                                        <button
                                                            type="button"
                                                            wire:click="setCorrectAnswer({{ $questionItem->id }}, {{ $answerItem->id }})"
                                                            class="rounded-lg border border-tut-border bg-tut-surface px-2.5 py-1 text-[11px] font-semibold text-tut-ink-soft transition-colors hover:border-emerald-300 hover:bg-tut-success-soft hover:text-tut-success"
                                                        >
                                                            Jadikan Benar
                                                        </button>
                                                    @endif

                                                    <button
                                                        type="button"
                                                        wire:click="moveAnswerUp({{ $answerItem->id }})"
                                                        @disabled($loop->first)
                                                        class="rounded-lg border border-tut-border bg-tut-surface px-2 py-1 text-[11px] font-semibold text-tut-ink-soft disabled:opacity-30"
                                                    >
                                                        ↑
                                                    </button>

                                                    <button
                                                        type="button"
                                                        wire:click="moveAnswerDown({{ $answerItem->id }})"
                                                        @disabled($loop->last)
                                                        class="rounded-lg border border-tut-border bg-tut-surface px-2 py-1 text-[11px] font-semibold text-tut-ink-soft disabled:opacity-30"
                                                    >
                                                        ↓
                                                    </button>

                                                    <button
                                                        type="button"
                                                        wire:click="editAnswer({{ $answerItem->id }})"
                                                        class="rounded-lg border border-tut-border bg-tut-surface px-2.5 py-1 text-[11px] font-semibold text-tut-ink-soft hover:bg-tut-surface-subtle"
                                                    >
                                                        Edit
                                                    </button>

                                                    <button
                                                        type="button"
                                                        wire:click="deleteAnswer({{ $answerItem->id }})"
                                                        wire:confirm="Hapus pilihan jawaban ini?"
                                                        class="rounded-lg border border-red-200 bg-tut-danger-soft px-2.5 py-1 text-[11px] font-semibold text-tut-danger hover:bg-red-100"
                                                    >
                                                        Hapus
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                                {{-- ADD NEW ANSWER OPTION --}}
                                @if ($canEditQuizzes)
                                    @if ($addingAnswerQuestionId === $questionItem->id)
                                        <div class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-3">
                                            <input
                                                type="text"
                                                wire:model="newAnswerText"
                                                placeholder="Tulis pilihan jawaban baru..."
                                                class="tut-input min-w-0 flex-1 py-2 text-xs"
                                            >
                                            <button type="button" wire:click="addAnswer" class="tut-btn-primary px-3.5 py-2 text-xs">
                                                Tambah
                                            </button>
                                            <button type="button" wire:click="cancelAddAnswer" class="tut-btn-secondary px-3.5 py-2 text-xs">
                                                Batal
                                            </button>
                                        </div>
                                        @error('newAnswerText')
                                            <p class="mt-1 text-xs font-medium text-tut-danger">{{ $message }}</p>
                                        @enderror
                                    @elseif ($questionItem->answers->count() < 6)
                                        <button
                                            type="button"
                                            wire:click="openAddAnswer({{ $questionItem->id }})"
                                            class="mt-3 inline-flex items-center gap-1 rounded-lg border border-dashed border-tut-border-strong bg-tut-surface px-3 py-1.5 text-xs font-semibold text-tut-ink-soft transition-colors hover:border-tut-primary hover:text-tut-primary"
                                        >
                                            + Tambah Pilihan Jawaban
                                        </button>
                                    @endif
                                @endif
                            </article>
                        @empty
                            <div class="rounded-xl border border-dashed border-tut-border-strong bg-tut-background p-8 text-center text-xs text-tut-muted">
                                Belum ada pertanyaan pada kuis ini. Tambahkan pertanyaan pertama pada formulir di atas.
                            </div>
                        @endforelse
                    </div>
                </div>
            </section>
        @endif
    </main>
</div>