<?php

use App\Http\Controllers\AdminAnalyticsController;
use App\Http\Controllers\CertificateFileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::livewire('/register', 'auth.register')
        ->name('register');

    Route::livewire('/login', 'auth.login')
        ->name('login');

    Route::livewire('/forgot-password', 'auth.forgot-password')
        ->name('password.request');

    Route::livewire('/reset-password/{token}', 'auth.reset-password')
        ->name('password.reset');
});

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::livewire('/courses/{course}', 'courses.show')
    ->whereNumber('course')
    ->name('courses.show');

Route::livewire('/profile/{username}', 'profile.show')
    ->name('profile.show');

Route::get('/profile/{username}/certificates/{certificate}', CertificateFileController::class)
    ->whereNumber('certificate')
    ->name('profile.certificates.file');

Route::middleware('auth')->group(function (): void {
    Route::livewire('/dashboard', 'dashboard')
        ->name('dashboard');

    Route::livewire('/courses', 'courses.index')
        ->name('courses.index');

    Route::livewire('/settings/profile', 'profile.settings')
        ->name('profile.settings');

    Route::livewire('/settings/certificates', 'profile.certificates')
        ->name('profile.certificates');

    Route::livewire('/my-classes', 'courses.my-classes')
        ->name('courses.my-classes');

    Route::livewire('/my-classes/{course}/curriculum', 'courses.curriculum')
        ->whereNumber('course')
        ->name('courses.curriculum');

    Route::livewire('/my-classes/{course}/quizzes', 'courses.quizzes')
        ->whereNumber('course')
        ->name('courses.quizzes');

    Route::livewire('/create-course', 'courses.create')
        ->name('courses.create');

    Route::livewire('/learn/{course}/quiz/{quiz}/history', 'learning.quiz-history')
        ->whereNumber(['course', 'quiz'])
        ->name('learning.quiz-history');

    Route::livewire('/learn/{course}/quiz/{quiz}/review/{attempt}', 'learning.quiz-review')
        ->whereNumber(['course', 'quiz', 'attempt'])
        ->name('learning.quiz-review');

    Route::livewire('/learn/{course}/quiz/{quiz}', 'learning.quiz')
        ->whereNumber(['course', 'quiz'])
        ->name('learning.quiz');

    Route::livewire('/learn/{course}/{lesson?}', 'learning.show')
        ->whereNumber(['course', 'lesson'])
        ->name('learning.show');

    Route::livewire('/tut-ai', 'learning.tut-ai')
        ->name('learning.ai');
});

// Halaman khusus Admin
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function (): void {
        Route::get('/', [AdminAnalyticsController::class, 'dashboard'])
            ->name('dashboard');

        Route::livewire('/courses', 'admin.courses.index')
            ->name('courses.index');

        Route::livewire('/courses/review', 'admin.courses.review')
            ->name('courses.review');

        Route::livewire('/courses/history', 'admin.courses.history')
            ->name('courses.history');

        Route::livewire('/courses/{course}/review', 'admin.courses.show-review')
            ->whereNumber('course')
            ->name('courses.show-review');

        Route::livewire('/courses/{course}/curriculum', 'admin.courses.curriculum')
            ->whereNumber('course')
            ->name('courses.curriculum');

        Route::livewire('/courses/{course}/quizzes', 'admin.courses.quizzes.index')
            ->whereNumber('course')
            ->name('courses.quizzes.index');

        Route::livewire('/courses/{course}/quizzes/{quiz}/builder', 'admin.courses.quizzes.builder')
            ->whereNumber(['course', 'quiz'])
            ->name('courses.quizzes.builder');

        Route::livewire('/courses/{course}/quizzes/{quiz}/preview', 'admin.courses.quizzes.preview')
            ->whereNumber(['course', 'quiz'])
            ->name('courses.quizzes.preview');

        Route::livewire('/users', 'admin.users.index')
            ->name('users.index');

        Route::livewire('/users/{user}', 'admin.users.show')
            ->whereNumber('user')
            ->name('users.show');

        Route::livewire('/categories', 'admin.categories.index')
            ->name('categories.index');

        Route::livewire('/official-classes', 'admin.official-classes.index')
            ->name('official-classes.index');

        Route::livewire('/comments', 'admin.comments.index')
            ->name('comments.index');

        Route::get('/analytics/export', [AdminAnalyticsController::class, 'exportExcel'])
            ->name('analytics.export');

        Route::get('/analytics/export-pdf', [AdminAnalyticsController::class, 'exportPdf'])
            ->name('analytics.export-pdf');
    });
