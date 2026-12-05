# Scénarios adaptatifs

Depuis un bilan, **Générer une situation** propose un exercice. Le professeur voit le contexte et le geste à travailler avant de choisir **Lancer cette situation**. Il peut également revenir au catalogue. Chaque bilan conserve une seule proposition. Son lancement est idempotent et la simulation démarre avec un instantané de la fiche.

Laravel choisit le premier critère sans citation dans le bilan. Si des citations existent pour tous les critères, le moteur approfondit la compétence du scénario joué ou la prochaine étape concrète. L’absence de citation sert d’indice pour choisir un exercice, sans conclure à une absence de compétence. Le moteur reçoit un identifiant de critère, un cadrage et jusqu’à trois titres fictifs récemment proposés. Le verbatim et l’identité du professeur restent dans Laravel pendant la génération de la fiche.

FastAPI et Pydantic encadrent la génération avec le modèle local. La compétence, le comportement général du parent, la voix et le geste observable sont contrôlés côté serveur. Le modèle rédige le titre, le contexte et l’ouverture à partir d’un cadre choisi parmi plusieurs possibilités. Laravel écarte les titres ou descriptions identiques après normalisation dans l’historique récent du professeur et vérifie la voix et le critère. Cette vérification ne détecte pas toutes les reformulations d’un même scénario.

En jeu, le serveur utilise l’instantané pour la conversation et le bilan. L’adaptateur génère les répliques, puis Piper produit le WAV. Après deux générations qui répètent une réplique, l’adaptateur essaie une question de clarification liée à la compétence, parmi des formulations éditoriales. Les propositions et les fiches sont chiffrées et supprimées à l’expiration de leur simulation. Le catalogue et les scénarios existants continuent d’utiliser leur configuration initiale.

La première version génère des scènes à un interlocuteur de type parent. Les scènes générées à plusieurs voix, la recherche sémantique de doublons et la validation pédagogique sur des cas réels restent à qualifier. La recette utilise SQLite et le socle FastAPI, llama.cpp, Qwen2.5-1.5B et Piper. La migration utilise des colonnes portables. PostgreSQL n’a pas été validé sur ce banc.

## Recette locale

Deux comptes fictifs avec deux bilans de départ différents ont généré puis joué chacun une situation jusqu’au nouveau bilan dans Chromium. Un bilan ciblait l’écoute et la reformulation, l’autre une prochaine étape concrète. Les deux parcours ont repris la fiche après rechargement. Les 57 tests Laravel, la compilation Vite, TypeScript et le test de repli Python passent.
