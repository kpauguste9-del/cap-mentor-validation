<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class MineruImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['knowledge.mineru_binary' => '/usr/bin/true', 'knowledge.mineru_cli' => 'kit',
            'knowledge.mineru_tier' => 'basic', 'knowledge.embedding_driver' => 'none']);
        $this->actingAs(User::factory()->create());
    }

    public function test_mineru_kit_is_invoked_locally_and_preserves_formulas_and_tables(): void
    {
        $work = null;
        Process::fake(function (PendingProcess $process) use (&$work) {
            $command = $process->command;
            $this->assertSame('parse', $command[1]);
            $this->assertSame(['--tier', 'basic'], array_slice($command, -2));
            $this->assertSame('local', $process->environment['MINERU_MODEL_SOURCE']);
            $this->assertSame('cpu', $process->environment['MINERU_MODEL_ONNX_DEVICE']);
            $this->assertSame('1', $process->environment['MINERU_TELEMETRY_DISABLED']);
            $this->assertNotContains('--remote', $command);
            $work = dirname(dirname($command[4]));
            File::put($command[4], "# Produit\n\n$$\n(uv)' = u'v + uv'\n$$\n\n<table><tr><td>x</td><td>f(x)</td></tr></table>");

            return Process::result();
        });
        $this->post('/bibliotheque/documents', ['file' => UploadedFile::fake()->createWithContent('cours.pdf', '%PDF-1.4 fixture')])
            ->assertSessionHasNoErrors();
        $document = DB::table('knowledge_documents')->sole();
        $this->assertSame('mineru', $document->origin);
        $this->assertStringContainsString("(uv)' = u'v + uv'", $document->markdown);
        $this->assertStringContainsString('<table>', $document->markdown);
        $this->assertDirectoryDoesNotExist($work);
        Http::assertNothingSent();
    }

    public function test_a_failed_or_empty_mineru_output_falls_back_with_a_visible_notice(): void
    {
        Process::fake(fn (PendingProcess $process) => $process->command[0] === '/usr/bin/true'
            ? Process::result(exitCode: 1)
            : Process::result(output: 'Texte de secours du PDF.'));
        $this->post('/bibliotheque/documents', ['file' => UploadedFile::fake()->createWithContent('cours.pdf', '%PDF-1.4 fixture')])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($status) => str_contains($status, 'sans MinerU'));
        $this->assertSame('pdf', DB::table('knowledge_documents')->sole()->origin);
    }
}
