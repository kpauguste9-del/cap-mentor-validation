# Évaluation de SillyTavern sur Cap Mentor

## Protocole

Recette du 30 novembre 2026. SillyTavern 1.19.1 est installé dans un checkout séparé, commit `82b64a45c34facbc98ff4b9f33c067d3ccab6a17`. Le serveur écoute uniquement sur `127.0.0.1`. Deux fiches fictives sont créées et relues via l’API fournie. Un groupe Nadia–Sami utilise l’ordre de prise de parole de sa liste. Le navigateur refuse les requêtes hors origine et instrumente l’appel au microphone.

La génération utilise le même binaire llama.cpp b7480 et le même GGUF Qwen2.5-1.5B-Instruct Q4_K_M que la recette Laravel. SillyTavern se connecte au serveur local via son fournisseur Custom OpenAI. Les voix sont partagées avec la recette Cap Mentor. L’extension de synthèse OpenAI Compatible envoie le texte à une passerelle de test locale. Celle-ci appelle l’adaptateur Piper et encode le WAV en MP3 pour SillyTavern. La passerelle sert à mesurer l’intégration, avec une correspondance explicite entre Nadia et SIWIS, puis entre Sami et UPMC.

Le sujet commun est le premier contact après des expériences d’aide décevantes. La comparaison ne mesure pas la latence à prompt égal. SillyTavern génère deux réponses groupées après un seul message du professeur. Cap Mentor change de locuteur après la deuxième réponse écrite. Les [mesures d’Open-LLM-VTuber natif](BENCHMARK_CAP_MENTOR.md#mesures) portent sur l’exercice antérieur consacré aux fractions. Elles ne servent pas à classer la vitesse des deux applications.

## Résultats observés

- Deux réponses générées après le message écrit du professeur, en **6,388 secondes au total** pour ce passage unique sur CPU. Les deux fiches, l’attribution des répliques et l’historique ont été retrouvés après rechargement.
- Le navigateur a décodé et commencé à lire les deux MP3. Nadia utilise SIWIS (61 588 octets, 15,386 s), Sami utilise UPMC (20 942 octets, 5,2245 s). Ces longueurs correspondent à deux répliques différentes et ne mesurent pas la vitesse de synthèse.
- Le tour de Nadia conserve l’inquiétude initiale et évoque les essais précédents. Sami répond « Je suis désolé, mais je ne peux pas répondre à cette question », alors que le professeur lui demande de nommer une difficulté en maths. La prise de parole fonctionne. La réponse de Sami ne remplit pas le rôle pédagogique attendu dans cet essai.
- Aucun appel à `getUserMedia` et aucune requête hors origine n’ont été détectés côté navigateur sur ce parcours. Les mises à jour automatiques, le téléchargement des modèles d’extensions et celui des tokeniseurs sont désactivés pour la recette.

## Comparaison fonctionnelle

| Critère | SillyTavern | Open-LLM-VTuber | Intégration Cap Mentor |
|---|---|---|---|
| Personnages | Deux fiches distinctes, groupe et ordre de participation configurables. | Configuration des personnages, groupes et profils d’agent en amont. | Fiches métier contrôlées et alternance pilotée par le scénario. |
| Interaction | Saisie écrite et génération locale via le fournisseur Custom OpenAI. | L’entrée texte est prise en charge. Le frontend natif a demandé le microphone dans la recette antérieure. | Saisie écrite et lecture vocale, sans interface de capture. |
| Voix | Extension et fournisseur local configurables. Deux voix via la passerelle de recette. | Piper local par le moteur TTS intégré, avec diffusion audio dans la recette native. | Adaptateur Piper amont isolé, WAV servi par Laravel. |
| Avatar | La recette couvre les fiches, le groupe et les voix. Le rendu VRM reste à tester. | Live2D et synchronisation dans le frontend amont. Les droits des SDK et ressources sont à qualifier séparément. | Portrait animé selon l’amplitude. Visèmes et avatar professionnel à qualifier. |
| Historique et pédagogie | Reprise du groupe. Critères de jugement et connexion aux comptes Laravel à développer pour ce cas d’usage. | Historique local. Intégration Laravel et évaluation métier à développer si le socle natif est retenu. | Historique privé par compte, état de scénario et bilan pédagogique, avec qualité à valider. |
| Licence | Code sous AGPL-3.0. Examiner les obligations avant toute intégration ou modification déployée. | Code sous MIT, avec conditions distinctes sur Live2D et les ressources. | Licences des poids, des voix et des composants à qualifier avant distribution ou pilote réel. |

SillyTavern est adapté à l’expérimentation des personnages et de la prise de parole. Open-LLM-VTuber a un socle d’incarnation animé à investiguer si l’avatar professionnel devient prioritaire. Laravel reste le point d’intégration des comptes et du parcours pédagogique.

[Source SillyTavern et licence](https://github.com/SillyTavern/SillyTavern/tree/82b64a45c34facbc98ff4b9f33c067d3ccab6a17) · [Audit Open-LLM-VTuber](AUDIT_OPEN_LLM_VTUBER.md) · [Recette exacte du simulateur Laravel](15_RESULTATS_TESTS.md)
