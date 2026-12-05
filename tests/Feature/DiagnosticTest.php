<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiagnosticTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_resumes_their_diagnostic_and_receives_a_choice_specific_review(): void
    {
        $this->actingAs(User::factory()->create());
        $answer = ['version' => 1, 'choice' => 'essai'];
        $this->post('/diagnostic/confiance', $answer)->assertRedirect('/diagnostic');
        $this->post('/diagnostic/confiance', $answer)->assertRedirect('/diagnostic');
        $this->post('/diagnostic/confiance', ['version' => 1, 'choice' => 'modele'])->assertSessionHasErrors('choice');
        $this->assertDatabaseCount('diagnostic_answers', 1);
        $this->get('/diagnostic')->assertInertia(fn (Assert $page) => $page->component('diagnostic')
            ->where('next.id', 'comprehension')->has('reviews', 1)
            ->where('reviews.0.advice', config('diagnostic.situations.confiance.choices.essai')[1]));
        $this->post('/diagnostic/comprehension', ['version' => 1, 'choice' => 'serie'])->assertRedirect('/diagnostic');
        $this->post('/diagnostic/feedback', ['version' => 1, 'choice' => 'cible'])->assertRedirect('/diagnostic');
        $this->get('/diagnostic')->assertInertia(fn (Assert $page) => $page->where('next', null)->has('reviews', 3));
        $this->actingAs(User::factory()->create())->get('/diagnostic')->assertInertia(fn (Assert $page) => $page
            ->where('next.id', 'confiance')->has('reviews', 0));
    }

    public function test_only_verified_teachers_can_submit_valid_versioned_choices(): void
    {
        $this->get('/diagnostic')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->post('/diagnostic/confiance')->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())->post('/diagnostic/confiance', ['version' => 2, 'choice' => 'cible'])
            ->assertSessionHasErrors(['version', 'choice']);
        $this->post('/diagnostic/inconnue')->assertNotFound();
        $this->assertDatabaseCount('diagnostic_answers', 0);
    }
}
