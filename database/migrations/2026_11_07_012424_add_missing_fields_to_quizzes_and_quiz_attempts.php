
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Menambahkan passing score pada quizzes
        Schema::table('quizzes', function (Blueprint $table) {
            $table->decimal('passing_score', 5, 2)
                ->default(70)
                ->after('description');
        });

        // Melengkapi informasi quiz attempts
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unsignedInteger('unanswered')
                ->default(0)
                ->after('wrong_answers');

            $table->timestamp('started_at')
                ->nullable()
                ->after('unanswered');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropTimestamps();
            $table->dropColumn([
                'unanswered',
                'started_at',
            ]);
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('passing_score');
        });
    }
};
