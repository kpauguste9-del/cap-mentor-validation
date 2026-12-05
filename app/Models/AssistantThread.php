<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Conversation avec l'agent documentaire, chiffrée au repos.
 * channel : bibliotheque, atelier (project_id renseigné) ou orchestrateur.
 *
 * @property string $id
 * @property int $user_id
 * @property int|null $project_id
 * @property string $channel
 * @property int $revision
 * @property list<array<string, mixed>> $messages
 */
class AssistantThread extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'project_id', 'channel', 'messages'];

    protected function casts(): array
    {
        return ['messages' => 'encrypted:array', 'revision' => 'integer'];
    }

    public static function current(int $userId, ?int $projectId, ?string $channel = null): self
    {
        $channel ??= $projectId === null ? 'bibliotheque' : 'atelier';

        return self::where('user_id', $userId)->where('project_id', $projectId)->where('channel', $channel)->latest('updated_at')->first()
            ?? self::create(['user_id' => $userId, 'project_id' => $projectId, 'channel' => $channel, 'messages' => []]);
    }

    /** @param array<string, mixed> ...$lines */
    public function record(array ...$lines): void
    {
        $messages = [...$this->messages, ...$lines];
        $this->messages = array_values(array_slice($messages, -(int) config('knowledge.thread_messages')));
        $this->save();
    }

    /** @return list<array{role: string, text: string}> */
    public function history(): array
    {
        return array_map(fn ($m) => ['role' => $m['role'], 'text' => $m['text']], $this->messages);
    }

    /**
     * Sauvegarde atomique : un autre onglet ou une suppression invalide la réponse.
     *
     * @param  array<string, mixed>  ...$lines
     */
    public function recordAtRevision(int $revision, array ...$lines): bool
    {
        $this->messages = array_values(array_slice(
            [...$this->messages, ...$lines], -(int) config('knowledge.thread_messages'),
        ));
        $written = DB::table('assistant_threads')->where('id', $this->id)
            ->where('revision', $revision)->update([
                'messages' => $this->getAttributes()['messages'],
                'revision' => $revision + 1,
                'updated_at' => now(),
            ]);
        if ($written) {
            $this->revision = $revision + 1;
        }

        return $written === 1;
    }
}
