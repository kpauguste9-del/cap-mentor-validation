<?php

/*
 * Coach réflexif de Cap Mentor.
 *
 * Le miroir n'est pas une grille d'évaluation. Chaque geste fournit des
 * questions ouvertes. Le professeur compare lui-même sa pratique à ce miroir.
 * Les formulations sont originales. Elles s'inspirent de la pratique
 * réflexive (Schön, 1983), du cycle ALACT (Korthagen, 2001), du cycle de
 * Gibbs (1988) et du modèle du multi-agenda (Bucheton et Soulé, 2009).
 * Le rapprochement avec le référentiel MGP reste à valider par le
 * responsable pédagogique avant toute publication. Voir docs/COACH_REFLEXIF.md.
 */

return [
    'enabled' => env('CAP_COACH_ENABLED', false),

    // scripted : aucune génération, questions éditoriales seulement.
    // local : reformulation par le moteur sur la boucle locale, puis repli éditorial.
    'driver' => env('CAP_COACH_DRIVER', 'scripted'),

    'retention_days' => (int) env('CAP_COACH_RETENTION_DAYS', 30),

    'moods' => [
        'difficile' => ['fatig', 'epuis', 'difficile', 'rude', 'stress', 'decourag', 'compliqu', 'tendu', 'colere', 'enerv', 'triste', 'pas facile', 'lourd', 'mal passe'],
        'positive' => ['bien passe', 'tres bien', 'super', 'content', 'fier', 'reussi', 'genial', 'satisf', 'plaisir', 'bonne journee', 'excellent'],
    ],

    'acknowledgements' => [
        'difficile' => 'Merci de me le dire franchement. Une journée chargée mérite qu’on s’y arrête un instant.',
        'positive' => 'Cela fait plaisir à lire. Les bons moments sont aussi riches que les difficiles pour apprendre.',
        'neutre' => 'Merci pour ce récit.',
    ],

    'steps' => [
        'moment' => 'Parmi tout cela, quel moment précis vous revient en premier ? Racontez-le comme un film : qui était là, qu’avez-vous dit ou fait ?',
        'alternatives' => 'Si vous reviviez ce moment demain, que garderiez-vous tel quel, et qu’essaieriez-vous autrement, à votre manière ?',
        'closing' => 'Merci pour cet échange. Votre manière de faire vous appartient : le miroir sert seulement à la regarder sous un autre angle.',
    ],

    'gestures' => [
        'atmosphere' => [
            'label' => 'Climat de confiance',
            'family' => 'Atmosphère',
            'focus' => 'ecoute',
            'cues' => ['confiance', 'rassur', 'stress', 'peur', 'angoiss', 'timide', 'ambiance', 'climat', 'encourag', 'motiv', 'decourag', 'pleur', 'humour', 'detend', 'bloque', 'honte'],
            'questions' => [
                'À ce moment-là, qu’est-ce qui, dans votre attitude ou vos mots, a pu aider l’élève à se sentir en sécurité, ou au contraire l’inquiéter ?',
                'Comment avez-vous perçu l’état émotionnel de l’élève, et qu’est-ce qui vous a mis sur la piste ?',
            ],
            'try' => 'Nommer à voix haute ce que l’élève semble ressentir avant de reprendre le travail.',
            'source' => 'Bucheton et Soulé (2009), préoccupation d’atmosphère',
        ],
        'etayage' => [
            'label' => 'Étayage et ajustement',
            'family' => 'Étayage',
            'focus' => 'clarte',
            'cues' => ['comprend', 'explique', 'explication', 'aide', 'indice', 'exemple', 'erreur', 'bloqu', 'difficult', 'exercice', 'methode', 'reformul', 'schema', 'dessin'],
            'questions' => [
                'Quand l’élève a bloqué, quelle aide lui avez-vous donnée en premier, et qu’a-t-il pu faire seul ensuite ?',
                'Qu’est-ce qui vous a indiqué que votre explication avait été comprise, ou non ?',
            ],
            'try' => 'Proposer d’abord un indice, puis laisser l’élève chercher seul avant d’expliquer.',
            'source' => 'Bucheton et Soulé (2009), préoccupation d’étayage ; Bruner (1983)',
        ],
        'tissage' => [
            'label' => 'Tissage et sens',
            'family' => 'Tissage',
            'focus' => 'clarte',
            'cues' => ['lien', 'sert a quoi', 'utile', 'sens', 'interet', 'quotidien', 'rappel', 'deja vu', 'derniere fois', 'prochaine fois', 'relier', 'pourquoi'],
            'questions' => [
                'À quel moment l’élève a-t-il pu relier ce travail à ce qu’il connaissait déjà, ou à quelque chose qui compte pour lui ?',
                'Comment l’élève pourrait-il expliquer, avec ses mots, à quoi servait la séance ?',
            ],
            'try' => 'Ouvrir la séance en demandant à l’élève ce qu’il retient de la précédente.',
            'source' => 'Bucheton et Soulé (2009), préoccupation de tissage',
        ],
        'pilotage' => [
            'label' => 'Pilotage de la séance',
            'family' => 'Pilotage',
            'focus' => 'suite',
            'cues' => ['temps', 'retard', 'deborde', 'organis', 'planning', 'programme', 'objectif', 'consigne', 'rythme', 'fini', 'termine', 'pas eu le temps', 'devoirs', 'controle', 'examen'],
            'questions' => [
                'Qu’aviez-vous prévu pour cette séance, et à quel moment avez-vous choisi de vous en écarter ou de vous y tenir ?',
                'Comment l’élève savait-il ce qui était attendu de lui, et quand la séance serait réussie ?',
            ],
            'try' => 'Annoncer en une phrase l’objectif de la séance et le vérifier ensemble à la fin.',
            'source' => 'Bucheton et Soulé (2009), préoccupation de pilotage',
        ],
        'famille' => [
            'label' => 'Alliance avec la famille',
            'family' => 'Relation aux familles',
            'focus' => 'ecoute',
            'cues' => ['parent', 'mere', 'pere', 'maman', 'papa', 'famille', 'appel', 'telephone', 'message', 'inquiet', 'reproche', 'tarif', 'resultat', 'bulletin'],
            'questions' => [
                'Qu’est-ce que ce parent cherchait vraiment à savoir, au-delà de ce qu’il a demandé ?',
                'Qu’avez-vous pu montrer de concret au parent, et qu’aurait-il pu retenir de votre échange ?',
            ],
            'try' => 'Reformuler l’inquiétude du parent avant de proposer une prochaine étape observable.',
            'source' => 'la pratique Cap Mission (à valider par le responsable pédagogique)',
        ],
    ],

    // Geste exploré par défaut selon l'objectif déclaré dans le profil.
    'objective_gestures' => [
        'confiance' => 'atmosphere',
        'comprehension' => 'etayage',
        'feedback' => 'famille',
    ],
];
