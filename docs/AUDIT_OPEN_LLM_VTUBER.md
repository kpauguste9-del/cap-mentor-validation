# Audit d’Open-LLM-VTuber 1.2.1

Recette sur le commit `992309c0aa19845960228f880013d4685fde93b5`, frontend `06a659b114fff788cf0daaa86e484576db4975bf`. Les chemins du tableau sont relatifs à `src/open_llm_vtuber/` sauf indication.

| Fonction | Point d’entrée et comportement |
|---|---|
| Démarrage | `run_server.py`, `run()` synchronise `conf.yaml`, valide la configuration et démarre Uvicorn. `server.py`, `WebSocketServer.initialize()` initialise le contexte et `__init__()` monte routes et assets. |
| Frontend | `frontend/index.html` charge le bundle `frontend/assets/main-nu7uwxNJ.js` du sous-module. `frontend/libs/` contient Cubism, ONNX et le VAD navigateur. Le bundle initialise les médias et le rendu WebGL. |
| Sessions et transport | `routes.py`, `init_client_ws_route()` raccorde `/client-ws` à `WebSocketHandler`. `websocket_handler.py` maintient les contextes et objets WebSocket par client, émet `start-mic` dans `_send_initial_messages()` et distribue les messages. Routes web-tool et proxy distinctes. |
| Entrée texte | `WebSocketHandler._handle_conversation_trigger()` délègue au gestionnaire de `conversations/conversation_handler.py`. `conversations/conversation_utils.py`, `process_user_input()` rend une chaîne telle quelle et utilise l’ASR pour une entrée audio. |
| Personnages | `config_manager/character.py`, `CharacterConfig`, `characters/` et `conf.yaml` décrivent la persona, la voix et le modèle. `ServiceContext` crée les moteurs, les échange entre profils et compose les consignes de persona et d’expression. |
| Agents | `agent/agent_factory.py`, `AgentFactory.create_agent()` choisit BasicMemoryAgent, Letta ou Hume. `agent/agents/basic_memory_agent.py`, `chat_with_memory()` orchestre les blocs de génération, outils optionnels et historique. `conversations/group_conversation.py` et `chat_group.py` gèrent le multi-agent natif. |
| Inférence locale | `agent/stateless_llm_factory.py` instancie `OllamaLLM` ou un backend compatible OpenAI. `agent/stateless_llm/ollama_llm.py` précharge via `/api/chat`. `openai_compatible_llm.py`, `AsyncLLM.chat_completion()` itère les fragments du flux. `llama_cpp_llm.py` fournit une autre intégration locale. |
| Mémoire | `BasicMemoryAgent.set_memory_from_history()` restaure les tours et `chat_history_manager.py` stocke le contexte dans des fichiers groupés par personnage. Les opérations d’historique du WebSocket sont adaptées à une instance locale mono-utilisateur. |
| Synthèse et streaming | `conversations/single_conversation.py`, `process_single_conversation()` itère les phrases. `agent/transformers.py` et `utils/sentence_divider.py` découpent le flux. `conversations/tts_manager.py`, `TTSTaskManager` planifie et réordonne les segments. `tts/tts_factory.py` sélectionne le fournisseur et `tts/piper_tts.py`, `TTSEngine` charge le modèle Piper. |
| Visage et audio | `model_dict.json` et `live2d_model.py`, `Live2dModel`, mappent les émotions vers les expressions. `utils/stream_audio.py`, `prepare_audio_payload()` fournit WAV base64, volumes, fenêtre temporelle et actions. Cubism utilise le modèle, ses mouvements et ses expressions. |
| Ouverture réseau | `config_templates/conf.default.yaml` active Edge TTS et des outils MCP par défaut. `ServiceContext._init_mcp_components()` initialise les outils si demandés. `server.py` sert des fichiers et autorise CORS largement. Le WebSocket ne doit pas être exposé à des comptes Laravel comme interface de production. |
| Empreinte | `pyproject.toml` et `uv.lock` incluent Torch, Sherpa-ONNX, des fournisseurs externes et leurs SDK. La recette native CPU a utilisé le verrou amont, un Torch CPU et Piper. L’adaptateur Laravel installe seulement la synthèse, le client HTTP et le serveur API. |

La documentation explique l’installation et la séparation des termes Live2D. Le modèle Mao, les fichiers Cubism, les voix et les poids sont des dépendances distinctes avec leurs propres droits. [Sources](https://github.com/Open-LLM-VTuber/Open-LLM-VTuber/tree/992309c0aa19845960228f880013d4685fde93b5) · [Démarrage](https://open-llm-vtuber.github.io/docs/quick-start) · [Sous-module web](https://github.com/Open-LLM-VTuber/Open-LLM-VTuber-Web/tree/06a659b114fff788cf0daaa86e484576db4975bf)

## Revue des projets

Métadonnées GitHub et disponibilité des README relevées le 30 novembre 2026. La date correspond au dernier push indiqué par GitHub. Les licences de code ne couvrent pas automatiquement les poids et assets.

| Dépôt | Licence du code | Dernier push | Compatibilité ou résultat de la revue |
|---|---|---|---|
| [Open-LLM-VTuber](https://github.com/Open-LLM-VTuber/Open-LLM-VTuber) | MIT et licences séparées | 2026-05-15 | MIT dans LICENSE. Live2D sous conditions séparées. Adaptateur Piper utilisé. |
| [SillyTavern](https://github.com/SillyTavern/SillyTavern) | AGPL-3.0 | 2026-11-22 | Fiches de personnage étudiées. Champs adaptés au métier sans importer le code AGPL. |
| [generative_agents](https://github.com/joonspk-research/generative_agents) | Apache-2.0 | 2024-08-05 | Référence de simulation et de réflexion. La pile d’origine ne convient pas telle quelle pour le local. |
| [letta](https://github.com/letta-ai/letta) | Apache-2.0 | 2026-10-18 | Mémoire persistante disponible. Stack et déploiement supplémentaires pour une conversation de six tours. |
| [langgraph](https://github.com/langchain-ai/langgraph) | MIT | 2026-11-29 | Graphe et checkpointer SQLite disponibles pour l’essai C. |
| [ai-town](https://github.com/a16z-infra/ai-town) | MIT | 2026-11-25 | Conversations multi-personas. Dépendance Convex et orchestration plus étendues que le parcours requis. |
| [pipecat-flows](https://github.com/pipecat-ai/pipecat-flows) | BSD-2-Clause | 2026-07-05 | Dépôt archivé. Modèle de transitions utile comme référence. |
| [TalkingHead](https://github.com/met4citizen/TalkingHead) | MIT | 2026-11-04 | Moteur 3D et module de visèmes français. Avatar MPFB CC0, séparé des échantillons non commerciaux. |
| [MuseTalk](https://github.com/TMElyralab/MuseTalk) | MIT | 2026-11-19 | Environnement de calcul vidéo et poids distincts. Latence interactive CPU à qualifier. |
| [LivePortrait](https://github.com/KwaiVGI/LivePortrait) | Voir les conditions par composant | 2026-06-01 | Licence de code de type MIT avec variantes de modèles distinctes. Les conditions des modèles de détection faciale doivent être contrôlées. |
| [kokoro](https://github.com/hexgrad/kokoro) | Apache-2.0 | 2025-08-06 | Modèle local et voix française ff_siwis. L’essai compare la synthèse, avec requalification des autres voix requise. |
| [MeloTTS](https://github.com/myshell-ai/MeloTTS) | MIT | 2024-12-24 | Support du français mentionné. Chaîne de phonémisation et poids à qualifier avant adoption. |
| [alltalk_tts](https://github.com/erew123/alltalk_tts) | AGPL-3.0 | 2026-01-09 | Serveur remplaçable mais choix de voix et licences des moteurs hébergés à qualifier séparément. |
| [F5-TTS](https://github.com/SWivid/F5-TTS) | MIT | 2026-11-26 | Code MIT. Les poids préentraînés officiels listent CC BY-NC 4.0. |
| [ollama](https://github.com/ollama/ollama) | MIT | 2026-11-29 | Backend local pris en charge en natif et par l’adaptateur. |
| [llama.cpp](https://github.com/ggml-org/llama.cpp) | MIT | 2026-11-30 | Binaire CPU et API compatible OpenAI vérifiés. |
| [pydantic-ai](https://github.com/pydantic/pydantic-ai) | MIT | 2026-11-29 | Sorties structurées possibles. L’adaptateur utilise déjà la validation Pydantic. |
| [transitions](https://github.com/pytransitions/transitions) | MIT | 2025-09-11 | Machine à états adaptée à une extension. Les trois états actuels tiennent dans un enum. |
| [promptfoo](https://github.com/promptfoo/promptfoo) | MIT | 2026-11-30 | Assertions utiles pour une future batterie de scénarios, avec fournisseurs de test locaux. |
| [deepeval](https://github.com/confident-ai/deepeval) | Apache-2.0 | 2026-11-29 | Cadre de mesure pour une recette humaine comparative. Les juges LLM tiers sont exclus des dialogues Cap Mission. |
