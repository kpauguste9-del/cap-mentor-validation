<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_documents', function (Blueprint $table) {
            $table->longText('latex_source')->nullable();
        });
        Schema::table('latex_builds', function (Blueprint $table) {
            $table->string('source_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_documents', fn (Blueprint $table) => $table->dropColumn('latex_source'));
        Schema::table('latex_builds', fn (Blueprint $table) => $table->dropColumn('source_hash'));
    }
};
