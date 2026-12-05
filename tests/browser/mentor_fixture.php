<?php

use App\Models\User;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// À exécuter uniquement par mentor.py sur sa base SQLite temporaire.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (app()->environment() !== 'testing' || ! str_starts_with(config('database.connections.sqlite.database'), sys_get_temp_dir().'/')) {
    throw new RuntimeException('La recette exige une base de test temporaire.');
}
$password = Str::random(36);
$user = User::factory()->create(['name' => 'Professeur de recette', 'password' => $password]);
$markdown = "# Dérivée du produit\n\nPour deux fonctions dérivables u et v, la dérivée du produit est donnée par $(uv)' = u'v + uv'$.";
$id = DB::table('knowledge_documents')->insertGetId([
    'user_id' => $user->id, 'title' => 'Cours de recette', 'origin' => 'markdown', 'status' => 'indexe',
    'markdown' => $markdown, 'created_at' => now(), 'updated_at' => now(),
]);
app(KnowledgeBase::class)->index($id, $user->id, $markdown);
echo json_encode(['email' => $user->email, 'password' => $password]);
