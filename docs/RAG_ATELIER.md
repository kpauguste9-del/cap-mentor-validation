# Bibliothèque, agent documentaire et atelier LaTeX

## Référence
La chaîne suit la vidéo Grafikart « Comprendre le RAG, adapter l’IA à ses documents » (https://grafikart.fr/tutoriels/rag-ia-2352) : découper par idée, représenter chaque passage, retrouver les plus proches de la question avec un seuil, puis répondre à partir de ces seuls passages en affichant leurs sources. La vidéo elle-même n’a pas pu être visionnée depuis l’environnement de développement ; seule la page du tutoriel a été lue. L’interface de l’agent est donc une proposition à confronter à la vidéo.

## Chaîne
1. **Import** (`DocumentImporter`). `.md`, `.txt`, `.tex` (préambule retiré, sections en titres), archive `.zip` produite par MinerU (le plus gros `.md`), ou `.pdf`. Un PDF passe par MinerU si `CAP_MINERU_BINARY` pointe vers la CLI. Pour MinerU 4 : `mineru-kit parse fichier.pdf -o sortie.md --tier basic`. `CAP_MINERU_CLI=legacy` conserve l’ancienne commande. Sans extracteur MinerU prêt, `pdftotext` est utilisé et l’interface prévient que les équations peuvent être perdues.
2. **Découpage** (`Chunker`). Les titres Markdown bornent les passages (≈ 1 100 caractères) et sont conservés comme contexte (« Analyse › Dérivée d’un produit »). Les blocs `$$…$$`, `\[…\]`, environnements `\begin…\end`, tableaux HTML et blocs de code ne sont jamais coupés.
3. **Représentation** (`Terms`, `KnowledgeBase::index`). Termes sans accents ni mots vides, racine grossière, titre compté double. Vecteurs en plus si `CAP_RAG_EMBEDDINGS=local` (endpoint `/embed` du moteur, Ollama ou llama.cpp uniquement).
4. **Recherche hybride**. BM25 sur les passages du seul propriétaire, cosinus si des vecteurs existent (similarité < 0,35 ignorée), fusion par rang réciproque normalisée, seuil `CAP_RAG_THRESHOLD`, cinq passages au plus.
5. **Réponse** (`Assistant`). `extractive` (défaut) : les passages sont cités tels quels, numérotés. `local` : le moteur rédige à partir des passages numérotés ; Laravel retire toute citation `[n]` qui ne correspond à aucun passage fourni et retombe sur le mode extractif si le moteur échoue. Les passages et l’historique sont transmis comme données, jamais comme instructions.

## Interface
Bibliothèque en trois colonnes : documents (dépôt, filtre de portée, conversion en fiche), conversation, sources de la réponse. Chaque pastille `[n]` ouvre le passage exact. Les formules sont rendues par KaTeX 0.16.29 (`trust: false`, `maxExpand: 200`). Sous 1 024 px, les trois colonnes deviennent des onglets.

Atelier : éditeur Monaco (coloration LaTeX aux couleurs Cap Mission) à gauche ; à droite, onglets Aperçu PDF, Agent et Journal. Ctrl+S enregistre une version, Ctrl+Entrée compile la saisie courante. L’agent propose un extrait LaTeX que « Insérer dans la fiche » place au curseur (ou avant `\end{document}`). Après un échec, les erreurs sont surlignées dans l’éditeur et expliquées en français (`LogReader`), sans modèle ; « Demander à l’agent de corriger » transmet le journal.

## Compilation isolée
`Compiler` lance `latexmk -no-shell-escape -halt-on-error` dans bubblewrap : `/usr` et `/etc` en lecture seule, `/tmp` vide, dossier de travail seul en écriture, `--unshare-all` (aucun réseau), `--clearenv`, `openin_any=p`, `openout_any=p`, `ulimit` mémoire 1 Go et fichiers 64 Mo, 45 s maximum. Sans bubblewrap, la compilation est refusée (503). Les PDF sont privés et seuls les trois derniers sont gardés par fiche.

## Restes à faire
- Étendre les échantillons de qualification de MinerU : le mode Basic ONNX est maintenant installé, vérifié et activé localement après deux tests réels réussis (scan mathématique et fiche originale).
- Indexer en tâche de fond pour les PDF longs (l’indexation est actuellement synchrone).
- Passer les vecteurs sur pgvector et évaluer recherche hybride, seuil et modèle d’embeddings sur des questions réelles.
- Étendre l’évaluation de la rédaction et de la fidélité sémantique des citations. Gemini est autorisé pour les essais locaux ; la configuration distribuée reste extractive sans fournisseur.
- Importer les images extraites par MinerU (aujourd’hui signalées par un commentaire).

## Installation locale MinerU 4

L’environnement `services/mineru/.venv` contient MinerU 4.2.3, indépendamment de celui du moteur conversationnel. Les dépendances sont épinglées dans `requirements.lock.txt`. La clé Hugging Face se renseigne dans le `.env` sous `HF_TOKEN` ; elle est lue seulement par les outils de téléchargement, sans être affichée.

`install.py --detach` installe les paquets avec un cache privé. `prepare.py --detach` attend la fin de cette installation, télécharge les modèles Basic ONNX, puis lance leur vérification officielle. Sur cette connexion, Xet ne progressait pas ; le transfert HTTPS est utilisé. `fast_models.py --detach` peut reprendre les gros fichiers par blocs avec six connexions au maximum ; chaque fichier est contrôlé par SHA-256 avant d’être remis au téléchargeur et au vérificateur officiels MinerU. Aucun marqueur de disponibilité n’est créé artificiellement.

Lors de l’import, le traitement est stateless, local, hors ligne et sans télémétrie. Les modèles doivent donc être prêts avant de renseigner `CAP_MINERU_BINARY`. `CAP_MINERU_HOME` désigne leur répertoire privé, `CAP_MINERU_TIER=basic` le niveau d’extraction. Le téléchargement est une opération de préparation distincte, sans PDF transmis.

La recette réelle et ses limites sont décrites dans `TESTING.md`. La recherche locale reste BM25 sans embeddings dans la configuration de test utilisateur. MinerU préserve mieux la structure d’un PDF ; cela ne transforme pas les résultats RAG en réponses garanties exactes.
