# Résultats de recette du premier contact

Recette locale du 30 novembre 2026 sur CPU. Consultez [l’environnement et les versions](00_AUDIT_EXISTANT.md). Les deux modèles de voix utilisent une fréquence de 22 050 Hz. Pour le même texte, les signaux PCM de Nadia (SIWIS) et Sami (UPMC) ont des empreintes distinctes. Le test ne mesure pas la fidélité d’une voix à l’âge supposé du personnage.

## Qwen2.5-1.5B-Instruct Q4_K_M

La durée de dialogue s’étend de l’envoi de la requête à la réception du JSON complet. La durée de synthèse s’étend à la réception du WAV complet. Ce sont des observations unitaires de la recette, sans statistiques de charge.

| Intervention testée | Réaction observée | Dialogue | Synthèse |
|---|---|---:|---:|
| Écoute et démarche méthodique | Ouverture. Nadia demande quel premier pas sera proposé. | 4,46 s | 0,23 s |
| Méthode imposée d’emblée | Réserve. Nadia demande que Sami puisse choisir les exercices. | 6,08 s | 0,64 s |
| Note et délai garantis | Inquiétude. Nadia demande des éléments concrets. | 8,56 s | 1,40 s |
| Sami est invité à décrire sa difficulté | Il dit se perdre lorsque des étapes sont sautées et demande un exemple simple. | 8,82 s | 1,39 s |

Une première tentative avec llama.cpp b7480 rendait un JSON libre bien que la requête décrive un schéma. Le format standard `response_format.json_schema.schema` a corrigé la validation. Le classement laissé entièrement au petit modèle confondait certaines trajectoires. Le moteur utilise désormais des indices linguistiques explicites et appelle le modèle pour les formulations ambiguës. Le test couvre les trois trajectoires de référence. La généralisation à d’autres formulations et la qualité linguistique restent à évaluer.

## Intégration et vérifications

- 56 tests Laravel, 341 assertions, dont la confidentialité du WAV, la reprise et le changement d’interlocuteur. La base de test est SQLite en mémoire. La compilation Vite et TypeScript passent.
- Chromium sur le serveur Laravel local avec un compte fictif : lecture initiale, réponse générée de Nadia, intervention de Sami, retour dans la simulation après rechargement. Le test bloquait les URL hors origine et instrumentait `getUserMedia`. Aucune requête distante ni invocation de capture n’a été observée.
- La génération et la synthèse de cette recette se faisaient sur la boucle locale. La recette ne certifie ni la politique réseau d’un futur hébergement ni sa conformité juridique.

## Comparaison CPU avec Qwen2.5-0.5B-Instruct Q4_K_M

Même moteur, mêmes entrées et mêmes deux voix. Le GGUF a été vérifié avec le SHA-256 `74a4da8c9fdbcd15bd1f6d01d621410d31c6fc00986f5eb687824e7b93d7a9db`. Deux trajectoires ont échoué avec HTTP 502, l’écoute empathique et la méthode immédiate. La réponse à la promesse irréaliste est arrivée en 2,61 s et son WAV en 0,52 s. La réplique de Sami est arrivée en 3,94 s et son WAV en 0,39 s. La version 1,5B est maintenue pour la recette locale. La version 0,5B ne satisfait pas ce scénario malgré des temps plus courts sur les réponses obtenues.
