<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'profile_photo', 'bio', 'show_progress', 'show_learning'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'show_progress' => 'boolean',
            'show_learning' => 'boolean',
        ];
    }

    // Kelas yang dibuat pengguna
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'creator_id');
    }

    // Kelas yang diikuti pengguna
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    // Progres belajar pengguna
    public function progress(): HasMany
    {
        return $this->hasMany(Progress::class);
    }

    // Percobaan kuis pengguna
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    // Rating yang diberikan pengguna
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    // Komentar yang ditulis pengguna
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    // Sertifikat milik pengguna
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    // Tautan portofolio pengguna
    public function portfolioLinks(): HasMany
    {
        return $this->hasMany(PortfolioLink::class);
    }

    // Riwayat percakapan dengan TUT AI
    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }
}
