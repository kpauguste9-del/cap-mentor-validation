# Configuration
Copier .env.example vers .env. APP_KEY doit être unique par installation. APP_URL doit correspondre à l’origine utilisée pour les liens signés. MAIL_MAILER=log écrit les notifications localement. Configurer SMTP pour une distribution réelle. Pour Compose, définir CAP_DB_PASSWORD dans .env. Utiliser des secrets dédiés en préproduction et production.

## Fournisseurs d’IA du moteur Cap Mentor
Le moteur (`services/cap-mentor-engine`) lit `CAP_MENTOR_LLM_BACKEND` dans `.env`. Les fournisseurs hébergés exigent leur clé et `CAP_MENTOR_EXTERNAL_AI_ALLOWED=true`, à n’activer qu’après autorisation du traitement (loi 09-08, CNDP). Sans cette autorisation, le moteur refuse de démarrer avec un fournisseur hébergé.

| Valeur | Service | Réglages |
|---|---|---|
| `ollama`, `llama.cpp` | Modèle local, sans clé | `CAP_MENTOR_MODEL`, `CAP_MENTOR_LLM_PORT` |
| `azure-openai` | Azure OpenAI | `AZURE_OPENAI_ENDPOINT`, `AZURE_OPENAI_API_KEY`, `AZURE_OPENAI_DEPLOYMENT`, `AZURE_OPENAI_API_VERSION` |
| `azure-claude` | Claude sur Microsoft Foundry | `ANTHROPIC_FOUNDRY_API_KEY`, `ANTHROPIC_FOUNDRY_RESOURCE` |
| `anthropic` | API Claude | `ANTHROPIC_API_KEY` |
| `openai` | OpenAI | `OPENAI_API_KEY` |
| `mistral` | Mistral | `MISTRAL_API_KEY` |
| `gemini` | Google Gemini (point compatible OpenAI) | `GEMINI_API_KEY` |
| `groq` | Groq | `GROQ_API_KEY` |
| `xai` | Grok (xAI) | `XAI_API_KEY` |
| `deepseek` | DeepSeek | `DEEPSEEK_API_KEY` |
| `openrouter` | OpenRouter | `OPENROUTER_API_KEY` |
| `openai-compatible` | Tout service `/chat/completions` (vLLM, LM Studio, Together…) | `CAP_MENTOR_LLM_BASE_URL`, `CAP_MENTOR_LLM_API_KEY` |

Un seul fournisseur est actif à la fois, pour toutes les fonctions : simulation, coach, scénarios, agent documentaire. Les embeddings de la bibliothèque (`CAP_RAG_EMBEDDINGS=local`) restent limités à Ollama et llama.cpp. `CAP_MENTOR_JSON_MODE=object` sert aux fournisseurs qui refusent `json_schema`. Grok n’a pas encore été essayé avec une vraie clé.
# Utilisation de l’agent écrit

Le fichier `.env` local contient les clés ; elles ne doivent pas être placées dans une variable `VITE_*`. Pour la recette autorisée du 1er décembre, le fournisseur sélectionné est `CAP_MENTOR_LLM_BACKEND=gemini`, avec `CAP_MENTOR_MODEL=gemini-3.5-flash-lite` et `CAP_MENTOR_EXTERNAL_AI_ALLOWED=true`. `GEMINI_API_KEY` contient la clé Google. La clé Mistral n’est pas utilisée par le moteur tant que ce fournisseur n’est pas sélectionné.

`CAP_MENTOR_AGENT=local`, `CAP_ORCHESTRATOR_ROUTER=local`, `CAP_COACH_DRIVER=local` et `CAP_RAG_ANSWERS=local` raccordent les modules au moteur. `CAP_RAG_EMBEDDINGS=none` conserve la recherche BM25 et évite tout appel d’embeddings hébergé. `CAP_MENTOR_VOICE_ENABLED=false` indique le mode écrit à Laravel et au moteur. Après modification, vider le cache de configuration et redémarrer le moteur pour appliquer le fournisseur et les consignes.

```sh
php artisan config:clear
sh services/cap-mentor-engine/start-text.sh
```

Dans un second terminal :

```sh
php artisan cap:agent-status
php artisan serve --host=127.0.0.1 --port=8082 --no-reload
```

Ouvrir `http://127.0.0.1:8082/mentor` et se connecter avec un compte vérifié. `cap:agent-status` vérifie le raccordement sur loopback sans appeler l’API de génération et sans afficher de secret. Le port du moteur doit correspondre dans l’environnement des deux processus (`8765` par défaut).

Installation du moteur écrit sur une machine vierge : créer `.venv` dans `services/cap-mentor-engine/`, puis installer `requirements-text.txt`. Les dépendances de voix sont séparées dans `requirements.txt`. Les scripts de recette sont `probe_gemini.py`, `probe_provider.py --backend mistral` et `evaluate_agent.py`. Le dernier exige `--live`, un `--model` explicite et accepte `--backend mistral` ou `--only` pour un rejeu ciblé. Les évaluations consomment des appels API et s’arrêtent sur une erreur fournisseur ; elles n’activent ni abonnement ni recharge.

### Import des capsules reçues

Les médias restent sur le disque privé Laravel (`storage/app/private/training/`). Le manifeste de l’import local est privé dans `storage/app/private/course-imports/manifest.json` et référence les copies originales vérifiées. Lancer `php artisan cap:import-training storage/app/private/course-imports/manifest.json --publish` prépare ou actualise le catalogue sans toucher aux acquis. Sans `--publish`, les nouvelles entrées restent en brouillon. Aucun fournisseur IA n’est sollicité pour cet import ou pour la correction des quiz.

Archive reçue : 83 915 050 octets, SHA-256 `ce19f03aa46b3f5c265b52a70aa11a45e4437675e4646ac989afbf74d8c2d9af`, CRC ZIP vérifiés. Le fichier `.zip` du dossier Téléchargements était vide ; le fichier complet `.zip.part` du projet est la source conservée. Les quatre illustrations du nouveau dashboard proviennent du HTML original fourni.

Le lecteur de formation utilise PDF.js 6.5.438 et un worker compilé localement : aucune URL de lecteur, police ou PDF n’est envoyée à un service tiers. npm refusant l’alias Vite existant, le paquet a été résolu dans un répertoire temporaire ; ses entrées et intégrités ont été ajoutées au verrouillage sans changer les versions existantes. La recette de rendu porte sur les documents originaux reçus.

### Démarrage complet avec voix et services locaux

`sh services/cap-mentor-engine/start-local.sh` charge le .env du projet. Contrairement à start-text.sh, il respecte CAP_MENTOR_VOICE_ENABLED. Pour la voix, installer requirements.txt dans le Python du moteur et renseigner CAP_MENTOR_VOICES avec le dossier contenant fr_FR-siwis-medium.onnx, fr_FR-upmc-medium.onnx et leurs JSON. CAP_MENTOR_PYTHONPATH permet de reprendre des dépendances déjà installées localement. Le checkout Open-LLM-VTuber n’est plus nécessaire pour Piper.

Sur Linux avec systemd utilisateur, arrêter les serveurs manuels occupant 8082/8765 puis lancer `python3 scripts/install-local-services.py`. Les unités ne contiennent aucune clé : elles lisent le .env. Vérification : `systemctl --user is-active cap-mentor-engine cap-mentor-web` et `php artisan cap:agent-status`. Redémarrage après modification du .env : `systemctl --user restart cap-mentor-engine cap-mentor-web`. Les services démarrent à la connexion de l’utilisateur ; ils ne constituent pas un déploiement public.

La configuration locale validée utilise Google pour les échanges générés et Piper pour la voix. `local` dans les pilotes Laravel signifie appel au moteur sur loopback ; le fournisseur choisi par ce moteur peut être Google. Les réponses et les passages documentaires utiles quittent alors la machine pour ce fournisseur autorisé. Les modes éditoriaux/extractifs restent disponibles comme replis et ne prouvent pas qu’un modèle a répondu.

Le bouton Power dans l’en-tête permet de vérifier le moteur et sa voix. Pour autoriser le démarrage local depuis un compte vérifié, définir CAP_MENTOR_ALLOW_LOCAL_ACTIVATION=true puis redémarrer le service web. Ce bouton démarre uniquement cap-mentor-engine.service ; il nécessite les unités utilisateur installées et ne modifie pas les fournisseurs. Le réglage distribué est false.

### ProfCollege dans l’atelier LaTeX

Un chargement \usepackage{ProfCollege} (avec options ou liste de packages également) sélectionne automatiquement LuaLaTeX. Cela permet notamment \RepresenterEntier{2517} avec MPLib intégré, sans lancer MetaPost par le shell. Les autres documents utilisent CAP_LATEX_ENGINE (pdf par défaut). Les macros restent sensibles à leur orthographe.

Après installation de TeX Live/ProfCollege/LuaLaTeX sur un nouvel hôte, lancer `python3 scripts/prepare-latex-fonts.py`. Ce script construit le cache à partir d’un exemple fixe dans bubblewrap, sans réseau, puis enregistre les polices de confiance dans storage/app/private/latex-font-cache. Chaque compilation en utilise une copie temporaire privée ; les professeurs ne modifient pas le cache de référence. Après une mise à jour de TeX Live, régénérer ce cache. Exemple vérifié : output/pdf/profcollege/representer-entier-2517.tex et PDF associé.

### Administration des retours CSV

/admin/feedbacks exige un compte vérifié administrateur avec MFA confirmé. Ne pas modifier les droits depuis les champs d’inscription : le rôle est géré côté serveur. Le modèle CSV est fourni dans l’interface. Les lignes doivent identifier un enseignant vérifié (ID interne, email ou nom unique) et un commentaire. Les colonnes de source, date, note, groupe et cycle sont facultatives. La note est conservée sans supposer une échelle sur 5 ou 20. Maximum 2 Mo, 1 000 lignes. Import et validation vers l’accompagnement sont deux étapes distinctes ; les observations originales restent réservées à l’administration. La purge des aperçus expirés est déclarée au scheduler Laravel ; exécuter le scheduler en déploiement.

### Référentiel EEF commun

Placer les PDF originaux dans EEF/, puis lancer `php artisan cap:import-eef`. Extraction textuelle par page, OCR MinerU local seulement si le document n’a presque pas de couche texte ; l’OCR refuse un repli incomplet. Les originaux sont copiés dans le stockage privé eef-originals avec SHA-256. Une nouvelle exécution ne réindexe pas les fichiers inchangés. CAP_EEF_ENABLED=true active le Mentor fondé sur le corpus ; redémarrer le web après modification du .env. Les scores sont des BM25 bruts, pas des pourcentages de confiance. La recherche utilise une expansion française/anglaise locale et aucun embedding. Gemini reçoit uniquement les passages utiles et l’historique de l’échange, sous l’autorisation déjà configurée. Les CSV bruts ne lui sont pas envoyés. En mode hors ligne ou sur réponse non vérifiable, les extraits restent dans leur langue originale.

### Courriels d’authentification et accès administrateur

Les parcours d’inscription, validation et récupération exigent désormais un transport réel configuré. Le journal n’est plus accepté pour ces notifications. cap:mail-status indique les éléments manquants sans afficher de secret. cap:mail-test adresse@exemple.org envoie un message neutre de test, sans code ni lien de connexion.

L’installation locale est préparée pour smtp.gmail.com, smtps, port 465, avec le Gmail désigné par l’utilisateur. Le titulaire doit créer un mot de passe d’application Google (validation en deux étapes Google requise) puis renseigner MAIL_PASSWORD dans .env. Ne pas le placer dans la conversation ou les journaux. Après modification : php artisan config:clear puis systemctl --user restart cap-mentor-web.service. Exécuter le test d’envoi et confirmer la réception. Référence Google : https://support.google.com/accounts/answer/185833?hl=fr.

CAP_ADMIN_EMAILS est une liste séparée par virgules, gérée côté serveur. Les adresses nommées n’obtiennent leur rôle qu’après validation effective de leur mail. L’utilisateur crée son compte par /register avec son propre mot de passe. Il active ensuite la double authentification dans Paramètres / Sécurité pour accéder à /admin/feedbacks. Une adresse locale comme capm@test ne peut pas recevoir un courrier Internet. Le TOTP de double authentification provient de l’authentificateur configuré ; les mails servent ici à valider l’adresse et récupérer le mot de passe.

### Se connecter avec Google

Créer un client OAuth de type Application Web dans Google Cloud / Google Auth Platform / Clients. Configurer l’écran de consentement pour l’identité de Cap Mentor ; en mode test, ajouter le compte Gmail concerné aux utilisateurs de test si Google le demande. Ajouter exactement cette URI de redirection autorisée : http://127.0.0.1:8082/auth/google/callback. Renseigner GOOGLE_CLIENT_ID et GOOGLE_CLIENT_SECRET dans .env ; GOOGLE_REDIRECT_URI contient déjà cette URI locale. Puis php artisan config:clear et systemctl --user restart cap-mentor-web. Utiliser l’application sur 127.0.0.1:8082, pas un autre hôte local, pour conserver la même session/state. En hébergement, remplacer APP_URL et l’URI autorisée par le domaine HTTPS.

La connexion demande uniquement openid/profile/email. Les identifiants OAuth sont distincts de la clé API Gemini. Le client_secret ne doit pas être transmis au navigateur ni copié dans le chat. Le bouton reste désactivé tant que la configuration manque. Références : https://laravel.com/php/docs/13.x/socialite et https://support.google.com/cloud/answer/15544987.

Un nouveau Gmail ou compte Workspace dont Google confirme la propriété peut créer sa session Cap Mentor sans SMTP ; son adresse est validée par Google. Les adresses tierces rattachées à un compte Google ne sont pas admises par ce flux sans vérification indépendante. Si le compte Cap Mentor existe déjà, se connecter par sa méthode habituelle puis Paramètres / Sécurité / Associer mon compte Google. Cela ne fusionne pas deux comptes et ne change ni l’adresse locale ni le rôle. Une identité Google déjà liée est refusée. La double authentification déjà activée reste demandée ; pour un nouvel administrateur, la configurer avant accès aux feedbacks. Les actions sensibles peuvent être reconfirmées via le même compte Google. L’accès au Gmail ou l’envoi de mails ne sont pas autorisés par ces scopes.


## Microphone local

Voir [MICROPHONE.md](MICROPHONE.md) : Silero V5 navigateur, whisper.cpp/base local, options CAP_MENTOR_STT_ENABLED / CAP_MENTOR_WHISPER_BIN / CAP_MENTOR_WHISPER_MODEL. La transcription est facultative et désactivée dans .env.example. Installer avec scripts/install-speech-input.sh ; build/dev préparent public/vad, à inclure au déploiement. HTTPS ou localhost et autorisation navigateur requis.

**Décision actuelle (4 décembre)** : mode professeur écrit, simulation.teacher_input_mode=text et STT désactivée. L’interface ne monte plus le composant micro ; le seul flag STT ne permet pas de contourner le refus de transcription côté web. La voix synthétique des personnages reste disponible.

## Groupe adaptatif local

Voir [GROUP_RL.md](GROUP_RL.md). CAP_MENTOR_GROUP_ENABLED=false par défaut ; activé dans cette installation autorisée. CAP_MENTOR_GROUP_POLICY_PATH pointe vers l’export JSON privé validé. Paramètres : services/cap-mentor-engine/rl/group_parameters.json. Artefact absent/incompatible : coordinateur de référence signalé, sans entraînement à la volée. Les modifications des règles exigent un nouvel entraînement et une évaluation avant remplacement de l’artefact actif. STT reste désactivée et le professeur écrit.
