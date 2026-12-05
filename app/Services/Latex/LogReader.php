<?php

namespace App\Services\Latex;

/**
 * Traduit les erreurs du journal LaTeX en consignes compréhensibles.
 * Fonctionne sans modèle : l'agent de l'atelier s'en sert même hors ligne.
 */
final class LogReader
{
    private const HINTS = [
        '/Undefined control sequence/' => 'Commande inconnue. Vérifiez son orthographe ou chargez le package qui la définit dans le préambule.',
        '/Missing \$ inserted/' => 'Un symbole mathématique (^, _, \\frac…) est écrit hors d’une formule. Entourez-le de $…$.',
        '/File `([^\']+)\' not found/' => 'Le fichier ou package « $1 » n’est pas disponible sur le compilateur. Retirez-le ou remplacez-le.',
        '/Environment (\S+) undefined/' => 'L’environnement « $1 » n’existe pas. Chargez le package correspondant ou corrigez son nom.',
        '/\\\\begin\{([^}]+)\} on input line (\d+) ended by \\\\end\{([^}]+)\}/' => 'L’environnement « $1 » ouvert ligne $2 est fermé par « $3 ». Fermez les environnements dans l’ordre inverse de leur ouverture.',
        '/Missing \} inserted|Extra \}, or forgotten|Runaway argument/' => 'Les accolades ne sont pas équilibrées. Vérifiez qu’à chaque { correspond une }.',
        '/Extra alignment tab/' => 'Une ligne de tableau contient plus de & que de colonnes déclarées.',
        '/Misplaced alignment tab/' => 'Le caractère & est utilisé hors d’un tableau. Écrivez \\& pour l’afficher.',
        '/There\'s no line here to end/' => 'Un \\\\ apparaît là où aucune ligne n’est en cours. Supprimez-le ou laissez une ligne vide.',
        '/Missing \\\\begin\{document\}/' => 'Du texte est placé avant \\begin{document}. Déplacez-le dans le corps du document.',
        '/Paragraph ended before (\S+) was complete/' => 'Une ligne vide interrompt l’argument de $1. Retirez la ligne vide ou fermez l’accolade.',
        '/Double superscript|Double subscript/' => 'Deux exposants ou indices se suivent. Groupez-les avec des accolades : x^{ab}.',
        '/Emergency stop|Fatal error/' => 'La compilation s’est arrêtée sur l’erreur précédente.',
    ];

    /** @return list<array{line: int|null, message: string, hint: string}> */
    public static function errors(string $log): array
    {
        $errors = [];
        $lines = preg_split('/\R/', $log) ?: [];
        foreach ($lines as $index => $line) {
            // Format -file-line-error : main.tex:12: message
            if (preg_match('/^(?:\.\/)?main\.tex:(\d+): (.+)$/', $line, $m)) {
                $errors[] = self::describe(trim($m[2]), (int) $m[1]);
            } elseif (str_starts_with($line, '! ')) {
                $number = null;
                foreach (array_slice($lines, $index + 1, 12) as $next) {
                    if (preg_match('/^l\.(\d+)/', $next, $n)) {
                        $number = (int) $n[1];
                        break;
                    }
                }
                $errors[] = self::describe(trim(substr($line, 2)), $number);
            }
            if (count($errors) >= 5) {
                break;
            }
        }
        $errors = array_values(array_filter($errors, fn ($e) => ! str_starts_with($e['message'], '==> Fatal') || count($errors) === 1));

        return $errors ?: [['line' => null, 'message' => 'Compilation impossible', 'hint' => 'Le journal ne contient pas d’erreur reconnue. Consultez-le en entier ci-dessous.']];
    }

    /** @return array{line: int|null, message: string, hint: string} */
    private static function describe(string $message, ?int $line): array
    {
        foreach (self::HINTS as $pattern => $hint) {
            if (preg_match($pattern, $message, $m)) {
                $text = preg_replace_callback('/\$(\d)/', fn ($x) => $m[(int) $x[1]] ?? '', $hint);

                return ['line' => $line, 'message' => mb_substr($message, 0, 200), 'hint' => (string) $text];
            }
        }

        return ['line' => $line, 'message' => mb_substr($message, 0, 200), 'hint' => 'Relisez la ligne indiquée et les quelques lignes qui la précèdent.'];
    }
}
