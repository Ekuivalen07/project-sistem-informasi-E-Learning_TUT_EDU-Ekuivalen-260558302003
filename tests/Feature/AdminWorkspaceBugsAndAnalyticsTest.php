<?php

use App\Models\Category;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function createAdminAndCourse(): array
{
    $admin = User::factory()->create([
        'role' => 'admin',
        'username' => 'admin_'.uniqid(),
        'status' => 'active',
    ]);

    $category = Category::create([
        'name' => 'Web Dev '.uniqid(),
        'slug' => 'web-dev-'.uniqid(),
        'description' => 'Web category',
    ]);

    $course = Course::create([
        'creator_id' => $admin->id,
        'category_id' => $category->id,
        'title' => 'Laravel Security Mastery',
        'slug' => 'laravel-security-'.uniqid(),
        'description' => 'Deskripsi lengkap kelas.',
        'level' => 'intermediate',
        'course_type' => 'official',
        'status' => 'published',
    ]);

    return [$admin, $course, $category];
}

test('BUG-01: admin can delete quiz with questions and is blocked cleanly when attempts exist', function () {
    [$admin, $course] = createAdminAndCourse();

    $quizWithoutAttempts = Quiz::create([
        'course_id' => $course->id,
        'title' => 'Quiz Tanpa Attempt',
        'passing_score' => 70,
    ]);

    $question = $quizWithoutAttempts->questions()->create([
        'question' => 'Apa itu CSRF?',
        'sort_order' => 1,
    ]);
    $question->answers()->create(['answer' => 'A', 'is_correct' => true, 'sort_order' => 1]);
    $question->answers()->create(['answer' => 'B', 'is_correct' => false, 'sort_order' => 2]);

    $this->actingAs($admin);

    Livewire::test('admin.courses.quizzes.index', ['course' => $course->id])
        ->call('deleteQuiz', $quizWithoutAttempts->id)
        ->assertHasNoErrors();

    expect(Quiz::find($quizWithoutAttempts->id))->toBeNull();

    $quizWithAttempts = Quiz::create([
        'course_id' => $course->id,
        'title' => 'Quiz Dengan Attempt',
        'passing_score' => 70,
    ]);

    $student = User::factory()->create(['username' => 'student_quiz']);
    QuizAttempt::create([
        'quiz_id' => $quizWithAttempts->id,
        'user_id' => $student->id,
        'score' => 100,
        'correct_answers' => 1,
        'wrong_answers' => 0,
        'unanswered' => 0,
        'started_at' => now()->subMinutes(5),
        'completed_at' => now(),
    ]);

    Livewire::test('admin.courses.quizzes.index', ['course' => $course->id])
        ->call('deleteQuiz', $quizWithAttempts->id)
        ->assertHasNoErrors();

    expect(Quiz::find($quizWithAttempts->id))->not->toBeNull();
});

test('BUG-02: admin can delete chapter even when learner progress exists', function () {
    [$admin, $course] = createAdminAndCourse();

    $chapter = Chapter::create([
        'course_id' => $course->id,
        'title' => 'Bab 1',
        'order' => 1,
    ]);

    $lesson = Lesson::create([
        'chapter_id' => $chapter->id,
        'title' => 'Lesson 1',
        'content' => 'Materi pelajaran',
        'order' => 1,
    ]);

    $student = User::factory()->create(['username' => 'student_prog']);
    Progress::create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'lesson_id' => $lesson->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.courses.curriculum', ['course' => $course->id])
        ->call('deleteChapter', $chapter->id)
        ->assertHasNoErrors();

    expect(Chapter::find($chapter->id))->toBeNull()
        ->and(Lesson::find($lesson->id))->toBeNull()
        ->and(Progress::where('lesson_id', $lesson->id)->count())->toBe(0);
});

test('BUG-03 and PB-04: admin quiz builder supports 2 to 6 options and protects attempted quizzes on delete', function () {
    [$admin, $course] = createAdminAndCourse();

    $quiz = Quiz::create([
        'course_id' => $course->id,
        'title' => 'Quiz Fleksibel',
        'passing_score' => 70,
    ]);

    $question = $quiz->questions()->create([
        'question' => 'PHP berjalan di server?',
        'sort_order' => 1,
    ]);
    $question->answers()->create(['answer' => 'Benar', 'is_correct' => true, 'sort_order' => 1]);
    $question->answers()->create(['answer' => 'Salah', 'is_correct' => false, 'sort_order' => 2]);

    $this->actingAs($admin);

    Livewire::test('admin.courses.quizzes.builder', ['course' => $course->id, 'quiz' => $quiz->id])
        ->call('editQuestion', $question->id)
        ->assertCount('answers', 2)
        ->call('addAnswerSlot')
        ->set('answers.2', 'Tergantung runtime')
        ->call('saveQuestion')
        ->assertHasNoErrors();

    expect($question->fresh()->answers()->count())->toBe(3);

    $student = User::factory()->create(['username' => 'student_attempt']);
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'user_id' => $student->id,
        'score' => 100,
        'correct_answers' => 1,
        'wrong_answers' => 0,
        'unanswered' => 0,
        'started_at' => now()->subMinute(),
        'completed_at' => now(),
    ]);

    Livewire::test('admin.courses.quizzes.builder', ['course' => $course->id, 'quiz' => $quiz->id])
        ->call('deleteQuestion', $question->id);

    expect($quiz->questions()->find($question->id))->not->toBeNull();
});

test('BUG-04: admin analytics dashboard and exports run cleanly on sqlite across all periods', function () {
    [$admin, $course] = createAdminAndCourse();

    $student = User::factory()->create(['username' => 'analytics_student']);
    Enrollment::create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrolled_at' => now(),
    ]);

    $this->actingAs($admin);

    foreach (['7d', '30d', '6m', '12m', 'all'] as $period) {
        $this->get(route('admin.dashboard', ['period' => $period]))
            ->assertOk()
            ->assertSee('Executive Dashboard');
    }

    $this->get(route('admin.analytics.export', ['period' => '30d']))
        ->assertOk();

    $this->get(route('admin.analytics.export-pdf', ['period' => '30d']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('PB-03: admin review history excludes official classes and shows latest submission feedback', function () {
    [$admin, $officialCourse, $category] = createAdminAndCourse();

    $creator = User::factory()->create(['username' => 'community_creator']);
    $rejectedCommunity = Course::create([
        'creator_id' => $creator->id,
        'category_id' => $category->id,
        'title' => 'Kelas Komunitas Ditolak',
        'slug' => 'kelas-komunitas-ditolak-'.uniqid(),
        'description' => 'Deskripsi.',
        'level' => 'beginner',
        'course_type' => 'community',
        'status' => 'rejected',
        'rejection_reason' => 'Alasan lama',
    ]);

    CourseSubmission::create([
        'course_id' => $rejectedCommunity->id,
        'status' => 'rejected',
        'feedback' => 'Feedback terbaru dari submission',
        'reviewer_id' => $admin->id,
        'reviewed_at' => now(),
    ]);

    $this->actingAs($admin);

    Livewire::test('admin.courses.history')
        ->assertSee('Kelas Komunitas Ditolak')
        ->assertSee('Feedback terbaru dari submission')
        ->assertDontSee($officialCourse->title);
});
