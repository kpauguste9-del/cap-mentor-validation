<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_modules', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('title');
            $t->text('summary');
            $t->unsignedInteger('position')->unique();
            $t->boolean('published')->default(false);
            $t->timestamps();
        });
        Schema::table('lessons', function (Blueprint $t) {
            $t->foreignId('training_module_id')->nullable()->constrained('training_modules')->nullOnDelete();
            $t->unsignedInteger('position')->default(0);
            $t->string('import_key')->nullable()->unique();
            $t->string('transcript_label')->default('Transcription');
        });
        Schema::table('lesson_progress', function (Blueprint $t) {
            $t->timestamp('completed_at')->nullable();
        });
        Schema::create('training_readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('module_id')->constrained('training_modules')->cascadeOnDelete();
            $t->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete();
            $t->string('title');
            $t->string('path');
            $t->string('import_key')->unique();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('training_reading_progress', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('reading_id')->constrained('training_readings')->cascadeOnDelete();
            $t->timestamp('completed_at');
            $t->primary(['user_id', 'reading_id']);
        });
        Schema::create('training_quizzes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('module_id')->constrained('training_modules')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->unsignedInteger('pass_score')->default(80);
            $t->json('questions');
            $t->timestamps();
            $t->unique(['module_id', 'version']);
        });
        Schema::create('training_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('quiz_id')->constrained('training_quizzes')->cascadeOnDelete();
            $t->json('answers');
            $t->unsignedInteger('score');
            $t->boolean('passed');
            $t->timestamp('created_at');
            $t->index(['user_id', 'quiz_id']);
        });
        Schema::create('training_unlocks', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('module_id')->constrained('training_modules')->cascadeOnDelete();
            $t->timestamp('granted_at');
            $t->primary(['user_id', 'module_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_unlocks');
        Schema::dropIfExists('training_attempts');
        Schema::dropIfExists('training_quizzes');
        Schema::dropIfExists('training_reading_progress');
        Schema::dropIfExists('training_readings');
        Schema::table('lesson_progress', fn (Blueprint $t) => $t->dropColumn('completed_at'));
        Schema::table('lessons', function (Blueprint $t) {
            $t->dropConstrainedForeignId('training_module_id');
            $t->dropColumn(['position', 'import_key', 'transcript_label']);
        });
        Schema::dropIfExists('training_modules');
    }
};
