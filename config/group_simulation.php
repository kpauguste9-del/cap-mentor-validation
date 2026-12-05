<?php

return [
    'enabled' => env('CAP_MENTOR_GROUP_ENABLED', false),
    'max_turns' => 12,
    'goals' => [
        'participation' => 'Faire participer les élèves',
        'clarte' => 'Vérifier la compréhension',
        'cadre' => 'Maintenir un cadre de travail',
    ],
    'card' => [
        'name' => 'Classe de trois élèves',
        'role' => 'Sami, Yassine et Inès',
        'scenario' => 'Une séance sur les fractions avec trois élèves aux besoins différents. Adressez-vous à une personne ou au groupe et observez leurs réactions.',
    ],
    'voices' => ['sami' => 'sami', 'yassine' => 'yassine', 'ines' => 'nadia', 'group' => 'coach'],
];
