<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (app()->environment() !== 'testing' || ! str_starts_with(config('database.connections.sqlite.database'), sys_get_temp_dir().'/')) {
    throw new RuntimeException('La recette exige une base de test temporaire.');
}
$password = Str::random(36);
$user = User::factory()->create(['name' => 'Nadia Recette', 'password' => $password]);
echo json_encode(['email' => $user->email, 'password' => $password]);
