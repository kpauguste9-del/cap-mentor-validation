<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role')->default('enseignant'));
        Schema::create('lessons', function (Blueprint $t) {
            $t->id();
            $t->string('module');
            $t->string('title');
            $t->text('objective');
            $t->text('transcript');
            $t->string('video')->nullable();
            $t->boolean('published')->default(false);
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('lesson_progress', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('seconds');
            $t->timestamp('updated_at');
            $t->primary(['user_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_progress');
        Schema::dropIfExists('lessons');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
