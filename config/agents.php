<?php

/*
 * Orchestrateur et personnalités des agents de Cap Mentor.
 *
 * Un seul fournisseur (CAP_MENTOR_LLM_BACKEND) sert les deux personnalités.
 * Le moteur choisit l'identité et la température selon le champ d'action
 * (services/cap-mentor-engine/personas.py). Laravel garde l'aiguillage, les
 * actions autorisées et les replis sans modèle. Voir docs/AI_ARCHITECTURE.md.
 */

return [
    'retention_days' => (int) env('CAP_AGENT_RETENTION_DAYS', 30),
    // rules : aiguillage par indices. local : le moteur tranche quand les indices hésitent.
    'router' => env('CAP_ORCHESTRATOR_ROUTER', 'rules'),
    // scripted : réponses éditoriales du Mentor. local : rédaction par le moteur, actions contrôlées.
    'mentor_driver' => env('CAP_MENTOR_AGENT', 'scripted'),

    'personas' => [
        'mentor' => [
            'name' => 'Mentor',
            'domain' => 'La relation avec vos élèves et leurs familles, vos séances, votre entraînement.',
            'tone' => 'Chaleureux, ne juge pas, propose un pas concret.',
        ],
        'documentaliste' => [
            'name' => 'Documentaliste',
            'domain' => 'Vos documents, les contenus de cours et vos fiches LaTeX.',
            'tone' => 'Rigoureux, cite ses sources, dit quand il ne sait pas.',
        ],
    ],

    // Page d'origine : indice fort pour l'aiguillage.
    'contexts' => [
        'bibliotheque' => 'documentaliste',
        'atelier' => 'documentaliste',
        'coach' => 'mentor',
        'simulation' => 'mentor',
    ],

    // Indices sans accents ni majuscules. Chaque indice trouvé vaut un point.
    'cues' => [
        'mentor' => ['parent', 'mere', 'pere', 'famille', 'eleve', 'motiv', 'decourag', 'confiance', 'stress', 'retard', 'absent', 'annul', 'change de prof', 'changer de prof', 'colere', 'enerve', 'pleur', 'timide', 'relation', 'seance difficile', 'mal passe', 'bien passe', 'rassurer', 'appel', 'entretien', 'conflit', 'ma journee', 'je me sens', 'fatigue', 'debord', 'progres', 'ne progresse', 'trop vite', 'comprend pas', 'avancer', 'devoirs', 'autonom', 'arreter les cours'],
        'documentaliste' => ['document', 'cours de', 'chapitre', 'formule', 'definition', 'theoreme', 'demonstration', 'exercice', 'corrige', 'latex', 'fiche', 'pdf', 'resume', 'source', 'passage', 'bibliotheque', 'equation', 'derivee', 'fonction', 'integrale', 'suite', 'probabilit', 'tableau', 'programme officiel', 'manuel', 'compile', 'que dit', 'selon mon cours', 'explique la notion'],
    ],

    // Situations terrain proposées par le Mentor selon le sujet du message.
    'mentor_topics' => [
        'retard-premier-cours' => ['retard', 'en retard'],
        'cours-annule-bac' => ['annul', 'pas prevenu', 'sans prevenir', 'absent'],
        'trop-vite' => ['trop vite', 'comprend pas', 'decroche', 'perdu'],
        'changement-prof' => ['changer de prof', 'change de prof', 'autre prof', 'arreter les cours'],
        'pas-de-progres' => ['progres', 'notes', 'ne progresse', 'resultat', 'rembours'],
        'exercices-ds' => ['controle', 'devoir surveille', ' ds ', 'examen', 'exercices'],
        'devoirs-non-corriges' => ['devoirs', 'correction', 'corrige'],
        'tout-reexpliquer' => ['reexplique', 'autonom', 'seul a la maison'],
        'programme-trimestre' => ['programme', 'avancer', 'chapitres'],
        'ca-ne-sert-a-rien' => ['motiv', 'decourag', 'sert a rien', 'envie'],
        'tout-va-bien' => ['ravi', 'satisfait', 'plus d heures', 'plus de seances', 'remerci'],
    ],
];
