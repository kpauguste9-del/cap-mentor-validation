<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('feedback_external_id', 128)->nullable()->unique();
            $table->boolean('is_feedback_demo')->default(false);
        });
        Schema::table('feedback_records', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('feedback_records', fn (Blueprint $table) => $table->dropColumn('is_demo'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['feedback_external_id']);
            $table->dropColumn(['feedback_external_id', 'is_feedback_demo']);
        });
    }
};
