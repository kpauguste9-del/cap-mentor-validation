<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision')->default(0);
            $table->string('phase', 20);
            $table->string('gesture', 20)->nullable();
            $table->text('messages');
            $table->text('synthesis')->nullable();
            $table->uuid('simulation_id')->nullable()->unique();
            $table->timestamps();
            $table->timestamp('expires_at')->index();
            $table->index(['user_id', 'created_at']);
        });

        // Retours de l'équipe pédagogique. Jamais exposés au professeur concerné.
        Schema::create('mentor_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gesture', 20);
            $table->text('setting');
            $table->text('observation')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['teacher_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_feedback');
        Schema::dropIfExists('coach_conversations');
    }
};
