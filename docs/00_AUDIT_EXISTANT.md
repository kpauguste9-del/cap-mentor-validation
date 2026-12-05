# Audit de reprise de Cap Mentor AI Engine

La branche de développement part de `codex/cap-mentor-ai-engine` au commit `7cc00e2`. Elle contient Laravel, Inertia et React, ainsi qu’un adaptateur FastAPI pour un moteur de langage local et Piper. Les simulations sont privées et l’historique est chiffré. L’activation se fait par configuration et reste désactivée par défaut. Le développement utilise une base SQLite de recette distincte.

Le PDF de maquette fournit la référence visuelle, hors dernière page. La maquette propose une interaction vocale. Le cahier des charges récent fixe une saisie exclusivement écrite et une réponse orale. Ce contrat prévaut pour le simulateur. Les données employées lors de la recette sont fictives. Aucun document métier et aucune donnée de production n’ont été chargés dans les services d’inférence.

## Environnement de recette

- Linux x86-64, trois CPU visibles, quota de deux CPU, 8 Gio de mémoire au niveau du conteneur. Aucun GPU exposé.
- PHP 8.4.23, Python 3.12.14, npm et Chromium. PHP et les environnements dépendants de Python sont isolés dans le répertoire de travail.
- Open-LLM-VTuber 1.2.1 épinglé à `992309c0aa19845960228f880013d4685fde93b5`, avec son sous-module web. Le moteur intégré réutilise le module Piper. Le frontend natif et Live2D sont décrits dans l’audit de la branche de départ.
- llama.cpp b7480, binaire CPU. Qwen2.5-1.5B-Instruct Q4_K_M, SHA-256 `6a1a2eb6d15622bf3c96857206351ba97e1af16c30d7a74ee38970e434e9407e`. Piper 1.8.0 avec SIWIS et UPMC.

## Références

- [Audit technique de l’amont et licences](AUDIT_OPEN_LLM_VTUBER.md)
- [Comparatif des configurations de la branche de départ](BENCHMARK_CAP_MENTOR.md)
- [Installation, configuration et intégration Laravel](CAP_MENTOR_AI_ENGINE.md)
- [Résultats du scénario de premier contact](15_RESULTATS_TESTS.md)
