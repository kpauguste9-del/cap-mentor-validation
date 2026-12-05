<?php

/*
 * Compilation des fiches de l'atelier.
 *
 * Les sources des professeurs sont compilées dans un bac à sable bubblewrap :
 * système en lecture seule, aucun réseau, aucun accès au dossier personnel,
 * \write18 désactivé, durée et mémoire bornées. Sans bubblewrap, la
 * compilation est refusée : il n'existe pas de repli non isolé.
 */

return [
    'enabled' => env('CAP_LATEX_COMPILE_ENABLED', true),
    'bwrap' => env('CAP_LATEX_BWRAP', '/usr/bin/bwrap'),
    'latexmk' => env('CAP_LATEX_LATEXMK', '/usr/bin/latexmk'),
    'engine' => env('CAP_LATEX_ENGINE', 'pdf'), // pdf | lualatex | xelatex
    'font_cache' => storage_path('app/private/latex-font-cache'),
    'timeout' => (int) env('CAP_LATEX_TIMEOUT', 45),
    'memory_kb' => (int) env('CAP_LATEX_MEMORY_KB', 1048576),
    'max_pdf_kb' => 15360,
    'builds_kept' => 3,
];
