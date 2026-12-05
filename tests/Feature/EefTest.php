<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Eef\Assistant;
use App\Services\Eef\Corpus;
use App\Services\Knowledge\Terms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EefTest extends TestCase
{
    use RefreshDatabase;

    private int $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['eef.enabled' => true, 'agents.mentor_driver' => 'local', 'simulation.engine_token' => str_repeat('k', 40)]);
        $this->document = DB::table('eef_documents')->insertGetId(['filename' => 'eef.pdf', 'title' => 'EEF Metacognition', 'sha256' => str_repeat('a', 64), 'pdf_path' => 'eef/test.pdf', 'pages' => 3, 'chunk_count' => 2, 'ocr' => false, 'indexed_at' => now()]);
        foreach ([['page' => 2, 'content' => 'Metacognitive planning and monitoring strategies help pupils check understanding. Scaffolding supports independent learning with guided practice.'], ['page' => 3, 'content' => 'Modelling worked examples makes thinking visible. Teachers can model planning, monitoring and evaluation before independent practice.']] as $i => $row) {
            DB::table('eef_chunks')->insert(['document_id' => $this->document, 'position' => $i, 'terms' => json_encode(Terms::of($row['content']))] + $row);
        }
        Storage::disk('local')->put('eef/test.pdf', '%PDF-1.4 test');
    }

    public function test_french_query_finds_english_passages_with_scores_and_pages(): void
    {
        $sources = app(Corpus::class)->search('Comment aider mes élèves à planifier et vérifier leur compréhension ?');
        $this->assertNotEmpty($sources);
        $this->assertGreaterThan(0, $sources[0]['score']);
        $this->assertSame('BM25', $sources[0]['score_method']);
        $this->assertContains($sources[0]['page'], [2, 3]);
        $this->assertStringContainsString('#page=', $sources[0]['url']);
    }

    public function test_generated_response_uses_only_numbered_eef_sources(): void
    {
        Http::fake(['127.0.0.1:8765/rag' => Http::response(['answer' => 'Proposez une planification explicite et une vérification de compréhension [1].', 'citations' => [1], 'latex' => null])]);
        $reply = app(Assistant::class)->reply('Comment aider mes élèves à planifier leur travail ?');
        $this->assertSame('local', $reply['mode']);
        $this->assertFalse($reply['fallback']);
        $this->assertSame('eef', $reply['sources'][0]['corpus']);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/rag') && $request['sources'][0]['content'] !== '' && $request['mode'] === 'library');
    }

    public function test_failure_empty_response_and_invalid_citations_fall_back_to_real_passages(): void
    {
        foreach ([Http::response([], 503), Http::response(['answer' => '', 'citations' => []]), Http::response(['answer' => 'Réponse inventée [99].', 'citations' => [99]])] as $response) {
            Http::fake(['*' => $response]);
            $reply = app(Assistant::class)->reply('Comment guider les élèves vers une stratégie autonome ?');
            $this->assertSame('extractive', $reply['mode']);
            $this->assertTrue($reply['fallback']);
            $this->assertStringContainsString($reply['sources'][0]['excerpt'], $reply['text']);
            $this->assertStringNotContainsString('inventée', $reply['text']);
        }
    }

    public function test_unrelated_questions_abstain_without_calling_a_model(): void
    {
        foreach (['Qui est le président de la France ?', 'Aide-moi à rédiger un contrat commercial.', 'Une question : quelle est la capitale du Japon ?', 'Comment préparer un gâteau au chocolat ?', 'Propose une stratégie marketing pour vendre.'] as $question) {
            $reply = app(Assistant::class)->reply($question);
            $this->assertTrue($reply['abstained']);
            $this->assertSame([], $reply['sources']);
        }
        Http::assertNothingSent();
    }

    public function test_pdf_citation_keeps_its_original_version(): void
    {
        $hash = str_repeat('b', 64);
        Storage::disk('local')->put('eef-originals/'.$hash.'.pdf', '%PDF-1.4 original');
        $this->actingAs(User::factory()->create());
        $response = $this->get('/referentiel/eef/'.$this->document.'/pdf?v='.$hash)->assertOk();
        $this->assertSame(Storage::disk('local')->path('eef-originals/'.$hash.'.pdf'), $response->baseResponse->getFile()->getPathname());
        $this->get('/referentiel/eef/'.$this->document.'/pdf?v=../../private')->assertNotFound();
    }

    public function test_mentor_is_grounded_in_shared_eef_and_pdf_requires_login(): void
    {
        $this->get('/referentiel/eef/'.$this->document.'/pdf')->assertRedirect('/login');
        $teacher = User::factory()->create();
        config(['agents.mentor_driver' => 'scripted']);
        $this->actingAs($teacher)->postJson('/mentor/questions', ['question' => 'Comment aider un élève avec la métacognition ?', 'revision' => 0, 'agent' => 'mentor'])->assertOk()->assertJsonPath('messages.1.corpus', 'eef')->assertJsonPath('messages.1.mode', 'extractive');
        $this->get('/referentiel/eef/'.$this->document.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/referentiel/eef/999999/pdf')->assertNotFound();
    }
}
