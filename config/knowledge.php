<?php

/*
 * Bibliothèque privée et assistant documentaire (RAG) de Cap Mentor.
 *
 * Chaîne suivie : découpage par sections → représentation (lexicale, et
 * vectorielle si un modèle d'embeddings local est autorisé) → recherche
 * hybride avec seuil → réponse construite uniquement à partir des passages
 * numérotés, avec citations contrôlées par Laravel. Voir docs/RAG_ATELIER.md.
 *
 * Aucun fournisseur externe n'est appelé ici : les drivers « local » passent
 * par le moteur sur la boucle locale, qui applique lui-même
 * CAP_MENTOR_EXTERNAL_AI_ALLOWED.
 */

return [
    // none : recherche lexicale seule. local : vecteurs calculés par le moteur local.
    'embedding_driver' => env('CAP_RAG_EMBEDDINGS', 'none'),
    'embedding_model' => env('CAP_RAG_EMBEDDING_MODEL', 'qwen3-embedding:0.6b'),

    // extractive : aucune génération, les passages sont cités tels quels.
    // local : rédaction par le moteur à partir des seuls passages fournis.
    'answer_driver' => env('CAP_RAG_ANSWERS', 'extractive'),

    'chunk_chars' => 1100,
    'top_k' => 5,
    // Score minimal (fusion des rangs normalisée, 0 à 1) pour retenir un passage.
    'threshold' => (float) env('CAP_RAG_THRESHOLD', 0.18),

    'max_documents' => 200,
    'max_upload_kb' => 20480,
    'max_markdown_chars' => 600000,
    'thread_messages' => 30,

    // MinerU (https://github.com/opendatalab/MinerU) : extraction PDF → Markdown
    // avec équations LaTeX. Laisser vide tant que l'outil n'est pas installé :
    // les PDF passent alors par pdftotext, sans garantie sur les équations.
    'mineru_binary' => env('CAP_MINERU_BINARY'),
    'mineru_cli' => env('CAP_MINERU_CLI', 'kit'),
    'mineru_tier' => env('CAP_MINERU_TIER', 'basic'),
    'mineru_home' => env('CAP_MINERU_HOME') ?: storage_path('app/private/mineru'),
    'mineru_backend' => env('CAP_MINERU_BACKEND', 'pipeline'),
    'mineru_timeout' => (int) env('CAP_MINERU_TIMEOUT', 900),
    'pdftotext_binary' => env('CAP_PDFTOTEXT_BINARY', '/usr/bin/pdftotext'),

    'stopwords' => ['a', 'au', 'aux', 'avec', 'ce', 'ces', 'cette', 'dans', 'de', 'des', 'du', 'elle', 'en', 'est', 'et', 'il', 'ils', 'je', 'la', 'le', 'les', 'leur', 'lui', 'ma', 'mais', 'me', 'mes', 'mon', 'ne', 'nous', 'on', 'ou', 'par', 'pas', 'pour', 'qu', 'que', 'qui', 'sa', 'se', 'ses', 'son', 'sur', 'ta', 'te', 'tes', 'ton', 'tu', 'un', 'une', 'vos', 'votre', 'vous', 'y', 'the', 'of', 'and', 'to', 'is', 'in', 'comment', 'quel', 'quelle', 'quels', 'quelles', 'sont', 'etre', 'avoir', 'fait', 'faire', 'plus', 'tout', 'tous', 'cela', 'ca', 'si', 'donc', 'alors', 'peut', 'entre'],
];
