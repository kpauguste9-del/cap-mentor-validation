<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('filename');
            $table->text('payload');
            $table->string('status')->default('preview');
            $table->unsignedInteger('inserted')->default(0);
            $table->unsignedInteger('duplicates')->default(0);
            $table->timestamps();
        });
        Schema::create('feedback_records', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('import_id')->constrained('feedback_imports');
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->text('content');
            $table->string('source', 30);
            $table->date('observed_on')->nullable();
            $table->decimal('rating', 6, 2)->nullable();
            $table->text('section')->nullable();
            $table->text('cycle')->nullable();
            $table->string('suggested_gesture', 20)->nullable();
            $table->string('fingerprint', 64)->unique();
            $table->foreignId('mentor_feedback_id')->nullable()->constrained('mentor_feedback')->nullOnDelete();
            $table->timestamps();
            $table->index(['teacher_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_records');
        Schema::dropIfExists('feedback_imports');
    }
};
