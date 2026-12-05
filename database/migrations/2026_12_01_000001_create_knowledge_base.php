<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bibliothèque privée (RAG) et compilation des fiches.
 * SQLite stocke les vecteurs en JSON ; la cible PostgreSQL utilisera pgvector.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('origin', 20); // texte, markdown, latex, pdf, mineru
            $table->string('status', 20)->default('indexe');
            $table->longText('markdown');
            $table->unsignedInteger('chunk_count')->default(0);
            $table->string('embedding_model', 120)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('knowledge_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('heading', 240)->nullable();
            $table->text('content');
            $table->json('terms');
            $table->json('embedding')->nullable();
            $table->index(['user_id', 'document_id']);
        });

        Schema::create('assistant_threads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('latex_projects')->cascadeOnDelete();
            $table->text('messages');
            $table->timestamps();
            $table->index(['user_id', 'project_id', 'updated_at']);
        });

        Schema::create('latex_builds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('latex_projects')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('status', 20);
            $table->text('log');
            $table->string('pdf_path')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at');
            $table->index(['project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('latex_builds');
        Schema::dropIfExists('assistant_threads');
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_documents');
    }
};
