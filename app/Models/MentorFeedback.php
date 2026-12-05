<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Retour de l'équipe pédagogique sur un professeur.
 * Il oriente la génération de scénarios et n'est jamais montré au professeur.
 *
 * @property int $id
 * @property int $teacher_id
 * @property int|null $author_id
 * @property string $gesture
 * @property string $setting
 * @property string|null $observation
 * @property Carbon|null $used_at
 * @property Carbon $created_at
 */
class MentorFeedback extends Model
{
    protected $table = 'mentor_feedback';

    protected $fillable = ['teacher_id', 'author_id', 'gesture', 'setting', 'observation', 'used_at'];

    protected function casts(): array
    {
        return [
            'setting' => 'encrypted',
            'observation' => 'encrypted',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
