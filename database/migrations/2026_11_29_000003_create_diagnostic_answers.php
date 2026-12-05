<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diagnostic_answers', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('situation');
            $table->string('choice');
            $table->timestamp('answered_at');
            $table->primary(['user_id', 'version', 'situation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnostic_answers');
    }
};
