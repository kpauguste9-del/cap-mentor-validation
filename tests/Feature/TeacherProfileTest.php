<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_resume_and_change_their_profile(): void
    {
        $teacher = User::factory()->create();
        $this->actingAs($teacher)->put('/mon-parcours', [
            'experience' => 'pratique', 'years' => 3, 'objective' => 'feedback',
        ])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')->where('profile.years', 3)->where('profile.objective', 'feedback'));
        $this->put('/mon-parcours', ['experience' => 'debut', 'years' => 3])->assertRedirect();
        $this->assertDatabaseHas('teacher_profiles', ['user_id' => $teacher->id, 'years' => null]);
    }

    public function test_profile_is_scoped_to_signed_in_teacher(): void
    {
        $other = User::factory()->create();
        $this->actingAs(User::factory()->create())->put('/mon-parcours', [
            'user_id' => $other->id, 'experience' => 'debut',
        ])->assertRedirect();
        $this->actingAs($other)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('profile', null));
    }

    public function test_years_required_for_practicing_teacher(): void
    {
        $this->actingAs(User::factory()->create())->put('/mon-parcours', ['experience' => 'pratique'])
            ->assertSessionHasErrors('years');
    }

    public function test_unverified_user_cannot_save(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->put('/mon-parcours', ['experience' => 'debut'])
            ->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('teacher_profiles', 0);
    }

    public function test_incomplete_draft_can_be_resumed_and_stale_writes_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $url = '/mon-parcours/brouillon';
        $this->patchJson($url, ['revision' => 0, 'experience' => 'pratique'])->assertOk()->assertJsonPath('revision', 1);
        $this->patchJson($url, ['revision' => 0])->assertConflict();
        $this->patchJson($url, ['revision' => 1, 'experience' => 'pratique', 'years' => 81])->assertUnprocessable();
        $this->patchJson($url, ['revision' => 1, 'experience' => 'debut', 'years' => 4])->assertOk();
        $this->patchJson($url, ['revision' => 1])->assertConflict();
        $this->assertDatabaseHas('teacher_profiles', ['experience' => 'debut', 'years' => null, 'revision' => 2]);
        $this->actingAs(User::factory()->create())->patchJson($url, ['revision' => 2])->assertConflict();
    }

    public function test_explicit_save_invalidates_open_drafts(): void
    {
        $this->actingAs(User::factory()->create())->patchJson('/mon-parcours/brouillon', ['revision' => 0])->assertOk();
        $this->put('/mon-parcours', ['experience' => 'debut'])->assertRedirect();
        $this->patchJson('/mon-parcours/brouillon', ['revision' => 1])->assertConflict();
    }
}
