# Essais locaux du simulateur oral

Recette du 30 novembre 2026 sur Xeon Platinum 8573C avec trois processeurs visibles, quota de deux CPU, limite de 8 Gio et aucun GPU exposé. Modèle commun Qwen2.5-1.5B-Instruct-GGUF Q4_K_M, SHA-256 `6a1a2eb6d15622bf3c96857206351ba97e1af16c30d7a74ee38970e434e9407e`. Les mesures sont des observations unitaires sur du matériel partagé. Elles ne constituent ni des percentiles, ni un classement reproductible en production.

## Scénario de comparaison

Nadia veut comprendre ce que Sami a retenu de sa première séance sur les fractions. Les deux répliques écrites sont identiques entre les essais conversationnels.

1. « Je comprends votre inquiétude. Sami compare déjà un demi et un quart avec un dessin. Vendredi, je lui proposerai deux exercices de fractions. »
2. « Quel jour ai-je proposé pour le prochain cours, et sur quoi travaillerons-nous ? »

La recette Laravel comprend aussi la lecture du scénario de Yassine, la reprise après rechargement, le bilan après deux répliques, et l’isolation des sessions dans les tests. Le choix du modèle tient ici aux ressources du banc.

## Contextes d’exécution

- **A** a exécuté le serveur et le frontend amont sans modification de leurs sources, avec configuration locale, outils MCP désactivés et voix Piper française. Ollama a été compilé depuis v0.5.13 avec trois changements limités au chemin de sa clé locale, car le répertoire personnel du banc est en lecture seule. Le GGUF a été importé avec un modèle de dialogue ChatML.
- **B** utilise le client d’inférence d’Open-LLM-VTuber, Ollama, une fiche de personnage, un état comportemental déterminé en Python et une voix Kokoro ONNX française. C’est un essai du moteur, sans interface de simulation dédiée. Le modèle int8 de Kokoro a échoué sur CPU avec `ConvInteger(10)`. Le modèle fp16 a produit le signal audio en français.
- **C** reprend le client amont et Ollama, avec deux nœuds LangGraph et un point de contrôle SQLite. Le second tour recrée le graphe et rouvre la base pour reprendre le dialogue. Piper produit le signal audio.
- **D** lit un WAV et son texte générés par A dans TalkingHead, avec le module de visèmes français et le modèle MPFB sous CC0. Les instants des mots sont répartis sur la durée du WAV pour cet essai. Le rendu ne mesure pas l’alignement phonème par phonème. [TalkingHead et licences des exemples](https://github.com/met4citizen/TalkingHead#licences)
- **E** est une variante intégrée de FastAPI, llama.cpp et Laravel. Elle réutilise le moteur Piper d’Open-LLM-VTuber et emploie deux portraits animés par l’amplitude du WAV. La lecture TalkingHead relève de l’essai D.

## Interprétation

La démo A demande le micro au démarrage et initialise un moteur ASR même lorsqu’elle reçoit du texte. Chromium a bloqué la demande de capture. Le port natif, réservé au compte synthétique du banc, n’est pas exposé par Laravel. La recette du simulateur Laravel a surveillé `getUserMedia` et a bloqué les chargements distants dans Chromium.

Les requêtes du second tour contiennent le contexte du premier. Le modèle peut en restituer les faits, avec des erreurs d’attribution et des omissions. La sortie native a retenu vendredi et les fractions, mais a introduit « vendredi dernier » et a parfois attribué le cours au parent. Pendant E, le modèle a déjà répété exactement une réplique antérieure. L’adaptateur tente désormais une nouvelle génération devant une répétition exacte du dialogue ou de l’exemple de ton. La grammaticalité, le naturel de la voix, la stabilité à long terme et la qualité pédagogique restent à qualifier avec un panel francophone et des scénarios représentatifs. La qualité de la synchronisation labiale n’a pas été notée quantitativement. La VRAM n’est pas mesurable sur cette machine.

## Mesures

Les deux nombres dans chaque cellule correspondent aux tours 1 et 2. Le temps audio est mesuré jusqu’à la réception du premier fragment pour A et du premier WAV complet pour B, C et E. Le RSS est un relevé par processus ou groupe de processus, sans navigateur.

| Essai | Premier token | Texte généré en | Premier audio en | Fin de synthèse | RSS indicatif |
|---|---:|---:|---:|---:|---|
| A, natif | 26,34 / 2,17 s en rejeu | 31,52 / 4,46 s en rejeu | 4,50 / 3,80 s | 7,85 / 6,12 s | 926 Mio pour le serveur natif, 1 418 Mio pour le runner Ollama |
| B, moteur et Kokoro | 11,38 / 8,65 s | 15,75 / 10,15 s | 32,99 / 13,58 s | 32,99 / 13,58 s | 1 002 Mio pour le processus d’essai, runner Ollama en sus |
| C, graphe et Piper | 8,75 / 12,11 s | 14,74 / 13,92 s | 15,93 / 14,62 s | 15,93 / 14,62 s | 296 Mio pour le processus d’essai, runner Ollama en sus |
| D, rendu TalkingHead | Génération de A | Génération de A | 2,82 s du clic à la lecture | Audio de A | Navigateur non mesuré |
| E, Laravel et FastAPI | Flux interne non instrumenté | 19,70 / 13,96 s | 20,92 / 15,21 s | 20,92 / 15,21 s | 278 Mio pour FastAPI, 1 897 Mio pour llama.cpp |

Pour A, le premier token et la génération du texte ont été observés en rejouant séparément les requêtes OpenAI locales enregistrées lors des deux tours. Ces durées ne correspondent pas aux tours WebSocket de la colonne audio.

TalkingHead a affiché l’avatar MPFB en 9,85 s dans Chromium avec WebGL logiciel. La reprise des deux tours par LangGraph a été vérifiée par réouverture du point de contrôle. Kokoro a produit deux fichiers de 9,06 s et 4,32 s à 24 kHz pour la voix choisie. Aucune seconde voix française distincte de Kokoro n’a été évaluée.

Le bilan de l’essai E est revenu en 6,86 s après la modification du prompt de bilan et l’introduction des conseils éditoriaux. Les citations présentes dans les réponses ont été contrôlées textuellement. Leur classement par critère reste imparfait avec ce modèle. Les 55 tests Laravel sont passés, ainsi que le build et la vérification TypeScript. L’analyse PHPStan passe sur les nouveaux fichiers PHP et signale des erreurs préexistantes dans la branche de base.

A et E ont utilisé des dialogues fictifs. La trace des connexions du serveur natif a observé uniquement `127.0.0.1:11434`, et celle de l’adaptateur a observé uniquement `127.0.0.1:8081`. La recette Chromium du simulateur intégré n’a détecté aucun accès micro ni chargement externe. Ces observations portent sur le banc testé et les processus instrumentés.

Un essai de l’adaptateur FastAPI avec Ollama en backend a aussi généré une réplique de Yassine, puis un WAV de 210 988 octets. Un essai ciblé de la protection contre les répétitions confirme qu’une réplique identique est écartée et qu’une seconde génération peut être utilisée.

[Recette SillyTavern sur le premier contact Nadia–Sami](EVALUATION_SILLYTAVERN.md)
