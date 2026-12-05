# Routes web
GET / présente l’accueil. /register et /login utilisent Fortify. GET /dashboard fournit teacher et profile au seul utilisateur authentifié et vérifié. PUT /mon-parcours accepte experience (debut ou pratique), years (entier de 0 à 80 exigé pour pratique), objective (vide, confiance, comprehension ou feedback). Laravel redirige après sauvegarde et transmet les erreurs de validation via la session. Le propriétaire provient de la session.

PATCH /mon-parcours/brouillon reçoit le formulaire partiel et sa revision (0 à la création). Le serveur renvoie la nouvelle révision après écriture, 422 pour une réponse invalide ou 409 pour une révision périmée. La session vérifiée et le jeton CSRF sont requis.

GET /diagnostic renvoie la première situation sans réponse de l’édition active et les conseils associés aux choix du compte. POST /diagnostic/{situation} valide version et choice, enregistre puis redirige. Une répétition identique conserve la réponse. Une seconde réponse contradictoire produit une erreur de formulaire. Les deux routes exigent une session vérifiée.

GET /coach rend la page du coach. POST /coach ouvre un échange (201). POST /coach/{id}/reponse reçoit text (2 à 1500 caractères) et revision, puis renvoie l’état ; 409 si la révision est périmée ou l’échange terminé. POST /coach/{id}/entrainement crée ou retrouve la simulation liée à la synthèse. GET /coach/{id}/audio/{message} renvoie le WAV d’une réplique du coach. DELETE /coach/{id} supprime l’échange. Toutes ces routes exigent une session vérifiée et renvoient 404 si le coach est désactivé.

GET, POST /accompagnement et DELETE /accompagnement/{id} exigent le rôle pédagogique ou administrateur avec double authentification confirmée (`can:mentor-feedback`). Un retour déjà utilisé ne peut pas être supprimé (409).

## Bibliothèque et atelier (compte vérifié)
| Méthode | Route | Rôle |
|---|---|---|
| GET | /bibliotheque | Documents, conversation en cours, état de MinerU et des drivers |
| POST | /bibliotheque/documents | Fichier (pdf, md, tex, txt, zip MinerU ≤ 20 Mo) ou texte collé ; indexation immédiate. 20/min |
| GET, DELETE | /bibliotheque/documents/{id} | Markdown d’un document du propriétaire ; suppression avec ses passages |
| POST | /bibliotheque/questions | `question`, `documents[]` facultatif → `{thread, message}` avec `sources[n]` et `mode`. 30/min |
| DELETE | /bibliotheque/conversation | Nouvelle conversation |
| POST | /atelier/import | `document` → nouvelle fiche LaTeX convertie, redirection |
| POST | /atelier/{p}/compiler | `source` → `{status, errors[{line,message,hint}], log, duration_ms, pdf}`. 12/min |
| GET | /atelier/{p}/pdf/{build} | PDF privé, inline, no-store |
| POST, DELETE | /atelier/{p}/agent | `question`, `source`, `log` facultatif → `{message}` avec `latex` à insérer ; effacement |

Moteur local (jeton, boucle locale) : `POST /embed` `{model, texts[≤32]}` → `{vectors}` (fournisseurs locaux seulement) ; `POST /rag` `{question, mode, sources[≤8], history, project, errors}` → `{answer, citations, latex}`.

## Parcours capsules et lectures

Routes authentifiées et compte vérifié. Les prérequis sont vérifiés sur la page **et** sur chaque média et écriture de progression.

- `GET /formation` : modules publiés, activités, acquis du compte et verrous.
- `GET /formation/{lesson}` et `/video` : capsule privée ; `PUT /progression` avec `seconds` et éventuellement `completed: true` conserve la reprise et l’acquis.
- `GET /formation/lectures/{reading}` et `/pdf` : lecture du module, PDF original privé ; `PUT /progression` déclare la lecture terminée de façon idempotente.
- `GET /formation/modules/{module}/quiz` : dernière version, sans réponse correcte ni explication.
- `POST /formation/modules/{module}/quiz` : `{version, answers: {questionId: optionId}}`. Retour : score serveur, réussite, explications avec référence à la fiche, programme actualisé et module suivant si réussi. Toutes les questions doivent avoir exactement une option valide. Une version périmée renvoie 409 ; un module verrouillé, 403. Une réussite à 80 % conserve l’accès au module courant et au suivant. Les échecs suivants n’effacent aucun accès.

`cap:import-training chemin/manifest.json --publish` est une commande opérateur locale ; ce n’est pas un endpoint public. Elle conserve les clés et les résultats des imports précédents.

### État et activation du modèle

GET /modele/etat : compte authentifié/vérifié, 60 requêtes/minute ; renvoie active, voice, model, backend, canActivate. Contrôle /health loopback sans génération. POST /modele/activer : même authentification, CSRF et 6 requêtes/minute ; exige l’option locale d’activation et lance exclusivement le service configuré. Réponse 202 starting=true, puis interroger l’état. 403 si désactivé, 503 si commande refusée. Aucun paramètre de service, fournisseur ou clé n’est accepté.

### Administration CSV et sources EEF

Routes /admin/feedbacks : auth + verified + can:admin-feedbacks (administrateur avec MFA). POST /admin/feedbacks/imports reçoit file (CSV/TXT, 2 Mo) et redirige vers un aperçu UUID privé à son auteur. POST /admin/feedbacks/imports/{uuid}/confirmer reçoit selected (indices uniques) et teachers (correspondances validées) ; texte et métadonnées proviennent exclusivement de l’aperçu serveur. POST /admin/feedbacks/{id}/valider reçoit gesture et setting pour le circuit d’accompagnement ; double validation refusée. GET /admin/feedbacks/modele.csv fournit un exemple fictif.

GET /referentiel/eef/{id}/pdf?v={sha256} est réservé aux comptes vérifiés et sert uniquement des originaux du corpus commun. Le fragment #page conserve le numéro original. Les réponses Mentor EEF incluent corpus=eef, sources avec score/score_method=BM25/page/url ; mode=local si généré, extractive en repli ou abstention. fallback et abstained distinguent ces états. Aucun score n’est une probabilité de justesse.
