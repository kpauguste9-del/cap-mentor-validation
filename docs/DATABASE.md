# Données
users, sessions, password_reset_tokens et passkeys servent les parcours de compte. teacher_profiles utilise user_id comme clé primaire et étrangère avec suppression en cascade. Le contrat initial version 1 contient experience, years et objective. years est remis à null dès que le professeur indique préparer son premier cours.

diagnostic_answers associe le compte vérifié, la version, la situation, la réponse et sa date. La clé primaire composée garantit une seule réponse initiale par situation et version. La suppression du compte efface les réponses associées.

La migration de formation crée lessons et lesson_progress (clé composée du compte et de la leçon) et ajoute users.role avec enseignant comme valeur initiale. latex_projects référence le propriétaire et la dernière révision. latex_versions conserve les textes avec une clé composée du projet et de la révision. Les versions sont supprimées en cascade avec leur projet.

coach_conversations (UUID) conserve le propriétaire, la révision, l’étape, le geste, les messages et la synthèse chiffrés, la simulation liée (unique) et l’échéance. mentor_feedback associe le professeur, l’auteur (mis à null à sa suppression), le geste, le cadre et l’observation chiffrés, ainsi que la date d’utilisation. La suppression du compte du professeur efface ses échanges et les retours qui le concernent.

knowledge_documents conserve, par propriétaire, le titre, l’origine (texte, markdown, latex, pdf, mineru), le Markdown normalisé, le nombre de passages et le modèle d’embeddings éventuel. knowledge_chunks porte le passage, sa position, le chemin de titres, la fréquence des termes (JSON, pour BM25) et le vecteur (JSON, nul sans embeddings). Le propriétaire est dupliqué sur chaque passage pour filtrer la recherche sans jointure ambiguë. assistant_threads (UUID) chiffre la conversation avec l’agent ; project_id est nul pour la bibliothèque. latex_builds garde le statut, le journal tronqué, la durée et le chemin du PDF privé des trois dernières compilations par fiche. Tout est supprimé en cascade avec le compte ou la fiche. Sur PostgreSQL, la colonne vecteur passera à pgvector.

## Formation structurée (migration 2026_12_01_000005)

`training_modules` ordonne les modules publiables. `lessons.training_module_id` et `position` rattachent les capsules ; `import_key` conserve leur identité aux réimports. `training_readings` référence les PDF privés associés à une capsule ou à tout le module. `lesson_progress.completed_at` et `training_reading_progress` conservent les activités terminées par compte.

`training_quizzes` conserve les questions/corrigés côté serveur par module/version. `training_attempts` stocke chaque résultat et ses choix. `training_unlocks` matérialise les accès durables ; une tentative échouée et l’ajout d’une version ne les révoquent pas. Les clés composées et étrangères assurent l’isolation et évitent les doublons de progression. Le retrait d’une publication continue de fermer son contenu.
