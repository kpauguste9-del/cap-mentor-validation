# Agent opérationnel pour la recette écrite — 1er décembre 2026

Le point d’entrée `/mentor` est raccordé à Laravel. `AgentOrchestrator` choisit entre Mentor (relation avec les élèves et les familles, réflexion, entraînement) et Documentaliste (documents et fiches). Les indices, la page d’origine et le dernier domaine donnent un premier aiguillage. Si `CAP_ORCHESTRATOR_ROUTER=local`, le moteur peut trancher les cas ambigus ; son indisponibilité conserve l’aiguillage par règles. Le professeur peut choisir explicitement une des deux personnalités.

Les personnalités partagent un fournisseur, choisi au démarrage du moteur Python. Le terme `local` dans les drivers Laravel désigne l’appel à cet adaptateur sur loopback, qui peut ensuite employer un modèle local ou une API hébergée. L’orchestration ne dépend pas de Flowise.

Le Mentor reçoit seulement la demande, les derniers messages de son domaine et une liste fermée d’actions. Laravel construit les URL ; le modèle ne peut ni inventer un lien ni exécuter une action. Une situation terrain conseillée apparaît sur la page de simulation et démarre sur un clic explicite. Le Documentaliste utilise les seuls passages appartenant au compte. Sans passage, aucune génération documentaire n’est tentée ; une réponse sans citation visible valide est remplacée par les extraits retrouvés. La présence d’une citation ne prouve pas, à elle seule, que chaque affirmation est étayée : cette fidélité reste à évaluer pédagogiquement.

L’historique général est chiffré et séparé des échanges de bibliothèque et d’atelier. Une révision atomique empêche les écrasements entre onglets et la restauration d’un échange supprimé pendant une génération. Les échanges généraux expirent après 30 jours d’inactivité par défaut ; la purge horaire existante les supprime. Après une erreur réseau, la saisie reste dans l’interface.

Le coach conserve son déroulé éditorial et sa synthèse dans les mots du professeur. Les simulations conservent leurs personnages, leurs transitions et leurs bilans. Les voix sont facultatives : `start-text.sh` lance le moteur sans Piper ni téléchargement de voix. Quand la voix est désactivée, les commandes d’écoute sont retirées et la simulation reste jouable par écrit.

## Fournisseurs essayés

Le 1er décembre, l’utilisateur a autorisé les essais Google puis Mistral. Les recettes emploient des comptes, documents et situations fictifs. La configuration locale sélectionne Gemini 3.5 Flash-Lite ; les autres fournisseurs ne sont pas sélectionnés. Les valeurs distribuées dans `.env.example` restent désactivées. La clé Mistral est reconnue, mais la génération renvoie HTTP 402 : « You need a subscription to access this API. » Aucun abonnement n’a été activé par l’agent.

Les contrôles automatiques, les rapports fictifs conservés dans `storage/app/private/agent-evaluations/` et les captures sont décrits dans `TESTING.md`. Ils préparent un essai utilisateur ; ils ne qualifient ni une exploitation en production, ni la charge, ni la qualité pédagogique sur des données réelles. MinerU, pgvector et l’indexation en tâche de fond restent des améliorations documentaires à qualifier sur les pièces originales.
