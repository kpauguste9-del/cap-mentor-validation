<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    use RefreshDatabase;

    public function test_publication_requires_privileged_role_and_confirmed_mfa(): void
    {
        $teacher = User::factory()->create();
        $this->actingAs($teacher)->get('/formation/gestion')->assertForbidden();
        $teacher->forceFill(['role' => 'pedagogique'])->save();
        $this->get('/formation/gestion')->assertForbidden();
        $teacher->forceFill(['two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->post('/formation/gestion', ['module' => 'Écoute', 'title' => 'Reformuler', 'objective' => 'Faire préciser une idée', 'transcript' => 'Invitez la personne à préciser son exemple.'])->assertRedirect();
        $id = DB::table('lessons')->value('id');
        $video = new UploadedFile(base_path('tests/Fixtures/capsule-test.webm'), 'capsule.webm', 'video/webm', null, true);
        Storage::fake('local');
        $this->post("/formation/gestion/$id/video", ['video' => $video])->assertRedirect();
        Storage::disk('local')->assertExists(DB::table('lessons')->where('id', $id)->value('video'));
        $this->get("/formation/$id")->assertNotFound();
        $this->put("/formation/gestion/$id", ['published' => true])->assertRedirect();
        $this->get("/formation/$id")->assertInertia(fn (Assert $p) => $p->component('lecon')->where('lesson.title', 'Reformuler')->where('lesson.hasVideo', true));
        $this->put("/formation/gestion/$id", ['published' => false])->assertRedirect();
        $this->get("/formation/$id")->assertNotFound();
    }

    public function test_video_and_resume_are_scoped_to_published_lessons_and_the_viewer(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('capsules/test.mp4', 'test asset');
        $id = DB::table('lessons')->insertGetId(['module' => 'Test', 'title' => 'Test', 'objective' => 'Test', 'transcript' => 'Test', 'video' => 'capsules/test.mp4', 'published' => true]);
        $url = "/formation/$id";
        $this->get("$url/video")->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get("$url/video")->assertOk();
        $this->putJson("$url/progression", ['seconds' => -1])->assertUnprocessable();
        $this->putJson("$url/progression", ['seconds' => 27])->assertNoContent();
        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('seconds', 27));
        $this->actingAs(User::factory()->create())->get($url)->assertInertia(fn (Assert $p) => $p->where('seconds', 0));
        DB::table('lessons')->where('id', $id)->update(['published' => false]);
        $this->get("$url/video")->assertNotFound();
        $this->putJson("$url/progression", ['seconds' => 28])->assertNotFound();
    }
}
