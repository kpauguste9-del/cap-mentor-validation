<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Recette OCR explicite : nécessite les modèles prêts et des copies locales de test. */
class MineruRealTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('CAP_MINERU_REAL_TEST') !== 'true') {
            $this->markTestSkipped('Recette MinerU réelle désactivée : définir CAP_MINERU_REAL_TEST=true.');
        }
        Http::preventStrayRequests();
        Storage::fake('local');
        config(['knowledge.mineru_binary' => base_path('services/mineru/.venv/bin/mineru-kit'),
            'knowledge.mineru_cli' => 'kit', 'knowledge.mineru_tier' => 'basic',
            'knowledge.embedding_driver' => 'none', 'knowledge.answer_driver' => 'extractive']);
        $this->actingAs(User::factory()->create());
    }

    public function test_scanned_formulas_and_table_are_indexed_and_become_a_compilable_private_sheet(): void
    {
        $pdf = getenv('CAP_MINERU_TEST_SCAN');
        $this->assertIsString($pdf);
        $this->assertFileExists($pdf);
        $this->post('/bibliotheque/documents', ['file' => new UploadedFile($pdf, 'recette-scannée.pdf', 'application/pdf', null, true)])
            ->assertSessionHasNoErrors();
        $document = DB::table('knowledge_documents')->sole();
        $this->assertSame('mineru', $document->origin, 'Un repli pdftotext ne valide pas cette recette.');
        foreach (['\\frac', '\\sqrt', '\\sum'] as $formula) {
            $this->assertStringContainsString($formula, $document->markdown);
        }
        $this->assertMatchesRegularExpression('/(<table|\|.*Carr)/iu', $document->markdown);
        $this->assertGreaterThan(0, $document->chunk_count);
        $this->postJson('/bibliotheque/questions', ['question' => 'dérivée du produit de deux fonctions'])
            ->assertOk()->assertJsonPath('message.sources.0.document_id', $document->id);
        $this->post('/atelier/import', ['document' => $document->id])->assertRedirect();
        $project = DB::table('latex_projects')->sole();
        $source = DB::table('latex_versions')->where('project_id', $project->id)->value('source');
        $response = $this->postJson('/atelier/'.$project->id.'/compiler', ['source' => $source])
            ->assertOk()->assertJsonPath('status', 'reussi');
        $this->get($response->json('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Http::assertNothingSent();
    }

    public function test_the_original_module_keeps_its_title_and_pedagogical_table(): void
    {
        $pdf = getenv('CAP_MINERU_TEST_ORIGINAL');
        $this->assertIsString($pdf);
        $this->assertFileExists($pdf);
        $this->post('/bibliotheque/documents', ['file' => new UploadedFile($pdf, 'module-original.pdf', 'application/pdf', null, true)])
            ->assertSessionHasNoErrors();
        $document = DB::table('knowledge_documents')->sole();
        $this->assertSame('mineru', $document->origin);
        $this->assertStringContainsString('Rendre la pensée visible', $document->markdown);
        $this->assertStringContainsString('Métacognition', $document->markdown);
        $this->assertMatchesRegularExpression('/(<table|\|.*Compr)/iu', $document->markdown);
        Http::assertNothingSent();
    }
}
