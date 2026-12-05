# Cap Mentor

Cap Mentor est un espace de formation et d’accompagnement des enseignants pour Cap Mission. L’application réunit un diagnostic pédagogique, des capsules et des quiz, un coach réflexif, des simulations de classe et un atelier de création de fiches LaTeX.

L’interface utilise React et Inertia. Le serveur Laravel gère les comptes, le parcours, les contenus privés et la progression. Un moteur Python facultatif prend en charge les fonctions conversationnelles et la voix de synthèse.

## Architecture et démonstration

![Architecture de Cap Mentor et liaisons entre les composants](docs/media/architecture-cap-mentor.png)

[Ouvrir l’image en haute résolution](docs/media/architecture-cap-mentor.png)

[![Aperçu de la démonstration](docs/media/apercu-demonstration.png)](https://github.com/kpauguste9-del/cap-mentor-validation/raw/refs/heads/main/docs/media/demonstration-cap-mentor.webm)

[Lire ou télécharger la vidéo de démonstration](https://github.com/kpauguste9-del/cap-mentor-validation/raw/refs/heads/main/docs/media/demonstration-cap-mentor.webm). Après clonage, ouvrez `docs/media/demonstration.html` pour la lire avec les contrôles du navigateur.

La vidéo reprend la capture du 3 décembre 2026, avec données fictives et sans commentaire audio. Elle présente le tableau de bord, le Mentor EEF extractif, les formations, l’atelier et la simulation. La simulation de groupe ajoutée ensuite est décrite dans le schéma et dans le guide dédié.

## Démarrer avec Docker

Cette méthode utilise Docker Desktop sur Windows ou macOS, ou Docker Engine avec le plugin Compose sur Linux. Git est nécessaire pour récupérer les sources. PHP, Composer, Node.js et PostgreSQL s’exécutent dans les conteneurs.

```sh
git clone https://github.com/kpauguste9-del/cap-mentor-validation.git
cd cap-mentor-validation
```

Copiez le fichier de configuration d’exemple avec la commande correspondant à votre terminal.

| Terminal | Commande |
| --- | --- |
| macOS, Linux, WSL ou Git Bash | `cp .env.example .env` |
| Windows PowerShell | `Copy-Item .env.example .env` |

Dans le nouveau `.env`, ajoutez une valeur locale de votre choix pour `CAP_DB_PASSWORD`. Conservez `APP_URL=http://localhost:8000`. Lancez ensuite ces commandes à la racine du dépôt.

```sh
docker compose build
docker compose run --rm app composer install --no-interaction
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate --seed
docker compose run --rm app npm ci
docker compose run --rm app npm run build
docker compose up -d
```

Ouvrez [http://localhost:8000](http://localhost:8000). Le compte de démonstration local est **test@example.com**, avec le mot de passe **password**. Utilisez ce compte uniquement sur une installation locale. À la prochaine session, `docker compose up -d` suffit pour redémarrer. `docker compose down` arrête les conteneurs et conserve la base dans le volume PostgreSQL.

## Démarrer en installation native avec SQLite

Installez Git, PHP 8.5, Composer 2 et Node.js 24 (24.11 minimum). Activez les extensions PHP PDO SQLite, mbstring, DOM, XML, curl et zip. Sous Windows, les mêmes commandes PHP et npm s’exécutent dans PowerShell avec les outils dans le PATH ou dans WSL.

Clonez le dépôt et copiez `.env.example` comme ci-dessus. Depuis le dossier du projet, exécutez les commandes suivantes.

```sh
composer install --no-interaction
composer check-platform-reqs
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
npm ci
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Ouvrez [http://localhost:8000](http://localhost:8000) et utilisez le compte local indiqué plus haut. Les données de cette installation sont dans `database/database.sqlite`. Après la première installation, relancez uniquement le serveur pour reprendre votre session.

## Explorer et configurer les fonctionnalités

| Fonctionnalité | Configuration |
| --- | --- |
| Profil et diagnostic | Disponibles avec le compte de démonstration. Depuis le tableau de bord, ouvrez **Mon parcours** ou **Commencer mon diagnostic**. |
| Formation et bibliothèque | Importez les médias et documents autorisés pour peupler votre installation. Le dépôt contient le code et les quiz versionnés. |
| Inscription et récupération de mot de passe | Configurez un transport SMTP dans votre `.env`. Consultez la section sur les courriels dans le [guide de configuration](docs/CONFIGURATION.md). |
| Mentor, coach, simulation et voix | Suivez le [guide du moteur](docs/CONFIGURATION.md) pour installer et activer les composants nécessaires. L’autorisation des fournisseurs externes est désactivée par défaut. |
| Atelier LaTeX | L’édition est intégrée à l’application. La compilation PDF isolée requiert un hôte Linux compatible avec Bubblewrap et TeX Live. Consultez le [guide de l’atelier](docs/RAG_ATELIER.md). |
| Administration des retours | L’import exige un compte administrateur vérifié avec authentification à deux facteurs. Consultez le [guide des retours CSV](docs/FEEDBACK_DEMO.md). |

Le corpus EEF, les capsules et lectures de formation et la politique légère du groupe sont inclus dans le dépôt. Conservez les clés, les mots de passe et la configuration propre à votre machine dans `.env`.

## Vérifier le projet

Après l’installation, lancez les contrôles suivants depuis la racine.

```sh
npm run types:check
php artisan test
```

Avec Docker, indiquez explicitement la base de test pour remplacer la configuration PostgreSQL du conteneur.

```sh
docker compose run --rm app npm run types:check
docker compose run --rm -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app php artisan test
```

La suite Laravel utilise une base SQLite en mémoire et désactive les appels externes d’IA. Les intégrations OCR et compilation LaTeX ont leurs propres dépendances, décrites dans le [guide de tests](docs/TESTING.md).

Consultez aussi [l’architecture](docs/ARCHITECTURE.md), [le plan d’implémentation](docs/IMPLEMENTATION_PLAN.md) et [les conditions de déploiement](docs/DEPLOYMENT.md).

## Banque d’épreuves incluse

Le dossier [banque-epreuves](banque-epreuves/LISEZ_MOI.md) contient le catalogue de 545 liens, l’index Excel, le guide Word, les données et les scripts de collecte. Après le clonage, ouvrez `banque-epreuves/Catalogue_maths_Maroc.html` dans votre navigateur pour rechercher et filtrer les ressources. Ouvrez les sujets avec les liens du catalogue, puis importez les documents choisis dans la bibliothèque de votre compte si vous souhaitez les exploiter dans l’application. Une connexion Internet est nécessaire pour accéder aux sujets distants.

L’index est daté du 8 novembre 2026. Les sources, les contrôles historiques et les limites sont conservés dans le kit. Les liens distants restent à vérifier au moment de l’utilisation.

## Installer les contenus inclus

Depuis la racine du projet, après les migrations, importez les capsules et lectures avec `php artisan cap:import-training resources/onboarding/training-manifest.json --publish`. Les chemins du manifeste sont relatifs à cette racine. Pour Docker, préfixez la commande par `docker compose run --rm app`.

Les sept PDF du dossier `EEF/` alimentent le RAG commun avec `php artisan cap:import-eef`. Cette extraction nécessite pdftotext et MinerU pour le PDF scanné. Suivez les instructions de `services/mineru/` et du guide de configuration avant cet import. Activez ensuite `CAP_EEF_ENABLED=true` dans votre configuration locale.

Le guide de pratiques de classe est fourni dans `resources/onboarding/guide-pratiques-classe.pdf`. La politique de groupe et son évaluation synthétique figurent dans `resources/onboarding/group-policy/`. Pour les utiliser après configuration du moteur, réglez `CAP_MENTOR_GROUP_POLICY_PATH` sur le chemin absolu du fichier `policy.json` de votre installation. Les fichiers inclus disposent d’empreintes SHA-256 dans `resources/onboarding/checksums.json`.

## Installer MinerU pour l’extraction documentaire

Le dépôt inclut l’intégration Laravel, les scripts et la liste des dépendances de MinerU. L’environnement Python et les modèles sont à installer sur chaque nouvelle machine. Une connexion Internet est nécessaire pour télécharger les dépendances et les modèles.

Sur Linux, ou dans WSL sous Windows, installez Python avec le module venv, pip et Poppler (commande `pdftotext`), puis exécutez depuis la racine du projet les commandes suivantes.

```sh
python3 -m venv services/mineru/.venv
services/mineru/.venv/bin/python -m pip install --upgrade pip
services/mineru/.venv/bin/python -m pip install -r services/mineru/requirements.txt
services/mineru/.venv/bin/python services/mineru/prepare.py
```

Dans votre `.env`, renseignez `CAP_MINERU_BINARY` avec le chemin absolu vers `services/mineru/.venv/bin/mineru-kit`, `CAP_MINERU_HOME` avec le chemin absolu vers `storage/app/private/mineru`, puis `CAP_MINERU_CLI=kit` et `CAP_MINERU_TIER=basic`. Exécutez `php artisan config:clear` avant `php artisan cap:import-eef`. Les scripts de préparation fournis utilisent les chemins Unix. L’installation native macOS et l’exécution de MinerU dans le conteneur Docker du projet restent à qualifier. Le conteneur PHP fourni nécessite une installation complémentaire de Python, Poppler, MinerU et ses modèles pour effectuer l’OCR.

La bibliothèque accepte actuellement un fichier déposé ou du texte. Pour exploiter une épreuve distante, ouvrez son lien, téléchargez le document puis déposez-le dans la bibliothèque. L’import automatique et l’extraction directement depuis une URL restent à implémenter.

La validation de cette publication a couvert l’import des capsules et lectures. Les deux tests OCR réels ont été ignorés dans la suite Laravel publiée. Une extraction MinerU complète sur une installation neuve reste à vérifier.
