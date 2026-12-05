# Recette du lot initial
50 tests Laravel réussis, 240 assertions, SQLite en mémoire et PHP 8.5. Les quatre tests TeacherProfileTest couvrent la reprise, le nettoyage des années lors du changement de situation, la validation, la propriété des réponses et le refus du compte non vérifié. La suite Fortify couvre notamment la signature, la limitation de connexion et la récupération du compte.

La compilation des assets et tsc --noEmit ont réussi. Le test Chromium à une largeur de 390 px a créé un compte fictif, suivi son lien signé local, saisi une expérience, enregistré un objectif puis rechargé la page pour contrôler la reprise et la largeur de l’écran. Pour le reproduire, démarrer le serveur sur une base locale de recette et utiliser MAIL_MAILER=log. Installer Python Playwright et Chromium (/usr/bin/chromium), puis exécuter python tests/browser/parcours.py. CAP_TEST_URL permet de choisir le port. Le test crée un compte dans la base locale.

## Couverture
| Critère | Vérification ou procédure restante |
|---|---|
| REC-01 | Tests Fortify et parcours navigateur local. Livraison SMTP à valider. |
| REC-02 | Sauvegarde automatique, reprise d’une saisie partielle, erreur réseau et conflit entre onglets vérifiés sous Chromium. Questionnaire administrable à construire. |
| REC-03 | Profil et objectif persistés contrôlés par TeacherProfileTest. Indicateurs de formation à venir. |
| REC-04 à 06 | Créer un geste, publier une capsule privée, interrompre puis reprendre une leçon. À réaliser. |
| REC-07 à 12 | Tester fournisseur autorisé, scénario disponible, transitions, bilan, fidélité des citations et révision humaine. À réaliser. |
| REC-13 | Le parcours actuel utilise exclusivement les formulaires. À contrôler également dans les futurs écrans IA. |
| REC-14 à 19 | Importer un document autorisé, vérifier ses équations, index, recherche et insertion avec citations. À réaliser. |
| REC-20 à 24 | Éditer, compiler, consulter le PDF et vérifier l’isolation et les erreurs. À réaliser. |
| REC-25 | Isolation du profil vérifiée. Étendre les contrôles aux futures ressources privées. |
| REC-26 à 28 | Qualifier matching, rétention et indisponibilité des fournisseurs sur jeux validés. À réaliser. |
| REC-29 | Parcours principal vérifié sur Chromium mobile. Recette visuelle complète et audit WCAG à réaliser. |
| REC-30 | Migrations, assets et exécution locale vérifiés. Qualifier Compose et la restauration sur une machine vierge. |

DiagnosticTest vérifie la version, les choix autorisés, le contrôle d’accès, l’isolation entre comptes, les doubles envois et la correspondance entre choix et conseil. Dans Chromium à 390 px, le parcours a été interrompu par un rechargement après la première réponse, puis achevé jusqu’au bilan et au retour au tableau de bord.

Recette formation et atelier : 53 tests Laravel réussis, 296 assertions. La capsule WebM de test vérifie le téléversement sur disque privé. Les tests couvrent la publication et son retrait, les autorisations, la reprise propre à chaque compte et les conflits de version des fiches. TypeScript et le build passent. Sous Chromium à 390 px, création d’une fiche de révision, édition dans Monaco, enregistrement, rechargement et export du texte ont réussi. Les six modèles livrés ont été compilés par latexmk avec shell escape désactivé. Le compilateur de sources utilisateur en production et la qualification des vidéos réelles restent ouverts.

## Recette du coach réflexif

66 tests Laravel, 445 assertions, SQLite en mémoire. CoachTest couvre la désactivation, le compte non vérifié, le déroulé complet, le chiffrement, le repli sur l’objectif, l’isolation, les conflits de révision, la reformulation locale et ses replis, l’entraînement idempotent, la priorité et la confidentialité des retours d’équipe, ainsi que le contrôle du rôle et de la MFA. `test_coach.py` vérifie le contrat de l’endpoint `/coach` (3 tests, module Piper simulé). PHPStan ne signale aucune erreur nouvelle (19 erreurs antérieures, contre 20 auparavant). TypeScript et le build passent.

Sous Chromium headless (Playwright), sur une base SQLite isolée avec un compte fictif, l’échange complet a été mené à 1280 px puis à 390 px, suivi d’un rechargement. Résultat : aucun débordement horizontal, aucune requête hors origine, synthèse conservée. La page Accompagnement n’a été vérifiée que par les tests de fonctionnalité.

## Recette bibliothèque, atelier et refonte (1er décembre 2026)

81 tests Laravel, 80 réussis, 521 assertions, SQLite en mémoire. L’échec restant (`MentorSimulationTest::test_failed_engine_call_preserves_the_session_and_expired_runs_are_purged`, 201 au lieu de 404) existait avant ces changements. KnowledgeTest (10 tests) couvre le découpage sans coupure d’équation, la conversion Markdown → LaTeX, l’isolation entre comptes, la section retrouvée, l’absence de résultat, le retrait des citations inventées, le repli sur les passages, la conversion en fiche et l’agent de l’atelier. LatexCompileTest (5 tests) compile réellement dans bubblewrap : PDF privé, erreur expliquée à la bonne ligne, `\write18` désactivé, fichier hors du dossier de travail introuvable, élagage des anciens PDF.

`test_rag.py` (3 tests) n’a pas pu être exécuté : l’environnement ne dispose ni de fastapi ni d’`ensurepip`. `engine.py` compile (`py_compile`). PHPStan : 17 erreurs, toutes antérieures (19 avant). TypeScript et le build passent.

Recette visuelle sous Firefox headless (geckodriver), sur une base SQLite isolée avec un compte fictif : accueil, connexion et inscription à 1 440 et 500 px (largeur minimale de Firefox headless), tableau de bord, dépôt d’un cours, question avec citations, conversion en fiche, compilation (5,7 s), insertion par l’agent. Aucun débordement horizontal. Captures dans `docs/apercu/`. La largeur de 390 px reste à vérifier sous Chromium.

FieldScenarioTest (4 tests) vérifie le contrat de la banque (longueurs, voix, émotions, persona), le lancement d’une situation terrain avec carte figée transmise au moteur, les cadres terrain envoyés à la génération et le repli sur la banque quand le moteur échoue ou est arrêté. Suite complète : 85 tests, 84 réussis (seul échec : le test MentorSimulationTest déjà en échec auparavant), 694 assertions. PHPStan : 17 erreurs, toutes antérieures. TypeScript et le build passent.

## Audit de reprise agent et interface (1er décembre 2026)

Validation de l'état de travail existant, sans modification fonctionnelle ni activation de fournisseur. La suite Laravel a été exécutée avec `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, simulation et coach désactivés par environnement, réponses documentaires extractives, embeddings désactivés et `CAP_MENTOR_EXTERNAL_AI_ALLOWED=false`.

- Première exécution dans le bac à sable Codex : 90 tests, 84 réussis, 707 assertions. Les six échecs concernent la compilation réelle LaTeX. Le lancement direct de bubblewrap confirme que cet environnement refuse la création des namespaces (`No permissions to create a new namespace`).
- Après autorisation de sortie du bac à sable Codex, relance de `php artisan test --filter=LatexCompileTest`, toujours sur SQLite en mémoire et sans fournisseur : 7 tests réussis, 39 assertions. L'isolation bubblewrap propre au compilateur est conservée. Aucun échec restant observé sur les tests exécutés ; la suite complète n'a pas été relancée hors du bac à sable.
- `npm run types:check` et `npm run build` réussissent. Le build signale le poids du module de l'éditeur et une résolution différée de `/fonts/manrope.ttf` ; le fichier est présent dans `public/fonts/`.
- Les tests Python ne peuvent pas être collectés avec le Python système : `httpx`, `fastapi` et `pydantic` manquent. L'environnement `services/cap-mentor-engine/.venv` n'est pas installé. Les contrats du moteur ne sont donc pas revalidés par cet audit ; aucun téléchargement ni appel à un modèle n'a été effectué.

Comparaison du code React avec la pièce originale `Cap-Mentor.html` et les captures existantes `docs/apercu/accueil-cap-mission.png` et `docs/apercu/tableau-cap-mission.png`. Aucune nouvelle recette navigateur n'a été menée. Le HTML possède cinq sections de questionnaire ; le backend actuel ne conserve que l'expérience, les années de pratique et l'objectif. Le parcours en quatre étapes demandé reste à définir et à implémenter.

## Agent général raccordé et recette API (1er décembre 2026)

- Recette finale : **104 tests Laravel réussis, 829 assertions**, SQLite en mémoire. Les fournisseurs, drivers génératifs et fonctionnalités activables sont forcés à des valeurs de test dans `phpunit.xml`. Les tests de compilation conservent leur isolation bubblewrap et sont exécutés hors du bac à sable Codex qui bloque les namespaces.
- `AgentTest` ajoute 14 tests : accès vérifié, historique privé chiffré, séparation des comptes et domaines, sources, réponse générée, actions autorisées, aiguillage ambigu, indisponibilité du moteur, conflits de révision, suppression pendant génération, conservation de la bibliothèque et purge. Les réponses documentaires sans source ou citation visible valide reviennent au mode extractif.
- **23 tests Python réussis**, avec appels fournisseurs simulés : personnalités, génération, RAG, coach, scénarios, démarrage sans voix et erreurs de quota/abonnement. Les dépendances du mode écrit sont installées dans la `.venv` du projet. TypeScript et le build réussissent. PHPStan reste en échec avec 18 diagnostics hors des nouveaux composants AgentController, AgentOrchestrator et de la modification AssistantThread ; aucune qualification globale PHPStan n’est revendiquée.
- Essais Google réels avec données fictives : Gemini 2.5 Flash-Lite est listé mais refusé aux nouveaux utilisateurs (404). Gemini 3.5 Flash-Lite réussit 14 cas sur 15 au premier passage complet, le dernier étant interrompu par un quota 429. Un complément ciblé réussit les trois cas fiche LaTeX, question du coach et promesse irréaliste ; les 15 cas distincts ont donc chacun réussi. La médiane des réponses retenues est de 0,724 s sur cette recette unitaire. Ce n’est ni une statistique de charge ni une mesure d’efficacité pédagogique.
- Les essais ont aussi révélé des connexions distantes dépassant le délai local de 3 s. Le délai de connexion du moteur est désormais de 15 s pour un fournisseur hébergé et de 3 s pour un fournisseur local. Les codes quota, modèle inaccessible et abonnement requis sont traités sans afficher de clé.
- Mistral reconnaît la clé et liste Mistral Small 2603. La génération est refusée avec HTTP 402 et le message « You need a subscription to access this API. ». Aucune comparaison pédagogique avec Mistral n’a pu être menée et aucun abonnement n’a été souscrit.
- Parcours réel dans Brave/Chromium via Playwright, avec compte fictif et base SQLite temporaire : connexion, réponse du Mentor, réponse du Documentaliste avec citation, ouverture du passage, reprise après rechargement, coupure réseau sans perte du texte, suppression et largeur 390 px. Une hauteur excessive de la conversation mobile a été corrigée ; la dernière exécution confirme une page de moins de 2 200 px et aucun débordement horizontal. Captures : `docs/apercu/mentor-desktop.png` et `docs/apercu/mentor-mobile.png`.

Les rapports API détaillés sont privés dans `storage/app/private/agent-evaluations/`. La recette navigateur se reproduit avec `services/cap-mentor-engine/.venv/bin/python tests/browser/mentor.py` lorsque le moteur est démarré ; elle appelle réellement le fournisseur et consomme des requêtes. L’application locale répond sur `http://127.0.0.1:8082`, avec `/mentor` protégé par la connexion et la vérification du compte. La voix est désactivée pour les essais écrits. La validation pédagogique humaine reste nécessaire.

## Préparation de MinerU 4

`MineruImportTest|KnowledgeTest` : 15 tests réussis, 91 assertions, SQLite en mémoire, aucun appel fournisseur. Les nouveaux tests vérifient l’invocation stateless de `mineru-kit parse`, le niveau Basic, le mode local CPU, la désactivation de télémétrie, la conservation des formules/tableaux, le nettoyage des fichiers temporaires et l’avertissement en cas de repli. Ces deux nouveaux tests simulent le processus MinerU ; ils ne valent pas recette OCR.

Analyse statique ciblée de `DocumentImporter.php` et `config/knowledge.php` : aucune erreur. Un PDF mathématique natif et sa copie rasterisée sans couche texte ont été préparés dans `/tmp/cap-mineru-validation`, ainsi qu’une copie de la fiche originale du module 3 fournie dans `docs/vi.zip`. Les rendus du PDF natif et de la première page originale ont été inspectés. L’installation de MinerU et le téléchargement des modèles sont encore en cours ; aucune réussite d’extraction réelle MinerU n’est revendiquée à ce stade.

## Extraction réelle MinerU (1er décembre)

MinerU 4.2.3 Basic ONNX sur CPU, modèles officiels vérifiés, dépendances contrôlées par `pip check`. `MineruRealTest` est explicitement opt-in : `CAP_MINERU_REAL_TEST=true`, `CAP_MINERU_TEST_SCAN` et `CAP_MINERU_TEST_ORIGINAL` désignent des copies de recette. Deux tests réels réussissent, 26 assertions, 187,48 s. SQLite en mémoire et stockage de bibliothèque simulé isolent les données ; le processus OCR et le compilateur bubblewrap sont réels. Aucun appel fournisseur. Sans activation explicite, ces deux tests sont ignorés, et ne doivent pas être comptés comme une nouvelle recette OCR réussie.

La copie scannée ne contient aucun texte natif. Le contrôle porte sur le titre/formule retrouvés, l’indexation et la recherche, la conversion en fiche et la compilation PDF ; le deuxième contrôle porte sur la fiche originale de trois pages. Les rendus sources ont été inspectés. Ces échantillons ne qualifient pas tous les documents mathématiques possibles.

## Parcours de formation original et nouveau dashboard

`TrainingTest|TrainingCurriculumTest` : 8 tests réussis, 176 assertions. Contrôles sur SQLite en mémoire : contenus privés, retrait, reprise propre au compte, absence de corrigé avant soumission, refus de tous les accès directs à un module verrouillé, score serveur 60/80 %, données invalides et version périmée, accès durable après échec et nouvelle version, séparation des comptes, complétion vidéo/lecture idempotente et retrait des lectures associées à une capsule retirée. La recette a révélé l’en-tête public ajouté par défaut aux réponses binaires ; les vidéos et PDF imposent désormais `private, no-store`.

PHPStan ciblé : aucune erreur sur TrainingCourse, TrainingCurriculumController et ImportTraining. TypeScript et compilation des assets réussissent avant ajout du lecteur PDF autonome ; leur validation finale est consignée à la suite.

`services/cap-mentor-engine/.venv/bin/python tests/browser/training.py` emploie Brave, une base SQLite temporaire et les médias originaux privés. Première recette réussie : dashboard, sauvegarde/reprise du profil, 12 vidéos/15 lectures, lecture MP4 réelle, complétion, refus du média suivant, échec puis réussite au quiz, déblocage, accès conservés, réimport sans doublons/perte d’acquis, navigation mobile et absence de débordement à 390 px. Aucun appel fournisseur. L’iframe PDF native n’affichant pas le document sous Brave headless, un lecteur local est ajouté et sera requalifié avant livraison.

### Validation complète des médias et bilan de la suite

La recette complète `tests/browser/training.py` réussit ensuite avec le lecteur PDF.js : les **12 MP4** chargent leurs métadonnées dans le navigateur, la première capsule est réellement lue et reprise, les **15 PDF originaux** sont rendus sur canvas sans erreur de page, et les **5 quiz** sont validés dans l’ordre. Le premier quiz couvre aussi un échec et une panne réseau avec conservation des cinq choix. Le réimport conserve les 12 capsules, 15 lectures, 5 quiz et les résultats. Le rendu mobile à 390 px et le zoom du lecteur ne débordent pas de la page. Le contrôle des métadonnées des autres vidéos ne prétend pas remplacer le visionnage intégral de leurs séquences.

Suite PHP complète finale : **114 tests recensés, 112 réussis, 2 ignorés, 976 assertions**, SQLite en mémoire, fournisseurs désactivés. Les deux ignorés sont les tests MinerU réels, qualifiés séparément ci-dessus. Analyse statique ciblée des nouveaux services/contrôleur/commande : 0 erreur. TypeScript, lint ciblé des huit composants/pages modifiés et build réussissent. Les avertissements connus du build concernent le poids de Monaco et la résolution différée de Manrope, dont le chargement local est confirmé dans le navigateur.

Les captures sont dans `docs/apercu/dashboard-desktop.png`, `dashboard-mobile.png`, `formation-desktop.png`, `formation-video.png`, `formation-reading.png`, `formation-quiz-result.png`, `formation-quiz-mobile.png`, `formation-video-mobile.png` et `formation-reading-mobile.png`. Les captures pleine page sont prises après retour en haut pour ne pas déplacer artificiellement les éléments fixes. `--smoke` reprend le trajet critique sans repasser les 27 médias ni les quatre derniers quiz.

Contrôle ciblé final `tests/browser/training.py --smoke` réussi après les derniers ajustements : pagination PDF (page 1 → 2 → 1), affichage durable de la réussite quand le professeur recommence le quiz, enregistrement vidéo, rechargement, gestion de la coupure réseau et affichages 1440/390 px. Les libellés du dashboard distinguent les leçons du catalogue des modules débloqués et la navigation nomme les simulations sans promettre la voix. Le moteur répond au contrôle de santé avec Gemini sélectionné et voix désactivée ; ce contrôle ne consomme aucune génération.

## Fiche ouverte et demande générique dans l’atelier (2 décembre)

Correction de la sélection du contexte dans Assistant.php et WorkshopController.php. La fiche ouverte, y compris ses modifications non enregistrées, fournit jusqu’à trois passages explicitement nommés « Fiche ouverte ». Les identifiants documentaires sont nuls pour ces passages. Si le client omet la source, la dernière version enregistrée est utilisée. Une source limitée au préambule conserve la recherche documentaire existante. Le mode extractif précise que la rédaction de nouveaux exercices exige un modèle de génération opérationnel.

KnowledgeTest réussit avec 14 tests et 81 assertions sur SQLite en mémoire. Le nouveau cas reproduit « Propose trois exercices gradués » sans bibliothèque et vérifie la prise en compte du contenu non enregistré. TypeScript, Pint ciblé, git diff --check et build réussissent. Le fournisseur courant est llama.cpp et le driver documentaire reste extractif. Aucun fournisseur n’a été activé par cette correction. La rédaction effective de nouveaux exercices reste à qualifier lorsque le modèle est opérationnel.

## Vérification API, voix et configuration courante (2 décembre)

Essais réels autorisés sur données fictives avec Gemini 3.5 Flash-Lite. Premier passage : 7 réussites, puis échec 502 de réponse structurée sur document_sources, arrêt de la recette à 8 cas sur 15 prévus. Reprise ciblée des huit cas restants : 8/8 réussis. Les quinze cas distincts ont donc réussi en deux passages, avec un incident de format. Couverture moteur : aiguillage, mentor, RAG avec/sans preuves, extrait LaTeX, coach, génération de scénario et trois réactions de simulation. Rapports privés verification-2dec.json et verification-2dec-suite.json.

Mistral Small 2603 refuse toujours la génération avec HTTP 402, abonnement requis. Hugging Face whoami-v2 répond HTTP 200. Autres clés vérifiées pour présence uniquement : OpenAI, Anthropic, Groq et xAI absentes. Aucune valeur secrète affichée.

Configuration réellement utilisée par Laravel : mentor scripted, routage rules, coach scripted, réponses documentaires extractive, embeddings none, simulation activée. Laravel indique voice_enabled=true mais le moteur start-text.sh force la voix à false et ne charge aucune voix Piper. Le paquet Piper est absent de la venv du moteur. Le service d’adaptation répond sur 8765, fournisseur llama.cpp, nom de modèle qwen2.5:1.5b par défaut. Aucun serveur d’inférence ne répond sur 8081. Les essais Google isolés ne modifient pas cette configuration. L’interface de simulation accepte du texte et possède la restitution audio des personnages ; la capture/transcription micro n’est pas implémentée.

Le diagnostic v1 stocke trois réponses et leurs conseils éditoriaux. Il alimente le bilan et le compteur du dashboard. Aucun raccordement direct des diagnostic_answers au choix automatique des scénarios n’a été trouvé dans les services actuels.

Le 2 décembre, après rétablissement des services : 40 tests PHP ciblés (Agent, Coach, MentorSimulation, Knowledge), 308 assertions sur SQLite mémoire ; 23 tests unitaires Python sans fournisseur. `tests/browser/mentor.py` valide sur SQLite temporaire le fournisseur réel et la lecture audio réelle : WAV RIFF, promesse native play() résolue, ouverture puis réponse de Nadia. Cette recette consomme des appels au fournisseur actif et nécessite son autorisation ; elle n’est pas un test hors ligne. Commande locale : `services/cap-mentor-engine/.venv/bin/python tests/browser/mentor.py`.

Administration/EEF : tests/Feature/AdminFeedbackTest.php et EefTest.php couvrent droits/MFA, encodages, dates, correspondances ambiguës, idempotence, chiffrement, approbation, recherche bilingue, abstention, pannes/réponses vides/citations invalides, pages et versions de PDF. Recettes browser/admin-feedback.py et browser/eef.py sur bases temporaires. La recette EEF ne copie de la base locale que les deux tables du corpus commun, aucun compte ou retour. Le fournisseur est simulé dans les tests PHP et désactivé dans ces recettes navigateur ; les deux appels réels Gemini ont été vérifiés séparément avec des questions fictives et le corpus EEF fourni. Suite finale du 3 décembre : 133 réussites, 2 tests OCR optionnels ignorés, 1 125 assertions.

Connexion Google : tests/Feature/Auth/GoogleAuthTest.php couvre les flux Google simulés et le vrai contrôle de state Socialite avant tout appel réseau. tests/browser/google.py vérifie l’interface en l’absence d’identifiants OAuth. Suite du lot : 151 réussites, 2 tests OCR optionnels ignorés, 1 256 assertions. Un vrai aller-retour Google reste à tester après configuration du client OAuth Web ; ne pas confondre la validation simulée avec une connexion externe réussie.

## Identifiants feedback et démonstration — 3 décembre

Tests réels du lot : suite PHP complète 158 exécutés / 156 réussites / 2 tests OCR optionnels ignorés / 1 315 assertions, puis après ajustements du manifeste et du sélecteur de fichier 13 tests ciblés / 133 assertions réussis. Pint des fichiers PHP concernés, TypeScript et build réussis. Les tests ciblés couvrent génération ODS répétable et lots de 1 000 lignes, conservation des commentaires sans inventer date/note, préservation des zéros initiaux, mémorisation après confirmation, non-réaffectation, séparation fictif/réel, refus des comptes non vérifiés, refus de génération en production et téléchargements soumis au rôle/MFA et au manifeste.

Recette reproductible : services/cap-mentor-engine/.venv/bin/python tests/browser/feedback-demo.py. Base SQLite et comptes temporaires ; MFA réel du compte de recette, import, dédoublonnage et validation, badge fictif, association externe et reconnaissance au réimport. 390/1 440 px, aucune erreur JavaScript ou requête externe. Vérification de la véritable source ODS locale : 2 862 commentaires, trois lots (1 000 / 1 000 / 862), trois comptes fictifs et aucune ligne invalide pour le lecteur CSV. Aucun test de calcul de fidélisation dans ce lot.


## Microphone — 4 décembre

`tests/Feature/SimulationMicrophoneTest.php` avec `MentorSimulationTest` : 5 tests, 62 assertions, SQLite mémoire. `services/cap-mentor-engine/.venv/bin/python -m unittest discover -s services/cap-mentor-engine -p 'test_*.py'` : 26 tests réussis. Les appels STT sont simulés pour ces tests, dont nettoyage de fichiers et rejet des formats/durées invalides ; la STT est désactivée par défaut dans phpunit.xml.

Recette réelle : `CAP_TEST_MIC_AUDIO=/chemin/phrase-francaise-16k.wav services/cap-mentor-engine/.venv/bin/python tests/browser/microphone.py`. Nécessite le moteur local démarré, Piper et Whisper installés ; SQLite temporaire, compte fictif, aucune génération LLM. Une phrase française avec silence initial/final alimente le faux périphérique Chromium ; Silero et Whisper sont réels. Vérifie interruption média, texte conservé dans brouillon, micro libéré après dictée/navigation, refus d’autorisation dans un navigateur séparé sans --use-fake-ui-for-media-stream, affichage 390 px et absence de requêtes navigateur externes. Cette dernière option contourne getUserMedia même si la permission CDP paraît refusée, d’où le navigateur séparé. Ne valide pas un microphone physique ni l’écho acoustique réel. Recette réussie, capture docs/apercu/microphone-mobile.png inspectée.

Régression du 4 décembre : la recette microphone couvre désormais le masquage de l’onglet pendant une transcription réelle (résultat conservé), le niveau reçu, une tonalité non validée par Silero avec arrêt manuel (réponse STT simulée pour ce seul cas), et une piste muette avec message explicite sans upload. Le faux micro est ouvert après chargement du modèle pour ne pas perdre le début du WAV de test. Recette finale réussie.

Régression fidélité française : recette finale réussie avec pause sans soumission, fin explicite, FormData de langue fr observée alors que document.lang=en, lecture réelle de la prise blob et arrêt du personnage avant capture. Benchmark Piper→Whisper réel sur trois phrases : Coucou exact, deux phrases longues avec contenu conservé et quelques erreurs d’accord/ponctuation, 15,59–18,22 secondes. Les essais synthétiques ne remplacent pas la vérification de la voix et du microphone réels.

Mode professeur écrit : 6 tests PHP ciblés / 64 assertions sur SQLite mémoire. tests/browser/text-simulation.py : moteur conversation/voix simulé, persistance réelle d’un échange, absence de getUserMedia/énumération/transcription malgré ancien flag STT=true, bureau et 390 px sans erreur JS. Recette réussie et capture inspectée. Moteur réel /transcribe désactivé (503), services et /login HTTP 200 vérifiés. Les anciennes recettes vocales restent historiques et nécessitent un mode vocal explicitement configuré pour la recherche ; elles ne décrivent plus le parcours utilisateur actif.

## Groupe PPO — 4 décembre

`DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test` : 161 réussites, 2 ignorés OCR, 1 351 assertions, 48,115 s. Suite Python moteur : 32 tests réussis. Tests groupe : masques, bornes, contrat de l’artefact, absence de gains de compréhension fabriqués par la décision, authentification, désactivation, destinataire, aller-retour des états d’attente, chiffrement, propriétaire, révisions et voix.

`services/cap-mentor-engine/.venv/bin/python tests/browser/group.py` : SQLite temporaire, textes fictifs, moteur/PPO/Gemini/Piper réels, trois échanges, erreur réseau et conservation du brouillon, reprise, bilan, affichage bureau/390 px et absence de microphone. Consomme quelques appels au fournisseur déjà autorisé. Lecture initiale vérifiée avant le rechargement ; les compteurs navigateur sont remis à zéro lors de celui-ci. Captures docs/apercu/groupe-rl-{desktop,mobile}.png inspectées.

Entraînement et évaluation séparés : voir GROUP_RL.md. Rapport privé group-policy-addressed/evaluation.json : 200 épisodes de test distincts, moyenne PPO 9,814 / référence 8,585, zéro action invalide. Ce benchmark ne valide pas l’efficacité pédagogique réelle.
