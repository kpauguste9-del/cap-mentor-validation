<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Sépare les conversations : bibliothèque, atelier et orchestrateur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_threads', function (Blueprint $table) {
            $table->string('channel', 20)->default('bibliotheque')->after('project_id');
        });
        DB::table('assistant_threads')->whereNotNull('project_id')->update(['channel' => 'atelier']);
    }

    public function down(): void
    {
        Schema::table('assistant_threads', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};
