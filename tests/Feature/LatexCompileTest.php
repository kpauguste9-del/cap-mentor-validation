<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Knowledge\LatexConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Compile réellement dans bubblewrap quand l'hôte le permet (bwrap et latexmk
 * présents). Sinon, les tests sont marqués comme ignorés et non réussis.
 */
class LatexCompileTest extends TestCase
{
    use RefreshDatabase;

    private int $project;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_executable('/usr/bin/bwrap') || ! is_executable('/usr/bin/latexmk')) {
            $this->markTestSkipped('bubblewrap ou latexmk absent.');
        }
        Storage::fake('local');
        config(['latex.enabled' => true, 'latex.timeout' => 40]);
        $this->user = User::factory()->create();
        $this->actingAs($this->user)->post('/atelier', ['title' => 'Fiche', 'template' => 'fiche']);
        $this->project = (int) DB::table('latex_projects')->value('id');
    }

    public function test_valid_source_produces_a_private_pdf(): void
    {
        $source = "\\documentclass{article}\\usepackage{amsmath}\\begin{document}\\[ (uv)' = u'v + uv' \\]\\end{document}";
        $response = $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])
            ->assertOk()->assertJsonPath('status', 'reussi');

        $this->actingAs($this->user)->get($response->json('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->create())->get($response->json('pdf'))->assertNotFound();
    }

    public function test_profcollege_integer_representation_uses_lualatex(): void
    {
        config(['latex.engine' => 'pdf']);
        $source = <<<'TEX'
\documentclass{article}
\usepackage{ProfCollege}
\begin{document}
\RepresenterEntier{2517}
\ifdefined\directlua\typeout{CAP-LUALATEX-OK}\fi
\end{document}
TEX;
        $response = $this->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])
            ->assertOk();
        $this->assertSame('reussi', $response->json('status'), $response->json('log'));
        $this->assertStringContainsString('CAP-LUALATEX-OK', $response->json('log'));
        $this->assertStringNotContainsString('The MetaPost file you requested does not exist', $response->json('log'));
        $this->get($response->json('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_pdf_is_marked_outdated_when_the_editor_source_differs(): void
    {
        $source = DB::table('latex_versions')->where('project_id', $this->project)->value('source');
        $url = '/atelier/'.$this->project;
        $this->postJson($url.'/compiler', ['source' => $source])->assertJsonPath('status', 'reussi');
        $this->get($url)->assertInertia(fn ($page) => $page->where('pdf.current', true));
        $this->put($url, ['title' => 'Fiche', 'revision' => 1, 'source' => $source."\n% Modification"])->assertRedirect();
        $this->get($url)->assertInertia(fn ($page) => $page->where('pdf.current', false));
    }

    public function test_mineru_math_and_html_table_convert_to_a_real_pdf(): void
    {
        $converter = new LatexConverter;
        $source = $converter->document('Extraction MinerU', $converter->toLatex(
            "## Produit\n\n$$\n(uv)' = u'v + uv'\n$$\n\n<table><tr><th>x</th><th>f(x)</th></tr><tr><td>1</td><td>2</td></tr></table>"
        ));
        $this->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])
            ->assertOk()->assertJsonPath('status', 'reussi');
    }

    public function test_errors_are_explained_with_their_line(): void
    {
        $source = "\\documentclass{article}\n\\begin{document}\nBonjour\n\\fracc{1}{2}\n\\end{document}";
        $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])
            ->assertOk()->assertJsonPath('status', 'echec')
            ->assertJsonPath('errors.0.line', 4)
            ->assertJsonPath('errors.0.hint', fn ($hint) => str_contains($hint, 'Commande inconnue'))
            ->assertJsonPath('pdf', null);
    }

    public function test_sandbox_blocks_shell_escape_and_private_files(): void
    {
        $secret = base_path('composer.json');
        $source = "\\documentclass{article}\\begin{document}\n\\immediate\\write18{touch /work/pwned}\n"
            ."\\IfFileExists{{$secret}}{\\typeout{SECRET-FOUND}}{\\typeout{SECRET-ABSENT}}\nTexte.\n\\end{document}";
        $response = $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])->assertOk();

        $this->assertSame('reussi', $response->json('status'));
        $this->assertMatchesRegularExpression('/runsystem\(touch \S*pwned\)\.+\s*disabled/', $response->json('log'));
        $this->assertStringContainsString('SECRET-ABSENT', $response->json('log'));
        $this->assertStringNotContainsString('SECRET-FOUND', $response->json('log'));
    }

    public function test_lualatex_keeps_shell_commands_and_private_files_blocked(): void
    {
        config(['latex.engine' => 'lualatex']);
        $secret = base_path('composer.json');
        $source = "\\documentclass{article}\\begin{document}\n"
            ."\\directlua{local f = io.open([[$secret]], 'r'); texio.write_nl('log', f and 'PRIVATE-FOUND' or 'PRIVATE-ABSENT'); if f then f:close() end; os.execute('touch /work/pwned')}\n"
            .'\\IfFileExists{/work/pwned}{\\typeout{SHELL-RAN}}{\\typeout{SHELL-BLOCKED}}'
            .'Texte.\\end{document}';
        $response = $this->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source])->assertOk();
        $this->assertSame('reussi', $response->json('status'), $response->json('log'));
        $this->assertStringContainsString('PRIVATE-ABSENT', $response->json('log'));
        $this->assertStringContainsString('SHELL-BLOCKED', $response->json('log'));
        $this->assertStringNotContainsString('PRIVATE-FOUND', $response->json('log'));
        $this->assertStringNotContainsString('SHELL-RAN', $response->json('log'));
    }

    public function test_old_builds_are_pruned(): void
    {
        config(['latex.builds_kept' => 1]);
        $source = '\\documentclass{article}\\begin{document}A\\end{document}';
        $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source]);
        $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => $source]);
        $this->assertSame(1, DB::table('latex_builds')->count());
        $this->assertCount(1, Storage::disk('local')->allFiles('latex-pdf'));
    }

    public function test_disabled_compiler_answers_503(): void
    {
        config(['latex.enabled' => false]);
        $this->actingAs($this->user)->postJson('/atelier/'.$this->project.'/compiler', ['source' => 'x'])->assertStatus(503);
    }
}
