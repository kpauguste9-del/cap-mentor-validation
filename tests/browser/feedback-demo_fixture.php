<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || !str_starts_with(config('database.connections.sqlite.database'),sys_get_temp_dir().'/')) throw new RuntimeException('Base de test temporaire requise.');
$password=Illuminate\Support\Str::random(36);
$admin=App\Models\User::factory()->create(['password'=>$password]);
$secret='JBSWY3DPEHPK3PXP';
$admin->forceFill(['role'=>'administrateur','two_factor_secret'=>encrypt($secret),'two_factor_confirmed_at'=>now()])->save();
$teacher=App\Models\User::factory()->create(['name'=>'Élise Recette']);
$teacher->forceFill(['feedback_external_id'=>'DEMO_TEACHER_001','is_feedback_demo'=>true])->save();
$real=App\Models\User::factory()->create(['name'=>'Professeur Recette Réel']);
echo json_encode(['email'=>$admin->email,'password'=>$password,'secret'=>$secret,'teacher_email'=>$teacher->email,'real_id'=>$real->id]);
