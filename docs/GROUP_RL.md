# Simulation de groupe et apprentissage par renforcement

## Ce qui est actif

Une scène fictive sur les fractions réunit Sami, Yassine et Inès. Le professeur écrit et choisit le destinataire : tout le groupe ou un élève précis. Une intervention de personnage est produite à chaque réponse du professeur ; ce prototype ne mélange pas plusieurs voix simultanément. Les personnages partagent l’historique mais ont chacun un état distinct. Deux modèles Piper locaux fournissent les voix, partagées par les trois personnages.

Le coordinateur choisit une action, Gemini formule la réplique, Piper peut la lire. Le LLM n’est pas réentraîné. La politique est entraînée hors ligne sur des classes et professeurs fictifs ; elle reste figée pendant les conversations réelles. Aucune voix du professeur n’est collectée et les conversations réelles ne sont pas ajoutées à l’entraînement.

Les chiffres d’état décrivent les personnages fictifs et ne mesurent pas des compétences réelles. Le bilan s’appuie sur les messages et les invitations explicites du professeur, sans note pédagogique. Les commentaires réels des familles et le corpus EEF ne constituent pas, à eux seuls, des trajectoires RL ni une récompense validée.

## Fichiers et séparation des rôles

- `services/cap-mentor-engine/rl/group_parameters.json` : paramètres effectivement utilisés pour le prototype.
- `rl/group_core.py` : états, observations, transitions, actions valides, récompense et inférence exportée.
- `rl/group_env.py` : environnement Gymnasium avec professeurs fictifs.
- `rl/train_group.py` : entraînement MaskablePPO, validation, test et export.
- `group_api.py` : dialogue de groupe, répliques et bilan ; réutilise le même noyau.
- `parameters.draft.json` : ancien brouillon explicatif, conservé comme trace, remplacé par les fichiers ci-dessus.

Une seule politique centrale organise le groupe. Il ne s’agit pas de trois politiques RL indépendantes. MaskablePPO ajoute à PPO un masque qui exclut les actions incompatibles avec la scène.

## Paramètres pédagogiques du prototype

Les valeurs suivantes sont des hypothèses de conception modifiables, pas des mesures calibrées sur le terrain.

| Paramètre | Valeur et sens |
|---|---|
| Nombre d’élèves | 3, avec identités fixes et rôles fictifs |
| Objectifs | Participation, clarté/compréhension, cadre de travail |
| Durée | 12 décisions au maximum, avec bilan possible après deux réponses du professeur |
| Engagement/compréhension/confiance/frustration | Nombres fictifs entre 0 et 1 pour chaque personnage |
| Attente de parole | Nombre de tours depuis l’intervention du personnage, borné à 12 |
| Destinataire | Tous, Sami, Yassine ou Inès ; une question ciblée n’autorise que ce personnage ou un silence |
| Compte des interventions | Nombre d’interventions du personnage ; indépendant des invitations faites par le professeur |

Sami commence avec compréhension 0,30, engagement 0,55, confiance 0,35, frustration 0,40 ; Yassine avec 0,65 / 0,70 / 0,80 / 0,30 ; Inès avec 0,55 / 0,40 / 0,25 / 0,20. À l’entraînement, chaque valeur peut varier de ±0,22, bornée entre 0 et 1. La scène réelle commence par une question de Sami ; les séances d’entraînement couvrent des états initiaux plus variés.

Le coordinateur observe 31 nombres : cinq valeurs par élève (15), avancement de la séance (1), objectif encodé en trois valeurs (3), dernier locuteur ou absence de locuteur (4), quatre indices de la dernière réponse écrite du professeur (4), destinataire ou tout le groupe (4).

Les quatre indices textuels sont des heuristiques : question, clarification/exemple, encouragement et formulation dévalorisante. Les mots déclencheurs sont explicitement définis dans `teacher_signals`. Ils peuvent manquer des paraphrases ou mal interpréter une négation/citation ; ils ne constituent pas une compréhension certaine de l’intention du professeur.

### Transitions d’état

À chaque réponse du professeur, l’attente augmente d’un tour et l’engagement baisse de 0,025. Pour les personnages visés, une question ajoute 0,045 d’engagement et 0,025 de confiance ; un encouragement ajoute 0,025 d’engagement, 0,045 de confiance et retire 0,025 de frustration ; un indice de clarification ajoute 0,055 de compréhension et retire 0,035 de frustration. Une formulation dévalorisante retire 0,09 d’engagement, retire 0,10 de confiance et ajoute 0,10 de frustration. Tous les états sont bornés à [0, 1]. Ces coefficients sont des règles de simulation, à valider pédagogiquement ; l’action RL ne peut pas augmenter elle-même la compréhension pour gagner des points.

### Actions et limites

16 actions : attendre, ou choisir l’un des trois élèves et une des cinq réactions : demander de l’aide, proposer une réponse, exprimer un doute, demander la parole, manifester un décrochage.

Le masque autorise l’aide si compréhension <0,75 ; une réponse si compréhension ≥0,45 ; un doute si confiance <0,65 ou frustration >0,35 ; une demande de parole après au moins un tour d’attente. Le décrochage n’est autorisé que pour l’objectif cadre, avec engagement <0,50, attente ≥2 tours et au plus deux fois par séance. Attendre reste toujours possible. Les actions des autres élèves sont retirées si le professeur a désigné quelqu’un. Un index invalide reçu par l’environnement est remplacé par un silence pénalisé ; la politique évaluée n’en a choisi aucun.

### Récompense du coordinateur

La récompense n’est pas la note du professeur. Elle mesure notre définition de pertinence et de couverture d’une scène fictive.

- Pertinence : poids 1. La pertinence combine le besoin du personnage (65 %) et l’adéquation de la réaction à l’objectif (35 %).
- Donner une occasion à un personnage resté à l’écart : jusqu’à +0,30 selon son attente normalisée sur quatre tours.
- Faire intervenir le même personnage deux fois de suite : −0,40.
- Silence : −0,25 ; choix invalide : −1 supplémentaire.
- Fin de séance : jusqu’à +0,50 selon la part des élèves ayant pris la parole.

Les besoins sont 1−compréhension pour l’aide, compréhension pour proposer une réponse, 1−confiance pour le doute, attente/4 pour la demande de parole, 1−engagement pour le décrochage. Les poids objectif/réaction sont dans `relevance` et doivent être revus si les compétences ciblées changent. Optimiser cette formule ne prouve pas un bénéfice réel pour les enseignants.

## Paramètres du réseau et de PPO

| Réglage | Valeur initiale | Explication simple |
|---|---:|---|
| Algorithme | MaskablePPO | Apprendre les décisions en excluant celles interdites |
| Réseau acteur | 64 puis 64 unités, Tanh | Deux petites couches choisissent l’action |
| Réseau de valeur | 64 puis 64 unités, Tanh | Deux couches estiment les points futurs |
| Optimiseur | Adam, epsilon 0,00001 | Méthode de correction des poids ; initialisation orthogonale |
| learning_rate | 0,0003 | Taille des modifications des poids |
| n_envs | 1 | Une classe fictive calculée à la fois |
| n_steps | 256 | Décisions collectées avant une mise à jour |
| batch_size | 64 | Exemples traités ensemble |
| n_epochs | 4 | Relectures du lot pendant l’optimisation |
| gamma | 0,99 | Importance des conséquences futures |
| gae_lambda | 0,95 | Compromis de calcul des avantages, stabilité/précision |
| clip_range | 0,20 | Frein PPO aux changements brusques, pas une garantie absolue |
| clip_range_vf | null | Pas de limite supplémentaire sur la valeur |
| normalize_advantage | true | Normaliser les avantages avant les corrections |
| ent_coef | 0,01 | Encourager l’essai de différentes actions valides |
| vf_coef | 0,50 | Poids de l’estimation des points futurs |
| max_grad_norm | 0,50 | Limiter les corrections trop grandes |
| target_kl | 0,02 | Arrêter une mise à jour si la stratégie change trop |
| Budget | 50 000 décisions par graine | Un budget d’essai, pas une garantie de réussite |
| Graines | 42, 43, 44 | Trois séries de hasard pour comparer les résultats |
| Calcul | CPU, deux fils | Aucun entraînement d’un grand LLM |

La configuration complète de l’expérience et les statistiques sont dans le rapport privé `storage/app/private/group-policy-addressed/evaluation.json`. Les observations sont déjà bornées à [0, 1], sans normaliseur appris supplémentaire. Les séances d’entraînement mélangent trois styles de professeur fictif : attentif, mixte et pressé, avec probabilités d’indices positifs 0,80 / 0,50 / 0,20. Ce simulateur de professeur est une approximation importante à améliorer.

## Évaluation réellement effectuée

Trois entraînements de 50 000 décisions. Sélection du meilleur sur 100 séances de validation (graines 100000–100099), puis test sur 200 autres séances (300000–300199), jamais utilisées pour entraîner. Le prototype initial sans contrainte de destinataire avait un autre jeu de test et n’a pas été activé.

| Mesure, test final | PPO exporté | Référence à rotation |
|---|---:|---:|
| Récompense moyenne | 9,8142 | 8,5853 |
| Écart-type | 1,0350 | 1,3163 |
| Couverture moyenne des personnages | 0,9967 | 0,9967 |
| Actions invalides | 0 | 0 |

Gain d’environ 14,3 % sur la récompense conçue pour ce simulateur, pas sur l’efficacité pédagogique réelle. La référence choisit le destinataire explicite, sinon fait tourner les élèves et préfère une demande d’aide ou une proposition de réponse valide. La politique retenue est celle de graine 42. L’inférence JSON sans PyTorch a été comparée à l’inférence du modèle entraîné sur les mêmes 200 séances, avec même score.

Critères d’acceptation : gain de récompense d’au moins 0,05, aucune action invalide et couverture non inférieure de plus de 0,05 à la référence. Ils valident ce prototype technique, sans remplacer une revue de réalisme par des enseignants.

## Installation et fonctionnement

`rl/install-training.sh` installe un environnement Python séparé, PyTorch CPU, Gymnasium et SB3. Le moteur de conversation n’importe pas PyTorch : il lit un acteur JSON de 147 Ko et calcule ses sorties. Les paramètres, l’ordre des caractéristiques et les actions sont liés par empreinte ; un modèle absent, incompatible ou non validé provoque le repli vers la référence.

```sh
# Depuis services/cap-mentor-engine, avec le Python dédié :
/path/rl-venv/bin/python -m rl.train_group --output /path/private/group-policy --steps 50000
```

Dans la configuration locale autorisée :

```dotenv
CAP_MENTOR_GROUP_ENABLED=true
CAP_MENTOR_GROUP_POLICY_PATH="/path/private/group-policy-addressed/policy.json"
CAP_MENTOR_STT_ENABLED=false
```

L’exemple distribué garde le groupe désactivé. Après modification des paramètres/règles, réentraîner, évaluer sur de nouvelles données de test et vérifier l’export avant changement de modèle. Ne pas remplacer un artefact actif pendant un entraînement ; utiliser un nouveau dossier puis changer le chemin après contrôle du rapport. Conserver une politique et une référence de comparaison versionnées.

Les états de groupe et messages sont chiffrés par Laravel, privés au compte, avec révision optimiste et expiration de la simulation. Les clés API restent côté serveur. En panne de génération, une réplique locale de secours est explicitement signalée ; la coordination peut continuer. Une décision d’attente est un silence prévu, pas une panne.

Limites : heuristiques textuelles, transitions artificielles, une scène de fractions, trois élèves fixes, une intervention par tour, pas de voix simultanées, pas de preuve de transfert à une vraie classe ni de progression réelle des enseignants. La prochaine validation pertinente est une revue de scénarios et de transcriptions par des enseignants.
