<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('latex_projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->unsignedInteger('revision');
            $t->timestamps();
        });
        Schema::create('latex_versions', function (Blueprint $t) {
            $t->foreignId('project_id')->constrained('latex_projects')->cascadeOnDelete();
            $t->unsignedInteger('revision');
            $t->longText('source');
            $t->timestamp('created_at');
            $t->primary(['project_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('latex_versions');
        Schema::dropIfExists('latex_projects');
    }
};
