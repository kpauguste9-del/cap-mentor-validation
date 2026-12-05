<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||!str_starts_with(config('database.connections.sqlite.database'),sys_get_temp_dir().'/'))throw new RuntimeException('Base isolée requise.');
// Seul le corpus pédagogique commun est copié, jamais les comptes ou feedbacks.
$source=new PDO('sqlite:file:'.base_path('database/database.sqlite').'?mode=ro');
foreach(['eef_documents','eef_chunks'] as $table) {
 foreach($source->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC) as $row) Illuminate\Support\Facades\DB::table($table)->insert($row);
}
$password=Illuminate\Support\Str::random(36);$user=App\Models\User::factory()->create(['password'=>$password]);
echo json_encode(['email'=>$user->email,'password'=>$password]);
