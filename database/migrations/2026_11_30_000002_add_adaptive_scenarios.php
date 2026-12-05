<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_simulations', function (Blueprint $table) {
            $table->text('scenario_card')->nullable();
            $table->text('next_scenario')->nullable();
            $table->uuid('source_simulation_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('mentor_simulations', function (Blueprint $table) {
            $table->dropUnique(['source_simulation_id']);
            $table->dropColumn(['scenario_card', 'next_scenario', 'source_simulation_id']);
        });
    }
};
