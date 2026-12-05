<?php

namespace App\Services\Knowledge;

/**
 * Passage entre le Markdown extrait (MinerU, notes) et le LaTeX de l'atelier.
 * Les mathématiques sont recopiées sans modification ; seul le texte courant
 * est échappé. Les images ne sont pas importées : un commentaire les signale.
 */
final class LatexConverter
{
    public function document(string $title, string $body): string
    {
        $title = $this->escape($title);

        return <<<TEX
\\documentclass[11pt,a4paper]{article}
\\usepackage[T1]{fontenc}
\\usepackage[utf8]{inputenc}
\\usepackage[french]{babel}
\\usepackage{lmodern}
\\usepackage[margin=2.2cm]{geometry}
\\usepackage{amsmath,amssymb}
\\usepackage{booktabs}
\\usepackage{enumitem}
\\usepackage{graphicx}

\\title{{$title}}
\\date{}

\\begin{document}
\\maketitle

{$body}
\\end{document}

TEX;
    }

    public function toLatex(string $markdown): string
    {
        $out = [];
        $list = null;
        $lines = preg_split('/\R/', $markdown) ?: [];
        $count = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $line = rtrim($lines[$i]);
            $trim = ltrim($line);

            // Blocs recopiés tels quels : maths display, environnements LaTeX.
            if (preg_match('/^(\$\$|\\\\\[|\\\\begin\{([a-zA-Z*]+)\})/', $trim, $m)) {
                $this->closeList($out, $list);
                $end = $m[1] === '$$' ? '$$' : ($m[1] === '\\[' ? '\\]' : '\\end{'.($m[2] ?? '').'}');
                $block = [$trim];
                $closed = str_contains($m[1] === '$$' ? substr($trim, 2) : $trim, $end);
                while (! $closed && $i + 1 < $count) {
                    $block[] = $next = rtrim($lines[++$i]);
                    $closed = str_contains($next, $end);
                }
                $text = implode("\n", $block);
                if ($m[1] === '$$') {
                    $inner = trim(substr(trim($text), 2, -2));
                    $text = "\\[\n".$inner."\n\\]";
                }
                $out[] = $text;

                continue;
            }

            if (str_starts_with($trim, '<table')) {
                $this->closeList($out, $list);
                $html = $trim;
                while (! str_contains($html, '</table>') && $i + 1 < $count) {
                    $html .= ' '.trim($lines[++$i]);
                }
                $out[] = $this->htmlTable($html);

                continue;
            }

            if (str_starts_with($trim, '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|?\s*:?-{2,}/', $lines[$i + 1])) {
                $this->closeList($out, $list);
                $rows = [$trim];
                $i++;
                while ($i + 1 < $count && str_starts_with(ltrim($lines[$i + 1]), '|')) {
                    $rows[] = trim($lines[++$i]);
                }
                $out[] = $this->table(array_map(fn ($r) => array_map('trim', explode('|', trim($r, '| '))), $rows));

                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+)$/', $trim, $m)) {
                $this->closeList($out, $list);
                $command = ['section', 'section', 'subsection', 'subsubsection'][strlen($m[1]) - 1];
                $out[] = '\\'.$command.'*{'.$this->inline(trim($m[2], ' #')).'}';

                continue;
            }

            if (preg_match('/^!\[[^\]]*\]\(([^)]*)\)/', $trim, $m)) {
                $this->closeList($out, $list);
                $out[] = '% Image non importée : '.str_replace(["\n", '%'], ' ', $m[1]);

                continue;
            }

            if (preg_match('/^([-*+]|\d+[.)])\s+(.*)$/', $trim, $m)) {
                $kind = ctype_digit($m[1][0]) ? 'enumerate' : 'itemize';
                if ($list !== $kind) {
                    $this->closeList($out, $list);
                    $out[] = '\\begin{'.$kind.'}';
                    $list = $kind;
                }
                $out[] = '  \\item '.$this->inline($m[2]);

                continue;
            }

            if ($trim === '') {
                $this->closeList($out, $list);
                $out[] = '';

                continue;
            }

            if ($list && preg_match('/^\s{2,}\S/', $line)) {
                $out[count($out) - 1] .= ' '.$this->inline($trim);

                continue;
            }
            $this->closeList($out, $list);
            $out[] = $this->inline($trim);
        }
        $this->closeList($out, $list);

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)) ?? '')."\n";
    }

    /**
     * @param  list<string>  $out
     *
     * @param-out null  $list
     */
    private function closeList(array &$out, ?string &$list): void
    {
        if ($list !== null) {
            $out[] = '\\end{'.$list.'}';
            $list = null;
        }
    }

    public function toMarkdown(string $latex): string
    {
        if (preg_match('/\\\\begin\{document\}(.*)\\\\end\{document\}/s', $latex, $m)) {
            $latex = $m[1];
        }
        $latex = preg_replace('/(?<!\\\\)%.*$/m', '', $latex) ?? $latex;
        $latex = preg_replace_callback(
            '/\\\\(section|subsection|subsubsection|chapter)\*?\{([^{}]*)\}/',
            fn ($m) => "\n".['chapter' => '#', 'section' => '##', 'subsection' => '###', 'subsubsection' => '####'][$m[1]].' '.$m[2]."\n",
            $latex,
        ) ?? $latex;
        $latex = str_replace(['\\maketitle', '\\tableofcontents'], '', $latex);

        return trim(preg_replace("/\n{3,}/", "\n\n", $latex) ?? $latex);
    }

    /** Échappe le texte courant et convertit le gras, l'italique et le code, sans toucher aux maths. */
    public function inline(string $text): string
    {
        $parts = preg_split('/(\$[^$]+\$|\\\\\(.+?\\\\\))/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $result = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $result .= $part;

                continue;
            }
            $part = $this->escape($part);
            $part = preg_replace('/\*\*(.+?)\*\*/', '\\textbf{$1}', $part) ?? $part;
            $part = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '\\emph{$1}', $part) ?? $part;
            $part = preg_replace('/`([^`]+)`/', '\\texttt{$1}', $part) ?? $part;
            $result .= $part;
        }

        return $result;
    }

    public function escape(string $text): string
    {
        return strtr($text, [
            '\\' => '\\textbackslash{}', '{' => '\\{', '}' => '\\}', '&' => '\\&', '%' => '\\%',
            '#' => '\\#', '_' => '\\_', '~' => '\\textasciitilde{}', '^' => '\\textasciicircum{}', '$' => '\\$',
        ]);
    }

    /** @param list<list<string>> $rows */
    private function table(array $rows): string
    {
        if ($rows === []) {
            return '';
        }
        $columns = max(array_map('count', $rows));
        $lines = ['\\begin{center}', '\\begin{tabular}{'.str_repeat('l', $columns).'}', '\\toprule'];
        foreach ($rows as $index => $cells) {
            $cells = array_pad(array_map(fn ($c) => $this->inline($c), $cells), $columns, '');
            $lines[] = implode(' & ', $cells).' \\\\';
            if ($index === 0) {
                $lines[] = '\\midrule';
            }
        }
        array_push($lines, '\\bottomrule', '\\end{tabular}', '\\end{center}');

        return implode("\n", $lines);
    }

    private function htmlTable(string $html): string
    {
        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $html, $rows);
        $data = [];
        foreach ($rows[1] as $row) {
            preg_match_all('/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $row, $cells);
            $data[] = array_map(fn ($c) => trim(html_entity_decode(strip_tags($c))), $cells[1]);
        }

        return $data ? $this->table($data) : '% Tableau non reconnu';
    }
}
