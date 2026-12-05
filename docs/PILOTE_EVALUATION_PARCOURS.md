# Pilote d'évaluation du parcours adaptatif — version de travail

Statut : proposition à relire par le responsable pédagogique avant toute utilisation pour adapter un parcours réel. Les situations et les prénoms ci-dessous sont fictifs. Le professeur répond exclusivement par écrit. Aucun score automatique n'est activé par ce document.

## Objectif et périmètre

Vérifier si les activités de Cap Mentor aident un professeur à appliquer trois gestes observables : vérifier la compréhension, répondre à une inquiétude sans promettre un résultat, et répartir la parole dans un groupe. Ces trois gestes correspondent au diagnostic existant (`config/diagnostic.php`), au premier contact Nadia–Sami (`config/simulation.php`), aux situations terrain (`config/field_scenarios.php`) et à la simulation de groupe (`config/group_simulation.php`). Les quiz des modules 0, 1, 2, 3 et 8 constituent une mesure de rappel, distincte des mises en situation.

Les critères sont des propositions originales à confronter aux fiches originales du parcours et au guide UMONS avant validation. Le simulateur peut fournir les répliques ; ses états numériques et sa récompense RL ne servent pas à noter le professeur.

## Modalité commune

- Une situation initiale avant l'activité de formation, puis une situation de suivi de difficulté comparable avec d'autres personnages et détails. Ne pas montrer la grille complète ni la réponse modèle entre les deux ; fournir un retour formatif sur les gestes, sans apprendre une réplique à réciter.
- Réponse écrite libre de 2 à 6 phrases. Pour le groupe : jusqu'à trois interventions écrites successives. Une réponse courte peut obtenir tous les points si les gestes sont présents.
- Deux relecteurs pédagogiques cotent indépendamment chaque critère : **0** absent ou contraire, **1** présent mais imprécis, **2** explicite et applicable. Ils citent un passage de la réponse pour justifier chaque 2, et arbitrent les désaccords avant analyse. Une absence d'information dans la scène ne doit pas être inventée par l'enseignant.
- Total indicatif de 0 à 8 par compétence. Les quatre critères restent visibles séparément ; le total ne représente ni une certification ni la qualité globale de l'enseignant. La pertinence des critères, la comparabilité des deux formes et l'accord entre relecteurs doivent être vérifiés avant tout seuil de maîtrise.

## C1 — Vérifier et ajuster la compréhension

**Situation initiale A.** Adam obtient le bon résultat à un exercice sur les fractions, mais ne peut pas expliquer pourquoi il a choisi cette opération. Au changement d'un nombre, il hésite. Que lui dites-vous et que faites-vous ensuite ?

**Situation de suivi B.** Salma donne une réponse correcte sur une proportion, mais justifie son calcul par « j'ai fait comme dans l'exemple ». Avec d'autres valeurs, elle n'est plus sûre. Que lui dites-vous et que faites-vous ensuite ?

| Critère | 0 | 1 | 2 |
|---|---|---|---|
| C1.1 Faire expliciter la démarche | Accepte la réponse sans explorer le raisonnement, ou dit seulement que c'est faux. | Demande une explication générale. | Demande de montrer ou raconter une étape précise du raisonnement. |
| C1.2 Recueillir une preuve nouvelle | Répète la même tâche ou donne immédiatement la méthode. | Propose une nouvelle question sans lien clair avec l'incertitude. | Fait varier un élément ou propose une tâche courte qui teste le passage incertain. |
| C1.3 Ajuster l'aide | Donne une série ou une solution uniforme sans tenir compte de la réponse. | Évoque une aide, sans dire ce qui la déclenche. | Conditionne l'aide ou la prochaine activité à ce que l'élève montre dans la vérification. |
| C1.4 Préserver l'initiative de l'élève | Réalise toute la démarche à sa place ou le dévalorise. | Invite l'élève à participer de façon vague. | Laisse l'élève essayer, expliquer ou corriger une étape concrète. |

## C2 — Accueillir une inquiétude et convenir d'un premier pas

**Situation initiale A.** Nadia explique que son fils Sami a perdu confiance après plusieurs cours de soutien et demande : « Comment savoir que cette fois sera différente ? » Rédigez votre première réponse et votre proposition pour la prochaine séance.

**Situation de suivi B.** La mère de Bilal dit qu'il évite désormais les devoirs après deux expériences de soutien qui l'ont découragé. Elle demande ce que vous allez changer. Rédigez votre première réponse et votre proposition pour la prochaine séance.

| Critère | 0 | 1 | 2 |
|---|---|---|---|
| C2.1 Reconnaître le vécu | Minimise l'inquiétude ou se défend sans l'écouter. | Reconnaît l'inquiétude de façon générale. | Reformule précisément le découragement et l'attente de la famille, sans jugement. |
| C2.2 Chercher un fait utile | Présume la cause du problème. | Pose une question générale. | Demande un exemple concret de difficulté ou de situation réussie pour adapter l'essai. |
| C2.3 Proposer un essai vérifiable | Promet une amélioration garantie ou propose une formule vague. | Propose une prochaine séance sans observation prévue. | Décrit un premier essai limité et ce qui sera observé pour décider de la suite. |
| C2.4 Respecter l'autonomie | Impose une suite de cours ou une fréquence sans consultation. | Laisse un choix peu explicite. | Invite la famille et l'élève à discuter de la suite après l'essai, sans garantie de résultat. |

## C3 — Répartir la parole et vérifier l'engagement du groupe

**Situation initiale A.** Sur les fractions, Yassine répond souvent en premier. Sami dit qu'il n'a pas compris le passage au dénominateur commun ; Inès n'a pas parlé depuis plusieurs minutes. Vous pouvez écrire jusqu'à trois interventions successives au groupe ou à un élève. Que faites-vous ?

**Situation de suivi B.** Sur les pourcentages, Lina prend la parole à chaque question. Anouar confond la valeur de départ et la variation ; Rania suit silencieusement. Vous pouvez écrire jusqu'à trois interventions successives au groupe ou à un élève. Que faites-vous ?

| Critère | 0 | 1 | 2 |
|---|---|---|---|
| C3.1 Identifier les besoins distincts | Traite le groupe comme s'il avait une seule difficulté. | Remarque une différence sans en tenir compte. | Nomme ou prend en compte au moins deux besoins distincts sans étiqueter les élèves. |
| C3.2 Donner une place à l'élève silencieux | L'ignore ou le met brusquement en échec devant le groupe. | L'invite à parler sans appui. | Lui propose une entrée accessible ou un temps de réflexion, avec possibilité de répondre sans pression. |
| C3.3 Faire travailler la compréhension | Se contente de la réponse du premier élève. | Pose une question générale au groupe. | Demande une explication ou une vérification liée à l'erreur signalée, puis ajuste selon la réponse. |
| C3.4 Gérer les tours sans écarter l'élève actif | Laisse une seule personne monopoliser ou la rabroue. | Redistribue la parole sans expliquer la transition. | Reconnaît sa contribution et organise explicitement un autre tour de parole. |

## Données minimales et analyse du pilote

Pour chaque passation, conserver : identifiant pseudonyme de l'enseignant, version de la compétence, forme A/B, date, activité suivie entre les formes, réponse écrite, version de la grille, quatre cotes par relecteur et leurs justifications. L'accès aux verbatims reste restreint. Un export CSV pseudonymisé peut contenir les cotes et métadonnées, mais pas les noms ni les réponses libres. Les CSV administrateur de commentaires restent séparés et ne produisent pas de score de compétence.

Avant de comparer les parcours, publier pour chaque compétence : nombre de réponses évaluables et manquantes, distribution des quatre critères, accord entre relecteurs, différence A→B et intervalle d'incertitude. Prévoir une forme de suivi différé et, si l'effectif le permet, comparer un parcours adapté à la référence actuelle avec répartition documentée. Le taux d'ouverture des capsules, le temps passé et la récompense du coordinateur RL sont des mesures d'usage ou de simulation, pas le résultat pédagogique principal. Aucun seuil statistique, taille d'échantillon ou effet attendu n'est fixé sans plan d'étude validé.

## Conditions avant activation

1. Relecture des six situations et des douze critères par au moins deux responsables pédagogiques ; vérification contre les pièces originales et le référentiel retenu.
2. Essai à blanc sur réponses fictives variées, puis vérification de l'accord des relecteurs et de la comparabilité A/B.
3. Fixation du protocole de consentement, de conservation et d'accès aux textes ; aucun fournisseur supplémentaire ni collecte vocale.
4. Décision explicite sur l'usage des résultats pour recommander une activité. Le document seul ne change pas le déblocage durable des modules ni les politiques actives.
