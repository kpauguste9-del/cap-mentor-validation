<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property int $revision
 * @property string $phase
 * @property string|null $gesture
 * @property list<array{role: string, text: string}> $messages
 * @property array{gesture: string, label: string, try: string, focus: string, source: string}|null $synthesis
 * @property string|null $simulation_id
 * @property Carbon $expires_at
 */
class CoachConversation extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'revision', 'phase', 'gesture', 'messages', 'synthesis', 'simulation_id', 'expires_at'];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'messages' => 'encrypted:array',
            'synthesis' => 'encrypted:array',
            'expires_at' => 'datetime',
        ];
    }
}
