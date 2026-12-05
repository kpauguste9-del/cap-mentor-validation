<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkshopTest extends TestCase
{
    use RefreshDatabase;

    public function test_versions_are_atomic_and_private(): void
    {
        $this->actingAs(User::factory()->create())->post('/atelier', ['title' => 'Fractions'])->assertRedirect();
        $id = DB::table('latex_projects')->value('id');
        $url = "/atelier/$id";
        $change = ['title' => 'Révision', 'source' => 'Texte révisé', 'revision' => 1];
        $this->put($url, $change)->assertRedirect();
        $this->put($url, $change)->assertSessionHasErrors('revision');
        $this->assertDatabaseCount('latex_versions', 2);
        $this->get("$url/sources/2")->assertOk()->assertContent('Texte révisé');
        $this->get("$url/sources/1")->assertOk()->assertSee('documentclass');
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->put($url, $change)->assertNotFound();
        $this->get("$url/sources/1")->assertNotFound();
    }
}
