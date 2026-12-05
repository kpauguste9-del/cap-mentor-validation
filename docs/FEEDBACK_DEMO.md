# Feedbacks : démonstration et identifiants réels

## Utiliser la démonstration

La migration `2026_12_03_100000_add_feedback_demo_identity.php` ajoute l’identifiant externe et le marquage des comptes et retours de démonstration. La commande locale suivante lit la première feuille du fichier fourni, sans le modifier :

```sh
php artisan cap:prepare-feedback-demo
```

Un autre ODS possédant les colonnes `niveau`, `matieres`, `commentaire` peut être fourni en argument. `--output` permet une destination privée différente pour une recette isolée. La commande refuse l’environnement production. Elle prépare trois comptes enseignants vérifiés fictifs, sans créer d’administrateur et sans envoyer de notification. Les mots de passe internes sont aléatoires et ne constituent pas des identifiants de connexion distribués. Ces comptes servent aux associations dans l’administration ; aucun mot de passe partagé n’est imposé.

Les identifiants stables sont `DEMO_TEACHER_001`, `DEMO_TEACHER_002`, `DEMO_TEACHER_003`. L’attribution est une répartition illustrative déterministe selon le contexte niveau/matière. Elle ne reconstitue pas les véritables enseignants. Les commentaires demeurent ceux du fichier fourni ; seules leurs associations sont fictives. Source `parent` utilisée pour cette démonstration des retours des familles, cycle `DEMO`, aucune date ou note inventée.

Le fichier fourni contient 2 862 commentaires non vides après nettoyage. Les CSV privés comptent respectivement 1 000, 1 000 et 862 lignes. Les fichiers et le manifeste sont dans `storage/app/private/feedback-demo/`, ignorés de Git. Un nouvel appel réutilise les comptes et régénère les lots ; seul le manifeste courant détermine les téléchargements, les anciens lots non référencés ne sont pas servis.

Dans **Administration → Feedbacks CSV**, télécharger un lot dans « Feedbacks de démonstration », puis le déposer dans le formulaire. Contrôler l’aperçu et confirmer les lignes sélectionnées. L’import ne valide pas automatiquement les retours pour l’accompagnement. Les attributions fictives portent une mention explicite dans l’aperçu et les cartes. Elles ne peuvent pas être transférées à un compte réel. Les contrôles de rôle administrateur, d’adresse vérifiée et de MFA restent requis, y compris pour les téléchargements.

À la livraison locale, aucun compte ne cumule ces trois conditions d’accès. Le propriétaire doit terminer son parcours de vérification et de MFA ; aucun rôle ni secret de connexion personnel n’a été modifié par ce lot.

## Importer les futurs identifiants réels

Utiliser une colonne **Identifiant externe** (alias `external_id`, `id_externe` ou `sabi_enseignant_id`) et une colonne **Commentaire**. Les identifiants externes sont du texte, préservant notamment les zéros initiaux. La colonne historique **ID enseignant** reste l’identifiant numérique interne du compte dans cette application. Les colonnes Email et Professeur restent compatibles ; Source, Date, Note, Groupe et Cycle sont facultatifs.

```csv
Identifiant externe;Commentaire;Source;Date;Note;Groupe;Cycle
E-exemple;Les consignes sont difficiles à suivre.;parent;;;;Cycle 1
```

Créer d’abord le compte réel et vérifier son adresse. Au premier import d’un identifiant externe inconnu, choisir explicitement le professeur dans l’aperçu. La confirmation mémorise la correspondance pour les imports suivants. Un identifiant externe désigne un seul compte et un compte dispose d’un identifiant externe dans ce lot. Les contradictions ou réaffectations d’identifiants existants sont refusées ; aucun remplacement automatique d’un compte fictif par un compte réel n’est réalisé. Des sources utilisant plusieurs identifiants pour la même personne demanderont une extension dédiée.

Les empreintes existantes évitent les doublons. La validation d’un thème et d’un cadre reste nécessaire avant l’utilisation du retour par le circuit d’accompagnement. Ce lot n’ajoute ni calcul de fidélisation, ni classification des départs, ni apprentissage par renforcement.

## Vérifications

```sh
DB_CONNECTION=sqlite DB_DATABASE=:memory: CAP_MENTOR_EXTERNAL_AI_ALLOWED=false php artisan test --filter='FeedbackDemoTest|AdminFeedbackTest'
npm run types:check
npm run build
services/cap-mentor-engine/.venv/bin/python tests/browser/feedback-demo.py
```

La recette navigateur crée une base SQLite et des comptes temporaires. Elle teste MFA, CSV Windows-1252, dates invalides, nettoyage, doublons, validation vers l’accompagnement, marquage fictif, association d’un identifiant externe et reconnaissance au réimport, à 390 et 1 440 px. Aucun fournisseur n’est appelé. `CAP_FEEDBACK_DEMO_SCREENSHOTS` permet de conserver les captures dans un dossier privé choisi ; par défaut elles sont temporaires.
