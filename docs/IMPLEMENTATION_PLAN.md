# Plan d’implémentation

## Pilote d'évaluation du parcours adaptatif — 4 décembre

- [x] Définir trois compétences, deux situations fictives comparables par compétence et douze critères observables dans `docs/PILOTE_EVALUATION_PARCOURS.md`.
- [x] Définir une cotation humaine 0–2, les données minimales et les statistiques à examiner sans utiliser la récompense RL comme note d'enseignant.
- [ ] Faire relire les situations et les critères à partir des fiches originales et du référentiel pédagogique retenu ; vérifier l'accord entre évaluateurs et la comparabilité des formes A/B.
- [ ] Décider du protocole de pilote avant de relier ces résultats aux recommandations de parcours.

Le dépôt initial contient le mandat et deux PDF. Les écrans 1 à 4 décrivent le tableau de bord, la formation, l’entraînement et la bibliothèque. Les écrans 5 à 10 décrivent l’accueil, le compte et le diagnostic. Les écrans 11 à 15 étendent la vision au mentorat, aux classes et aux établissements. Les chiffres des maquettes sont illustratifs.

1. Initialiser Laravel, Fortify, React, Inertia et le système de styles. Vérifier inscription, vérification signée, récupération et accès privé.
2. Persister le questionnaire et la recommandation initiale. Tester la reprise, les changements de choix et l’isolation entre comptes.
3. Ajouter référentiel versionné, administration et leçons privées. Tester publication et reprise avec une capsule autorisée.
4. Construire coach, scénarios et transitions, puis évaluation avec citations contrôlées et revue humaine.
5. Importer et segmenter le corpus autorisé, indexer avec Qwen et évaluer la recherche hybride sur pgvector.
6. Développer les projets LaTeX versionnés et la compilation asynchrone en environnement isolé.
7. Introduire les preuves de compétences, le matching explicable et les cohortes de rétention.
8. Qualifier chaque parcours sur téléphone et ordinateur, tester les restaurations, les contrats fournisseurs et la charge avant déploiement.

## Livraison locale du 1er décembre : suite logique exécutée

- Agent écrit raccordé et testé avec le fournisseur Google autorisé ; Mistral génération bloquée par son API (402).
- MinerU Basic ONNX installé et qualifié sur scan et fiche originale.
- Dashboard adapté à la composition du HTML original avec illustrations fournies et données réelles.
- Capsules originales, lectures associées et quiz versionnés intégrés : programme, reprise, progression privée, déblocage permanent après réussite.
- Recette sur bases isolées, navigateur bureau/téléphone et contrôles des médias originaux.

Après les corrections de recette utilisateur : compléter les médias des modules 4 à 7, relire les 25 questions, ajouter les sous-titres manquants sans inventer de transcription, puis étendre l’évaluation RAG sur un jeu de questions métier. Les étapes pgvector, indexation asynchrone et qualification de production restent distinctes de la disponibilité locale. Le questionnaire d’entrée en quatre étapes nécessite toujours un lot de persistance et d’interface complet.

## Lot langue de l’interface — 2 décembre

- [x] Sélecteur quatre langues, persistance, accueil et authentification.
- [x] Catalogues locaux et adaptation RTL du dashboard/menu.
- [x] TypeScript, lint, build et tests PHP sur base isolée.
- [x] Recette navigateur quatre langues, navigation et 390/1440 px.
- [ ] Relecture linguistique métier des catalogues, notamment darija ; traduction des messages serveur et contenus pédagogiques dans un lot distinct si souhaitée.

## Rétablissement agent et voix — validé le 2 décembre

- [x] Diagnostiquer la configuration effective et l’absence du serveur local Qwen.
- [x] Raccorder mentor, coach et RAG à Google autorisé, vérifier les sorties réelles.
- [x] Activer Piper local et supprimer la dépendance de voix au checkout VTuber.
- [x] Installer les services utilisateur web/moteur et vérifier leur état.
- [x] Recette navigateur réelle avec lecture audio et tests isolés PHP/Python.

## Activation du modèle depuis l’application

- [x] Bouton dans l’en-tête et état du moteur/voix.
- [x] Route d’activation authentifiée, commande fixe et option désactivée par défaut.
- [x] Traductions, mobile et RTL.
- [x] Tests isolés et arrêt/redémarrage réel depuis le navigateur.

## Correctif ProfCollege

- [x] Reproduire le PDF sans figure et identifier pdfLaTeX/MetaPost.
- [x] Détecter ProfCollege et sélectionner LuaLaTeX.
- [x] Préparer puis isoler les caches de polices et appliquer les limites shell.
- [x] Tester le cas 2517, la compilation ordinaire et l’isolation Lua ; inspecter le rendu réel.

## Administration CSV et contexte EEF — 3 décembre

- [x] Espace administrateur protégé par rôle, vérification et MFA.
- [x] Nettoyage CSV français, aperçu et identification des professeurs, dédoublonnage et stockage chiffré.
- [x] Validation explicite des retours vers l’accompagnement existant.
- [x] Inventaire EEF et indexation des sept originaux, dont un document OCR.
- [x] Mentor fondé sur EEF, citations/pages/scores BM25, repli sans Gemini et abstention.
- [x] Tests isolés, recette réelle Gemini et navigateur bureau/téléphone.
- [ ] Attribuer le rôle administrateur au compte désigné par l’utilisateur ; email encore attendu.

Extension possible, non réalisée : embeddings multilingues dédiés en complément de BM25 et évaluation pédagogique sur un corpus de questions plus large. Qwen n’a pas calculé d’embeddings dans cette livraison.

## Connexion autonome et e-mails

- [x] Diagnostiquer MAIL_MAILER=log et l’absence d’identifiants d’envoi.
- [x] Préparer SMTP Gmail, URL locale correcte, notifications françaises et erreurs explicites.
- [x] Empêcher les nouveaux liens d’authentification dans le journal.
- [x] Attribution du rôle aux adresses désignées après validation réelle, MFA maintenu.
- [x] Tests ciblés d’authentification sur base isolée.
- [ ] Mot de passe d’application à saisir par l’utilisateur dans MAIL_PASSWORD.
- [ ] Envoi réel, réception, inscription/validation et configuration MFA de l’utilisateur.

## Connexion Google

- [x] Routes OAuth, bouton connexion/inscription et association depuis les paramètres.
- [x] Protection state, email vérifié, identité unique et MFA conservé.
- [x] Confirmation des opérations sensibles avec le compte Google lié.
- [x] Migration, tests isolés et recette d’affichage bureau/mobile.
- [ ] Créer/renseigner le client OAuth Web Google et tester la connexion réelle.

## Vidéo de démonstration pour ordinateur — 3 décembre

- [x] Parcours horizontal, données fictives et base temporaire ; aucun compte personnel filmé.
- [x] Préparer capture navigateur et encodeur compatibles avec la machine.
- [x] Enregistrer les parcours réels avec titres français, sans voix.
- [x] Exporter un MP4 16:9, vérifier décodage, résolution, absence de piste audio et images clés.

## Identités des feedbacks et démonstration — 3 décembre

- [x] Relire l’import existant après la fin du travail de l’autre terminal.
- [x] Ajouter identifiant externe et marquage fictif, avec migration additive.
- [x] Préparer trois enseignants fictifs et 2 862 commentaires en trois lots privés compatibles avec l’import administrateur.
- [x] Mémoriser les associations aux comptes réels après confirmation et refuser les réaffectations contradictoires.
- [x] Vérifier sur SQLite mémoire et en navigateur avec MFA, ordinateur et mobile ; compiler les assets.
- [x] Sauvegarder SQLite locale, appliquer uniquement la migration dédiée et préparer les lots.
- [ ] Terminer la vérification et la MFA du compte administrateur local ; aucun compte ne remplit actuellement les trois conditions d’accès.

Calcul de fidélisation, distinction des motifs de départ et adaptation du parcours selon ces indicateurs restent un lot distinct. Mode d’emploi : FEEDBACK_DEMO.md.

## Microphone et Silero — 4 décembre

- [x] Installer Silero VAD navigateur et transcription Whisper locale.
- [x] Protéger le transfert audio par session, propriété de simulation et limites.
- [x] Ajouter dictée, interruption audio, arrêt du micro et erreurs explicites.
- [x] Tester backend/base isolée, détection réelle, transcription réelle et interface ; compiler et documenter les limites.

## Simulation de groupe et apprentissage — étapes distinctes du microphone

- [ ] Participants multiples avec identité, état individuel et historique partagé.
- [ ] Coordinateur de groupe explicite et bilan sur la gestion de la participation.
- [ ] Environnement Gymnasium avec actions/observations/récompenses documentées.
- [ ] Politique PPO entraînée et comparée à la coordination de référence sur des scénarios non vus.

Aucun modèle de renforcement n’est actuellement entraîné ou activé. Silero VAD ne réalise pas cet apprentissage.

## Correction de dictée sans résultat — 4 décembre

- [x] Conserver une transcription en cours lors d’un passage à un autre onglet, tout en arrêtant une capture active.
- [x] Afficher le niveau du microphone et garantir une fin de dictée explicite, sans abandon silencieux si Silero ne valide pas la parole.
- [x] Reproduire ces cas dans le navigateur, vérifier le retour du texte et publier un build vérifié.

## Fidélité de la dictée française — 4 décembre

- [x] Comparer plusieurs phrases françaises connues, dont « Coucou », avec les transcriptions réelles.
- [x] Séparer langue parlée/langue d’interface, permettre la réécoute locale et éviter la coupure de phrase à la première pause.
- [x] Vérifier navigateur/base isolée et publier une interface contrôlée ; distinguer les tests synthétiques du microphone réel.

## Réduction du bruit et cadrage RL — 4 décembre

- [x] Prototype RNNoise testé ; capture ensuite désactivée à la demande de l’utilisateur (mode professeur écrit).
- [x] Vérifier l’absence actuelle d’environnement RL, de politique PPO et d’états individuels de groupe persistés.
- [ ] Définir avec l’utilisateur objectif, état, actions, récompense, durée et validation avant entraînement.
- [x] Proposer les hyperparamètres PPO expliqués et les conserver comme propositions jusqu’au choix du problème pédagogique.


## Choix confirmé : professeur écrit — 4 décembre

- [x] Retirer le contrôle microphone du simulateur et désactiver STT localement.
- [x] Refuser la transcription côté Laravel même avec un ancien flag microphone activé.
- [x] Conserver les réponses textuelles et la voix synthétique des personnages.
- [x] Fixer teacher_input_mode=text_only et l’absence de collecte/analyse vocale dans le brouillon RL.
- [x] Valider l’échange écrit sans accès microphone, API bloquée, build et affichage mobile.

Les objectifs, états, actions et récompenses RL restent à définir avec l’utilisateur ; aucun entraînement n’est lancé.

## Consigne de confidentialité — 4 décembre

- [x] Ajouter un rappel visible près des champs de conversation, simulations et documents, avec des exemples de noms fictifs.
- [x] Traduire le rappel dans les quatre langues et l’associer aux champs pour les lecteurs d’écran.
- [x] Vérifier affichage bureau/mobile, saisie inchangée et mode professeur écrit conservé.

## Implémentation groupe et RL — 4 décembre

Hypothèses de départ après instruction d’implémenter : trois élèves fictifs, coordinateur central, professeur écrit, paramètres modifiables. Les métriques RL mesurent la simulation et non une compétence réelle de l’enseignant.

- [x] Environnement déterministe testable : états individuels, interventions masquées, transitions, récompenses documentées.
- [x] Entraînement PPO CPU isolé, export léger, comparaison à une référence sur scénarios et graines séparés.
- [x] Scénario de groupe intégré au moteur, sauvegarde chiffrée et interface avec participants/destinataires/bilan.
- [x] Tests isolés, recette réelle du scénario, documentation et activation locale seulement après vérification.

Validation détaillée et limites : GROUP_RL.md, PROGRESS.md et TESTING.md. La proposition antérieure est désormais remplacée par les paramètres group_parameters.json ; leur validation pédagogique reste à réaliser.
