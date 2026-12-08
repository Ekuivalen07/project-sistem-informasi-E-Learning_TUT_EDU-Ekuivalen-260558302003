<?php

use App\Models\Category;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\CourseApprovalService;
use App\Services\CourseRejectionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('BUG-05: enrolled admin can take quiz, view history, and review attempt without 403', function () {
    $admin = User::factory()->create(['role' => 'admin', 'username' => 'admin_learner']);
    $category = Category::create(['name' => 'DevOps', 'slug' => 'devops']);

    $course = Course::create([
        'creator_id' => $admin->id,
        'category_id' => $category->id,
        'title' => 'Docker Fundamentals',
        'slug' => 'docker-fundamentals',
        'description' => 'Belajar Docker.',
        'level' => 'beginner',
        'course_type' => 'official',
        'status' => 'published',
    ]);

    Enrollment::create([
        'user_id' => $admin->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ]);

    $quiz = Quiz::create([
        'course_id' => $course->id,
        'title' => 'Docker Quiz',
        'passing_score' => 70,
    ]);

    $question = $quiz->questions()->create(['question' => 'Perintah build image?', 'sort_order' => 1]);
    $correct = $question->answers()->create(['answer' => 'docker build', 'is_correct' => true, 'sort_order' => 1]);
    $question->answers()->create(['answer' => 'docker run', 'is_correct' => false, 'sort_order' => 2]);

    $this->actingAs($admin);

    Livewire::test('learning.quiz', ['course' => $course->id, 'quiz' => $quiz->id])
        ->call('selectAnswer', $question->id, $correct->id)
        ->call('submitQuiz')
        ->assertHasNoErrors();

    $attempt = QuizAttempt::where('quiz_id', $quiz->id)
        ->where('user_id', $admin->id)
        ->whereNotNull('completed_at')
        ->firstOrFail();

    expect((float) $attempt->score)->toBe(100.0);

    $this->get(route('learning.quiz-history', ['course' => $course->id, 'quiz' => $quiz->id]))
        ->assertOk()
        ->assertSee('Docker Quiz');

    $this->get(route('learning.quiz-review', [
        'course' => $course->id,
        'quiz' => $quiz->id,
        'attempt' => $attempt->id,
    ]))
        ->assertOk()
        ->assertSee('Perintah build image?');
});

test('creator can submit, cancel pending submission, and delete draft course', function () {
    $creator = User::factory()->create(['username' => 'creator_flow']);
    $category = Category::create(['name' => 'Backend', 'slug' => 'backend']);

    $course = Course::create([
        'creator_id' => $creator->id,
        'category_id' => $category->id,
        'title' => 'Belajar Queue Laravel',
        'slug' => 'belajar-queue-laravel',
        'description' => 'Materi lengkap tentang Laravel Queue.',
        'level' => 'intermediate',
        'course_type' => 'community',
        'status' => 'draft',
    ]);

    $chapter = Chapter::create(['course_id' => $course->id, 'title' => 'Bab 1', 'order' => 1]);
    Lesson::create([
        'chapter_id' => $chapter->id,
        'title' => 'Pengenalan Queue',
        'content' => 'Queue memproses job secara asynchronous.',
        'order' => 1,
    ]);

    $this->actingAs($creator);

    Livewire::test('courses.my-classes')
        ->call('submitForReview', $course->id);

    expect($course->fresh()->status)->toBe('pending');

    Livewire::test('courses.my-classes')
        ->call('cancelSubmission', $course->id);

    expect($course->fresh()->status)->toBe('draft')
        ->and($course->submissions()->where('status', 'pending')->count())->toBe(0);

    Livewire::test('courses.my-classes')
        ->call('deleteDraft', $course->id);

    expect(Course::find($course->id))->toBeNull();
});

test('admin approval and rejection services update course and submissions atomically', function () {
    $admin = User::factory()->create(['role' => 'admin', 'username' => 'reviewer_admin']);
    $creator = User::factory()->create(['username' => 'submitted_creator']);
    $category = Category::create(['name' => 'AI', 'slug' => 'ai']);

    $course = Course::create([
        'creator_id' => $creator->id,
        'category_id' => $category->id,
        'title' => 'Prompt Engineering',
        'slug' => 'prompt-engineering',
        'description' => 'Panduan prompt.',
        'level' => 'beginner',
        'course_type' => 'community',
        'status' => 'pending',
    ]);

    $chapter = Chapter::create(['course_id' => $course->id, 'title' => 'Intro', 'order' => 1]);
    Lesson::create([
        'chapter_id' => $chapter->id,
        'title' => 'Lesson 1',
        'content' => 'Konten materi',
        'order' => 1,
    ]);

    $course->submissions()->create(['status' => 'pending']);

    app(CourseRejectionService::class)->rejectWithFeedback(
        $course->id,
        $admin->id,
        'Tambahkan contoh studi kasus yang lebih detail pada setiap bab.',
        ['Sertakan contoh prompt untuk studi kasus nyata.']
    );
    expect($course->fresh()->status)->toBe('rejected');

    $course->refresh()->update(['status' => 'pending']);
    $course->submissions()->create(['status' => 'pending']);

    app(CourseApprovalService::class)->approveAndPublish($course->id, $admin->id);
    expect($course->fresh()->status)->toBe('published');
});

test('tut ai injects course and lesson context into gemini request', function () {
    config()->set('services.gemini.key', 'test-api-key');
    config()->set('services.gemini.model', 'gemini-test');
    config()->set('services.gemini.fallback_models', []);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => 'Penjelasan konteks lesson berhasil.'],
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $user = User::factory()->create(['username' => 'ai_learner']);
    $category = Category::create(['name' => 'Programming', 'slug' => 'programming']);
    $course = Course::create([
        'creator_id' => $user->id,
        'category_id' => $category->id,
        'title' => 'Algoritma Dasar',
        'slug' => 'algoritma-dasar',
        'description' => 'Belajar algoritma.',
        'level' => 'beginner',
        'course_type' => 'official',
        'status' => 'published',
    ]);
    $chapter = Chapter::create(['course_id' => $course->id, 'title' => 'Sorting', 'order' => 1]);
    $lesson = Lesson::create([
        'chapter_id' => $chapter->id,
        'title' => 'Merge Sort',
        'content' => 'Merge sort memakai strategi divide and conquer.',
        'order' => 1,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['course' => $course->id, 'lesson' => $lesson->id])
        ->test('learning.tut-ai')
        ->set('question', 'Kenapa kompleksitasnya O(n log n)?')
        ->call('askQuestion')
        ->assertHasNoErrors();

    Http::assertSent(function ($request) {
        $instruction = (string) data_get($request->data(), 'systemInstruction.parts.0.text', '');

        return str_contains($instruction, 'Algoritma Dasar')
            && str_contains($instruction, 'Merge Sort')
            && str_contains($instruction, 'divide and conquer');
    });
});

test('database unique constraints reject duplicate enrollments and duplicate progress', function () {
    $user = User::factory()->create(['username' => 'unique_checker']);
    $category = Category::create(['name' => 'DB', 'slug' => 'db']);
    $course = Course::create([
        'creator_id' => $user->id,
        'category_id' => $category->id,
        'title' => 'SQL Mastery',
        'slug' => 'sql-mastery',
        'description' => 'Belajar SQL.',
        'level' => 'beginner',
        'course_type' => 'official',
        'status' => 'published',
    ]);
    $chapter = Chapter::create(['course_id' => $course->id, 'title' => 'Bab 1', 'order' => 1]);
    $lesson = Lesson::create([
        'chapter_id' => $chapter->id,
        'title' => 'Indexes',
        'content' => 'Belajar index.',
        'order' => 1,
    ]);

    Enrollment::create(['user_id' => $user->id, 'course_id' => $course->id, 'enrolled_at' => now()]);

    expect(fn () => Enrollment::create([
        'user_id' => $user->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ]))->toThrow(QueryException::class);

    Progress::create([
        'user_id' => $user->id,
        'course_id' => $course->id,
        'lesson_id' => $lesson->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    expect(fn () => Progress::create([
        'user_id' => $user->id,
        'course_id' => $course->id,
        'lesson_id' => $lesson->id,
        'completed' => true,
        'completed_at' => now(),
    ]))->toThrow(QueryException::class);
});
