<?php

namespace Tests\Feature;

use App\Models\AssistantThread;
use App\Models\User;
use App\Services\Knowledge\Chunker;
use App\Services\Knowledge\LatexConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KnowledgeTest extends TestCase
{
    use RefreshDatabase;

    private const COURSE = <<<'MD'
# Dérivation

## Dérivée d'un produit

Pour deux fonctions dérivables u et v, la dérivée du produit est donnée par la formule suivante.

$$
(uv)' = u'v + uv'
$$

## Équation de la tangente

La tangente à la courbe au point d'abscisse a a pour équation $y = f'(a)(x-a) + f(a)$.

## Suites géométriques

Une suite géométrique de raison q vérifie $u_{n+1} = q u_n$ pour tout entier n.
MD;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['knowledge.embedding_driver' => 'none', 'knowledge.answer_driver' => 'extractive']);
    }

    private function course(User $user): int
    {
        $this->actingAs($user)->post('/bibliotheque/documents', [
            'file' => UploadedFile::fake()->createWithContent('analyse.md', self::COURSE),
        ])->assertSessionHasNoErrors();

        return (int) DB::table('knowledge_documents')->where('user_id', $user->id)->value('id');
    }

    public function test_chunker_keeps_sections_and_never_splits_equations(): void
    {
        $chunks = (new Chunker)->split(self::COURSE, 120);
        $this->assertCount(3, $chunks);
        $this->assertSame('Dérivation › Dérivée d\'un produit', $chunks[0]['heading']);
        $this->assertStringContainsString("$$\n(uv)' = u'v + uv'\n$$", $chunks[0]['content']);
        $this->assertStringContainsString('u_{n+1}', $chunks[2]['content']);
    }

    public function test_markdown_is_converted_to_compilable_latex(): void
    {
        $converter = new LatexConverter;
        $latex = $converter->toLatex("## Produit\n\nLe **taux** vaut 50 % & plus : \$a_n^2\$.\n\n$$\n\\frac{1}{2}\n$$\n\n- un\n- deux\n\n| x | f(x) |\n|---|---|\n| 1 | 2 |");
        $this->assertStringContainsString('\\section*{Produit}', $latex);
        $this->assertStringContainsString('\\textbf{taux} vaut 50 \\% \\& plus : $a_n^2$.', $latex);
        $this->assertStringContainsString("\\[\n\\frac{1}{2}\n\\]", $latex);
        $this->assertStringContainsString("\\begin{itemize}\n  \\item un\n  \\item deux\n\\end{itemize}", $latex);
        $this->assertStringContainsString('\\begin{tabular}{ll}', $latex);
        $this->assertStringContainsString('\\begin{document}', $converter->document('Titre & co', $latex));
    }

    public function test_upload_indexes_passages_privately(): void
    {
        $user = User::factory()->create();
        $id = $this->course($user);
        $this->assertSame(3, DB::table('knowledge_chunks')->where('document_id', $id)->count());

        $this->actingAs($user)->get('/bibliotheque')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('bibliotheque')->has('documents', 1)->where('documents.0.chunk_count', 3));

        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/bibliotheque/documents/'.$id)->assertNotFound();
        $this->actingAs($other)->delete('/bibliotheque/documents/'.$id);
        $this->assertDatabaseHas('knowledge_documents', ['id' => $id]);
        $this->actingAs($other)->postJson('/bibliotheque/questions', ['question' => 'dérivée du produit'])
            ->assertOk()->assertJsonPath('message.sources', []);
    }

    public function test_question_returns_cited_passages_from_the_right_section(): void
    {
        $user = User::factory()->create();
        $this->course($user);
        $response = $this->actingAs($user)->postJson('/bibliotheque/questions', ['question' => 'Quelle est l’équation de la tangente ?'])->assertOk();

        $this->assertSame('Dérivation › Équation de la tangente', $response->json('message.sources.0.heading'));
        $this->assertStringContainsString('[1]', $response->json('message.text'));
        $this->assertSame('extractive', $response->json('message.mode'));
        $thread = AssistantThread::where('user_id', $user->id)->sole();
        $this->assertCount(2, $thread->messages);
        $this->assertStringNotContainsString('tangente', (string) DB::table('assistant_threads')->value('messages'));
    }

    public function test_unrelated_question_says_nothing_was_found(): void
    {
        $user = User::factory()->create();
        $this->course($user);
        $this->actingAs($user)->postJson('/bibliotheque/questions', ['question' => 'photosynthèse chlorophylle'])
            ->assertOk()->assertJsonPath('message.sources', [])
            ->assertJsonPath('message.text', fn ($text) => str_contains($text, 'aucun passage'));
    }

    public function test_local_answers_keep_only_citations_of_supplied_passages(): void
    {
        config(['knowledge.answer_driver' => 'local', 'simulation.engine_token' => str_repeat('k', 40)]);
        Http::fake(['127.0.0.1:8765/rag' => Http::response([
            'answer' => 'La dérivée du produit vaut u\'v + uv\' [1], comme le prouve [9].',
            'citations' => [1, 9],
            'latex' => null,
        ])]);
        $user = User::factory()->create();
        $this->course($user);

        $response = $this->actingAs($user)->postJson('/bibliotheque/questions', ['question' => 'dérivée du produit'])->assertOk();
        $this->assertSame('local', $response->json('message.mode'));
        $this->assertStringNotContainsString('[9]', $response->json('message.text'));
        $this->assertSame([1], array_column($response->json('message.sources'), 'n'));
        Http::assertSent(fn (Request $request) => $request['sources'][0]['n'] === 1 && $request['mode'] === 'library');
    }

    public function test_engine_failure_falls_back_to_passages(): void
    {
        config(['knowledge.answer_driver' => 'local', 'simulation.engine_token' => str_repeat('k', 40)]);
        Http::fake(['127.0.0.1:8765/rag' => Http::response([], 502)]);
        $user = User::factory()->create();
        $this->course($user);
        $this->actingAs($user)->postJson('/bibliotheque/questions', ['question' => 'suite géométrique raison'])
            ->assertOk()->assertJsonPath('message.mode', 'extractive')
            ->assertJsonPath('message.sources.0.heading', 'Dérivation › Suites géométriques');
    }

    public function test_library_document_becomes_a_latex_project(): void
    {
        $user = User::factory()->create();
        $id = $this->course($user);
        $this->actingAs($user)->post('/atelier/import', ['document' => $id])->assertRedirect();
        $source = DB::table('latex_versions')->value('source');
        $this->assertStringContainsString('\\section*{Dérivée d\'un produit}', $source);
        $this->assertStringContainsString("(uv)' = u'v + uv'", $source);

        $other = User::factory()->create();
        $this->actingAs($other)->post('/atelier/import', ['document' => $id])->assertNotFound();
    }

    public function test_workshop_agent_proposes_latex_and_reads_compile_errors(): void
    {
        $user = User::factory()->create();
        $this->course($user);
        $this->actingAs($user)->post('/atelier', ['title' => 'Fiche dérivation', 'template' => 'fiche']);
        $project = (int) DB::table('latex_projects')->value('id');

        $this->actingAs($user)->postJson('/atelier/'.$project.'/agent', ['question' => 'Insère la dérivée du produit', 'source' => '\\documentclass{article}'])
            ->assertOk()->assertJsonPath('message.latex', fn ($latex) => str_contains($latex, "(uv)' = u'v + uv'"));

        $log = "./main.tex:7: Undefined control sequence.\nl.7 \\fracc\n";
        $this->actingAs($user)->postJson('/atelier/'.$project.'/agent', ['question' => 'Pourquoi ça ne compile pas ?', 'log' => $log])
            ->assertOk()->assertJsonPath('message.errors.0.line', 7)
            ->assertJsonPath('message.text', fn ($text) => str_contains($text, 'Commande inconnue'));

        $this->actingAs(User::factory()->create())->postJson('/atelier/'.$project.'/agent', ['question' => 'test'])->assertNotFound();
    }

    public function test_generic_workshop_request_uses_the_current_unsaved_sheet(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/atelier', ['title' => 'Miroir', 'template' => 'fiche']);
        $project = DB::table('latex_projects')->value('id');
        $this->postJson('/atelier/'.$project.'/agent', [
            'question' => 'Propose trois exercices gradués',
            'source' => '\\begin{document}Observer sa pratique sans se juger.\\end{document}',
        ])->assertOk()->assertJsonPath('message.sources.0.title', 'Fiche ouverte — Miroir')
            ->assertJsonPath('message.sources.0.document_id', null)
            ->assertJsonPath('message.sources.0.excerpt', 'Observer sa pratique sans se juger.')
            ->assertJsonPath('message.mode', 'extractive');
    }

    public function test_unverified_teacher_cannot_use_the_library(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/bibliotheque')->assertRedirect('/email/verify');
    }

    public function test_tex_import_preserves_preamble_macros_and_body(): void
    {
        $source = '\\documentclass{article}\\newcommand{\\R}{\\mathbb{R}}'
            .'\\usepackage{amssymb}\\begin{document}\\section{Ensembles}Dans $\\R$, \\textbf{bonjour}.\\end{document}';
        $this->actingAs(User::factory()->create())->post('/bibliotheque/documents', [
            'file' => UploadedFile::fake()->createWithContent('ensembles.tex', $source),
        ])->assertSessionHasNoErrors();
        $document = DB::table('knowledge_documents')->sole();
        $this->assertSame($source, $document->latex_source);
        $this->post('/atelier/import', ['document' => $document->id])->assertRedirect();
        $this->assertSame($source, DB::table('latex_versions')->sole()->source);
    }

    public function test_long_converted_document_is_refused_without_creating_a_truncated_project(): void
    {
        $this->actingAs(User::factory()->create());
        $id = DB::table('knowledge_documents')->insertGetId([
            'user_id' => auth()->id(), 'title' => 'Long cours', 'origin' => 'markdown',
            'markdown' => str_repeat('Texte de cours. ', 14000),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post('/atelier/import', ['document' => $id])->assertSessionHasErrors('document');
        $this->assertDatabaseCount('latex_projects', 0);
    }

    public function test_mineru_archive_preserves_equations_and_tables_in_the_workshop(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'mineru-');
        try {
            $archive = new \ZipArchive;
            $archive->open($path, \ZipArchive::OVERWRITE);
            $archive->addFromString('cours/auto/cours.md', self::COURSE."\n\n<table><tr><th>x</th><th>Image</th></tr><tr><td>1</td><td>2</td></tr></table>");
            $archive->addFromString('readme.md', 'Extraction');
            $archive->close();
            $this->actingAs(User::factory()->create())->post('/bibliotheque/documents', [
                'file' => new UploadedFile($path, 'mineru.zip', 'application/zip', null, true),
            ])->assertSessionHasNoErrors();
            $document = DB::table('knowledge_documents')->sole();
            $this->assertSame('mineru', $document->origin);
            $this->post('/atelier/import', ['document' => $document->id])->assertRedirect();
            $source = DB::table('latex_versions')->sole()->source;
            $this->assertStringContainsString("(uv)' = u'v + uv'", $source);
            $this->assertStringContainsString('\\begin{tabular}{ll}', $source);
            $this->assertStringContainsString('1 & 2', $source);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
}
