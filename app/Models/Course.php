<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany; // dari file User.php

class Course extends Model
{
    // Kolom yang boleh diisi melalui mass assignment
    protected $fillable = [
        'creator_id',
        'category_id',
        'title',
        'slug',
        'description',
        'thumbnail',
        'level',
        'course_type',
        'status',
        'rejection_reason',
    ];

    // Pengguna yang membuat kelas
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    // Kategori kelas
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // Bab dalam kelas
    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class);
    }

    // Pengguna yang mendaftar di kelas
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    // Progres belajar kelas
    public function progress(): HasMany
    {
        return $this->hasMany(Progress::class);
    }

    // Kuis dalam kelas
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    // Rating kelas
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    // Komentar pada kelas
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    // Pengajuan kelas untuk ditinjau Admin
    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class);
    }

    /**
     * Evaluasi kelengkapan kelas sebelum diajukan untuk review Admin.
     *
     * @return array{checks: array<string, bool>, missing: list<string>, isReady: bool}
     */
    public function readinessCheck(): array
    {
        $this->loadMissing(['category', 'chapters.lessons']);

        $chapters = $this->chapters;

        $hasTitle = filled($this->title);
        $hasDescription = filled($this->description);
        $hasCategory = filled($this->category_id) && $this->category !== null;
        $hasLevel = in_array($this->level, ['beginner', 'intermediate', 'advanced'], true);
        $hasChapter = $chapters->isNotEmpty();

        $allChaptersHaveLessons = $hasChapter
            && $chapters->every(
                fn ($chapter) => $chapter->lessons->isNotEmpty()
            );

        $allLessonsHaveContent = $hasChapter
            && $chapters->flatMap->lessons->isNotEmpty()
            && $chapters->flatMap->lessons->every(function ($lesson): bool {
                $hasValidVideo = filled($lesson->video_url)
                    && (bool) preg_match(
                        '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([a-zA-Z0-9_-]{11})~i',
                        (string) $lesson->video_url
                    );

                return filled($lesson->content)
                    || $hasValidVideo
                    || filled($lesson->image)
                    || filled($lesson->code);
            });

        $checks = [
            'Judul kelas tersedia' => $hasTitle,
            'Deskripsi kelas tersedia' => $hasDescription,
            'Kategori kelas dipilih' => $hasCategory,
            'Tingkat kesulitan (level) valid' => $hasLevel,
            'Minimal satu Chapter' => $hasChapter,
            'Setiap Chapter memiliki Lesson' => $allChaptersHaveLessons,
            'Setiap Lesson memiliki materi' => $allLessonsHaveContent,
        ];

        $missing = array_keys(array_filter($checks, fn (bool $ok): bool => ! $ok));

        return [
            'checks' => $checks,
            'missing' => $missing,
            'isReady' => $missing === [],
        ];
    }
}
