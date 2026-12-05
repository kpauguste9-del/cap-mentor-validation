<?php

return [
    'version' => 1,
    'situations' => [
        'confiance' => [
            'title' => 'Une élève hésite à essayer',
            'prompt' => 'Lina, personnage fictif, referme son cahier après une erreur. « Je suis nulle en maths. » Que lui proposez-vous en premier ?',
            'choices' => [
                'modele' => ['Je résous tout l’exercice devant elle.', 'Montrer une solution peut éclairer la démarche. Pour lui redonner une prise sur le travail, invitez-la à choisir une première étape qu’elle peut essayer elle-même.'],
                'essai' => ['Je lui demande où elle s’est sentie capable de commencer.', 'Votre question permet à Lina de repérer un point d’appui. Proposez-lui ensuite un essai court et laissez-la expliquer sa démarche.'],
            ],
        ],
        'comprehension' => [
            'title' => 'Une réponse juste, une démarche incertaine',
            'prompt' => 'Adam donne le bon résultat mais hésite lorsque les nombres changent. Comment préparez-vous la suite ?',
            'choices' => [
                'explication' => ['Je lui demande de montrer comment il a trouvé son résultat.', 'Écouter son raisonnement aide à localiser le passage fragile. Faites varier un seul nombre et invitez Adam à prévoir ce qui changera.'],
                'serie' => ['Je lui donne une série d’exercices similaires.', 'La répétition peut consolider un acquis. Avant de choisir la série, faites expliciter un exemple pour identifier précisément ce qui mérite un entraînement.'],
            ],
        ],
        'feedback' => [
            'title' => 'Un brouillon à améliorer',
            'prompt' => 'Nora a écrit une introduction claire, mais deux arguments restent sans exemple. Quel retour lui donnez-vous ?',
            'choices' => [
                'global' => ['Je lui conseille de développer davantage son texte.', 'Cette consigne indique une direction générale. Choisissez avec Nora un argument précis et demandez-lui quel exemple permettrait de le soutenir.'],
                'cible' => ['Je souligne un argument et lui demande de proposer un exemple.', 'Votre retour rend la prochaine action observable. Après sa révision, invitez Nora à vérifier elle-même si le second argument est étayé.'],
            ],
        ],
    ],
];
