<?php

namespace App\Services\Knowledge;

/**
 * Découpe un document Markdown (sortie MinerU, notes, ou LaTeX ramené en
 * Markdown) en passages cohérents : une section, une idée. Les titres bornent
 * les passages et sont gardés comme contexte. Les blocs mathématiques, les
 * environnements LaTeX et les tableaux ne sont jamais coupés.
 */
final class Chunker
{
    /** @return list<array{heading: string|null, content: string}> */
    public function split(string $markdown, ?int $limit = null): array
    {
        $limit ??= (int) config('knowledge.chunk_chars');
        $chunks = [];
        $path = [];
        $buffer = '';

        $flush = function (array $path) use (&$chunks, &$buffer) {
            $text = trim($buffer);
            if ($text !== '') {
                $chunks[] = ['heading' => $path !== [] ? mb_substr(implode(' › ', $path), 0, 240) : null, 'content' => $text];
            }
            $buffer = '';
        };

        foreach ($this->blocks($markdown) as $block) {
            if (preg_match('/^(#{1,4})\s+(.+)$/', $block, $m)) {
                $flush($path);
                $level = strlen($m[1]);
                $path = array_slice($path, 0, $level - 1);
                $path[] = trim($m[2], " #\t");

                continue;
            }
            if ($buffer !== '' && mb_strlen($buffer) + mb_strlen($block) > $limit) {
                $flush($path);
            }
            // Un paragraphe isolé trop long est coupé entre deux phrases.
            foreach ($this->sentences($block, $limit) as $piece) {
                if ($buffer !== '' && mb_strlen($buffer) + mb_strlen($piece) > $limit) {
                    $flush($path);
                }
                $buffer .= ($buffer === '' ? '' : "\n\n").$piece;
            }
        }
        $flush($path);

        return $chunks;
    }

    /** @return list<string> */
    private function blocks(string $markdown): array
    {
        $lines = preg_split('/\R/', str_replace("\t", '    ', $markdown)) ?: [];
        $blocks = [];
        $current = [];
        $closing = null;

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($closing !== null) {
                $current[] = $line;
                if (str_contains($trim, $closing) && ! ($closing === '$$' && $trim === '$$' && count($current) === 1)) {
                    $blocks[] = implode("\n", $current);
                    $current = [];
                    $closing = null;
                }

                continue;
            }
            if (preg_match('/^(\$\$|\\\\\[|\\\\begin\{([a-zA-Z*]+)\}|<table|```)/', $trim, $m)) {
                $closing = match (true) {
                    $m[1] === '$$' => '$$',
                    $m[1] === '\\[' => '\\]',
                    str_starts_with($m[1], '<table') => '</table>',
                    $m[1] === '```' => '```',
                    default => '\\end{'.($m[2] ?? '').'}',
                };
                $rest = $m[1] === '$$' ? substr($trim, 2) : ($m[1] === '```' ? substr($trim, 3) : $trim);
                if ($current) {
                    $blocks[] = implode("\n", $current);
                    $current = [];
                }
                $current[] = $line;
                $closes = $m[1] === '$$' || $m[1] === '```' ? str_contains($rest, $closing) : str_contains($trim, $closing);
                if ($closes) {
                    $blocks[] = implode("\n", $current);
                    $current = [];
                    $closing = null;
                }

                continue;
            }
            if ($trim === '') {
                if ($current) {
                    $blocks[] = implode("\n", $current);
                    $current = [];
                }

                continue;
            }
            if (preg_match('/^#{1,4}\s/', $trim)) {
                if ($current) {
                    $blocks[] = implode("\n", $current);
                    $current = [];
                }
                $blocks[] = $trim;

                continue;
            }
            $current[] = $line;
        }
        if ($current) {
            $blocks[] = implode("\n", $current);
        }

        return array_values(array_filter(array_map('rtrim', $blocks), fn ($b) => trim($b) !== ''));
    }

    /** @return list<string> */
    private function sentences(string $block, int $limit): array
    {
        if (mb_strlen($block) <= $limit || preg_match('/^(\$\$|\\\\\[|\\\\begin|<table|```|\|)/', ltrim($block))) {
            return [$block];
        }
        $parts = preg_split('/(?<=[.!?…])\s+(?=[A-ZÀ-ÖØ-Þ0-9«(])/u', $block) ?: [$block];
        $pieces = [];
        $current = '';
        foreach ($parts as $part) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($part) + 1 > $limit) {
                $pieces[] = $current;
                $current = '';
            }
            $current .= ($current === '' ? '' : ' ').$part;
        }
        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }
}
