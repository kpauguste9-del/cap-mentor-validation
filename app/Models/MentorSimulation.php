<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property list<array{role: string, text: string, emotion?: string, speaker?: string}> $messages
 * @property array<string, mixed>|null $review
 * @property array<string, mixed>|null $scenario_card
 * @property array<string, mixed>|null $next_scenario
 * @property Carbon $expires_at
 */
class MentorSimulation extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'character', 'revision', 'messages', 'review', 'expires_at', 'scenario_card', 'next_scenario', 'source_simulation_id', 'group_state'];

    protected function casts(): array
    {
        return [
            'group_state' => 'encrypted:array',
            'revision' => 'integer',
            'messages' => 'encrypted:array',
            'review' => 'encrypted:array',
            'scenario_card' => 'encrypted:array',
            'next_scenario' => 'encrypted:array',
            'expires_at' => 'datetime',
        ];
    }
}
