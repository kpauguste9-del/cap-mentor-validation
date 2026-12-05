# Technologies retenues

| Domaine | Choix | Raison |
|---|---|---|
| Socle | Laravel 13, Fortify (MFA, passkeys), Inertia 3, React 19, TypeScript, Tailwind 4, shadcn | Un seul dépôt et une seule session. Le contrôle d’accès, le CSRF, le chiffrement et les révisions restent dans Laravel. |
| Conversation | Message Scroller et Message de shadcn (`@shadcn/react` 0.3.1) | Composant demandé. Il gère l’ancrage sur le dernier message, le bouton de retour en bas et le défilement accessible. |
| Coach réflexif | Déroulé déterministe dans Laravel, miroir de gestes configurable, reformulation facultative par modèle local | Il pose de bonnes questions sans évaluer le professeur. Il reste reproductible, testable et utilisable sans fournisseur. |
| Simulation | FastAPI et Pydantic sur la boucle locale, llama.cpp ou Ollama, Qwen2.5-1.5B, voix Piper | Elle est déjà mesurée et ne fait aucune sortie réseau. Les sorties JSON sont validées par schéma. |
| Retours d’équipe | Table chiffrée, porte `mentor-feedback` avec rôle et MFA | Les retours orientent la génération de scénarios sans jamais être lus par le professeur. |
| Bibliothèque et RAG (lot 5) | PostgreSQL, pgvector et recherche plein texte, fusion RRF, embeddings Qwen3 locaux, files Laravel avec Redis et Horizon | La recherche hybride retrouve à la fois les termes exacts (notions, niveaux) et les formulations proches. Chaque extrait garde sa source pour la citation. |
| Extraction (lot 5) | MinerU dans un conteneur dédié, sorties Markdown et LaTeX des formules | Il conserve les équations et la structure des manuels et sites autorisés. |
| Fiches LaTeX (lot 6) | Monaco (déjà en place), latexmk et LuaLaTeX dans un conteneur sans réseau, avec shell escape désactivé et limites de ressources | La compilation des sources des enseignants doit être isolée. `beautybook` est présent dans la TeX Live locale. `profcollege` et `proflycee` sont sur le CTAN, mais pas encore dans l’image. |
| Assistant de l’atelier (lot 6) | Panneau Message Scroller à côté de Monaco, rappels issus du même miroir, extraits RAG cités | Il réutilise le même socle que le coach. |
| Temps réel (plus tard) | Laravel Reverb pour diffuser la génération | À ajouter lorsque la latence du modèle le justifiera. |
| Fournisseur hébergé (plus tard) | Laravel AI SDK derrière l’interface `MentorEngine` | Il permet de changer de fournisseur sans toucher aux contrôleurs. Il reste désactivé jusqu’à l’autorisation juridique (loi 09-08, CNDP). |
