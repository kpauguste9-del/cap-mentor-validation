<?php

namespace App\Services\Latex;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Compile une révision de fiche dans un bac à sable bubblewrap.
 *
 * Le processus voit /usr et /etc en lecture seule, un /tmp vide et le seul
 * dossier de travail. Il n'a ni réseau, ni accès au dossier personnel, ni
 * variable d'environnement de l'application. \write18 est désactivé.
 */
class Compiler
{
    /** @return array{id: int, status: string, errors: list<array{line: int|null, message: string, hint: string}>, log: string, duration_ms: int} */
    public function compile(int $projectId, int $revision, string $source): array
    {
        abort_unless(config('latex.enabled'), 503, 'La compilation est désactivée sur ce serveur.');
        abort_unless(is_executable((string) config('latex.bwrap')), 503, 'Le bac à sable de compilation n’est pas installé.');

        $work = storage_path('app/private/latex-builds/'.Str::uuid());
        File::ensureDirectoryExists($work, 0700);
        File::put($work.'/main.tex', $source);

        $started = hrtime(true);
        $stored = null;
        try {
            $result = Process::path($work)
                ->timeout((int) config('latex.timeout') + 5)
                ->env(['PATH' => '/usr/bin:/bin'])
                ->run($this->command($work, $source));
            $log = File::exists($work.'/main.log') ? (string) File::get($work.'/main.log') : $result->errorOutput();
            $pdf = $work.'/main.pdf';
            $ok = $result->successful() && File::exists($pdf) && File::size($pdf) <= config('latex.max_pdf_kb') * 1024;
            $status = $ok ? 'reussi' : (in_array($result->exitCode(), [124, 137, 152], true) ? 'delai' : 'echec');
            if ($ok) {
                $stored = 'latex-pdf/'.$projectId.'/'.Str::uuid().'.pdf';
                Storage::disk('local')->put($stored, File::get($pdf));
            }
        } catch (ProcessTimedOutException) {
            $log = File::exists($work.'/main.log') ? (string) File::get($work.'/main.log') : '';
            $ok = false;
            $status = 'delai';
        } finally {
            File::deleteDirectory($work);
        }
        $duration = (int) ((hrtime(true) - $started) / 1_000_000);

        $log = $this->trimLog($log);
        $id = DB::table('latex_builds')->insertGetId([
            'project_id' => $projectId,
            'revision' => $revision,
            'source_hash' => hash('sha256', $source),
            'status' => $status,
            'log' => $log,
            'pdf_path' => $stored,
            'duration_ms' => $duration,
            'created_at' => now(),
        ]);
        $this->prune($projectId);

        return [
            'id' => $id,
            'status' => $status,
            'errors' => $status === 'delai'
                ? [['line' => null, 'message' => 'Délai dépassé', 'hint' => 'La compilation a dépassé '.config('latex.timeout').' s. Cherchez une boucle (\\loop, \\foreach) ou une figure très lourde.']]
                : ($ok ? [] : LogReader::errors($log)),
            'log' => $log,
            'duration_ms' => $duration,
        ];
    }

    /** @return list<string> */
    private function command(string $work, string $source): array
    {
        // ProfCollege utilise MetaPost en processus sous pdfLaTeX, mais MPLib
        // intégré sous LuaLaTeX. Garder le shell fermé et choisir ce dernier.
        $profCollege = preg_match('/\\\\(?:usepackage|RequirePackage)\s*(?:\[[^\]]*\]\s*)?\{[^}]*\bProfCollege\b[^}]*\}/i', $source);
        $engine = match ($profCollege ? 'lualatex' : config('latex.engine')) {
            'lualatex' => '-lualatex',
            'xelatex' => '-xelatex',
            default => '-pdf',
        };
        $limit = sprintf('ulimit -v %d; ulimit -f %d; ulimit -t %d; exec "$@"', (int) config('latex.memory_kb'), 65536, (int) config('latex.timeout'));
        $fontCache = (string) config('latex.font_cache');
        $fonts = $engine === '-lualatex' && is_dir($fontCache)
            ? ['--setenv', 'TEXMFCACHE', 'font-cache']
            : [];
        if ($fonts !== []) {
            // LuaOTFLoad cherche son index dans le cache inscriptible. Chaque
            // compilation en reçoit une copie privée, détruite avec son travail.
            File::copyDirectory($fontCache, $work.'/font-cache');
        }

        return [
            '/usr/bin/timeout', '--kill-after=3', (string) config('latex.timeout'),
            (string) config('latex.bwrap'),
            '--ro-bind', '/usr', '/usr',
            '--symlink', 'usr/bin', '/bin',
            '--symlink', 'usr/lib', '/lib',
            '--symlink', 'usr/lib64', '/lib64',
            '--ro-bind', '/etc', '/etc',
            '--ro-bind-try', '/var/lib/texmf', '/var/lib/texmf',
            '--proc', '/proc',
            '--dev', '/dev',
            '--tmpfs', '/tmp',
            '--bind', $work, '/work',
            '--chdir', '/work',
            '--unshare-all',
            '--die-with-parent',
            '--new-session',
            '--clearenv',
            '--setenv', 'PATH', '/usr/bin',
            '--setenv', 'HOME', '/tmp',
            '--setenv', 'TEXMFVAR', '/tmp/texmf-var',
            ...$fonts,
            '--setenv', 'openout_any', 'p',
            // LuaOTFLoad et MPLib lisent les données TeX installées par chemin
            // absolu. Le bac à sable borne les fichiers visibles ; « r »
            // autorise ces lectures tout en interdisant les fichiers cachés.
            '--setenv', 'openin_any', $engine === '-lualatex' ? 'r' : 'p',
            '/bin/sh', '-c', $limit, 'sandbox',
            (string) config('latex.latexmk'), $engine, '-no-shell-escape', '-interaction=nonstopmode',
            '-halt-on-error', '-file-line-error', 'main.tex',
        ];
    }

    private function trimLog(string $log): string
    {
        $log = mb_convert_encoding($log, 'UTF-8', 'UTF-8');
        // Les chemins du bac à sable ne disent rien d'utile au professeur.
        $log = str_replace('/work/', '', $log);

        return mb_strlen($log) > 20000 ? mb_substr($log, -20000) : $log;
    }

    private function prune(int $projectId): void
    {
        $old = DB::table('latex_builds')->where('project_id', $projectId)
            ->orderByDesc('id')->skip((int) config('latex.builds_kept'))->take(100)->get(['id', 'pdf_path']);
        foreach ($old as $build) {
            if ($build->pdf_path) {
                Storage::disk('local')->delete($build->pdf_path);
            }
        }
        DB::table('latex_builds')->whereIn('id', $old->pluck('id'))->delete();
    }
}
