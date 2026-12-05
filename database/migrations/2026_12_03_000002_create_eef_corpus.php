<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eef_documents', function (Blueprint $table) {
            $table->id();
            $table->string('filename')->unique();
            $table->string('title');
            $table->string('sha256', 64);
            $table->string('pdf_path');
            $table->unsignedInteger('pages');
            $table->unsignedInteger('chunk_count');
            $table->boolean('ocr')->default(false);
            $table->timestamp('indexed_at');
        });
        Schema::create('eef_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('eef_documents')->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->unsignedInteger('position');
            $table->text('content');
            $table->text('terms');
            $table->unique(['document_id', 'page', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eef_chunks');
        Schema::dropIfExists('eef_documents');
    }
};
