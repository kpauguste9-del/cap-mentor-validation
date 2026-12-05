<?php

namespace App\Services\Knowledge;

use Illuminate\Support\Str;

/**
 * Représentation lexicale d'un texte : mots sans accents, sans mots vides,
 * avec une racine grossière (pluriels et quelques suffixes fréquents).
 * Les commandes LaTeX gardent leur nom (\frac → frac) pour rester cherchables.
 */
final class Terms
{
    /** @return array<string, int> fréquence par terme */
    public static function of(string $text): array
    {
        static $stop = null;
        $stop ??= array_flip(config('knowledge.stopwords'));

        $words = preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = [];
        foreach ($words as $word) {
            if (strlen($word) < 2 || isset($stop[$word]) || strlen($word) > 40) {
                continue;
            }
            $word = self::stem($word);
            $terms[$word] = ($terms[$word] ?? 0) + 1;
        }

        return $terms;
    }

    private static function stem(string $word): string
    {
        if (strlen($word) <= 4 || ctype_digit($word)) {
            return $word;
        }
        foreach (['ements', 'ement', 'ations', 'ation', 'ances', 'ance', 'iques', 'ique', 'euses', 'euse', 'eurs', 'eur'] as $suffix) {
            if (str_ends_with($word, $suffix) && strlen($word) - strlen($suffix) >= 4) {
                return substr($word, 0, -strlen($suffix));
            }
        }

        return rtrim($word, 'sx');
    }
}
