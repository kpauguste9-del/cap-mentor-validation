> **Statut actuel — 4 décembre : désactivé à la demande de l’utilisateur.** Le professeur répond uniquement par écrit ; le bouton micro est retiré et la route de transcription refuse les requêtes en mode texte. Les instructions ci-dessous documentent le prototype historique, pas une fonction active. Modifier seulement CAP_MENTOR_STT_ENABLED ne réactive pas le parcours web.

# Dictée et interruption dans les simulations

Le bouton **Dicter ma réponse** apparaît dans une simulation en cours quand `CAP_MENTOR_STT_ENABLED=true`. Choisir **Langue parlée : Français**, autoriser le microphone et attendre **Micro actif**. Parler, puis cliquer sur **Terminer la dictée** : une pause ne termine plus l’enregistrement, ce qui permet les hésitations. Maximum 20 secondes ; la limite clôture une prise où Silero a validé de la parole. Le texte est ajouté au brouillon existant, sans envoi automatique. Le professeur peut corriger puis cliquer sur **Répondre**.

La langue parlée est un choix explicite, français par défaut, indépendant de la langue de l’interface. La voix du personnage s’arrête avant l’ouverture du microphone pour éviter de la capturer avec le professeur. Une jauge montre le signal reçu et un sélecteur permet de changer de périphérique. La fin manuelle soumet le signal capté même si Silero n’a pas validé une voix suffisamment nette ; une entrée muette produit un message explicite sans envoi. Une absence de parole validée à la limite automatique produit également un message, sans soumettre simplement du bruit.

**Réécouter ma prise** permet d’entendre exactement l’extrait envoyé à la transcription, même en cas d’erreur STT. Cet audio reste seulement en mémoire dans l’onglet, jusqu’à la prochaine prise ou au départ de la page ; il n’est pas conservé dans la base. Si la prise est tronquée, faible ou contient d’autres voix, le problème précède la reconnaissance. Si elle est fidèle mais que le texte ne l’est pas, comparer les mots attendus et obtenus pour évaluer Whisper. Un compteur indique les secondes d’attente de transcription.


Silero V5 s’exécute dans le navigateur via @ricky0123/vad-web et ONNX Runtime Web, ressources servies depuis `/vad/` par l’application, sans CDN. Le détecteur demande un signal de parole suffisant avant d’arrêter la voix du personnage. La capture demande écho annulé, réduction de bruit et canal mono ; un casque reste préférable. La détection ne comprend pas les phrases et ne reconnaît pas l’identité du locuteur. Elle ne garantit pas la séparation des voix ou l’annulation parfaite de l’écho.

Le segment est encodé WAV PCM 16 bits, mono, 16 kHz puis transmis à Laravel. La route exige une session vérifiée et la propriété d’une simulation non terminée, avec limite de débit et de taille. Laravel le transmet au moteur Python local protégé par son jeton serveur. Whisper.cpp transcrit avec le modèle multilingue `base`, sans service tiers. L’extrait est supprimé après la requête ; seul le texte envoyé volontairement dans la conversation suivra la conservation habituelle de la simulation. La page relâche les pistes audio à la fin de la dictée, à son départ ou lorsqu’elle passe en arrière-plan ; une transcription déjà envoyée continue lors d’un changement d’onglet et son résultat reste disponible ; aucune capture au chargement sans clic. Une transcription abandonnée côté navigateur peut finir côté serveur avant son nettoyage.

## Installation

Prérequis : Node/npm compatibles avec le projet, Git, CMake, compilateur C/C++, curl. `scripts/install-speech-input.sh` installe le moteur dans `$HOME/cap-mentor-runtime` par défaut, version source figée, options CPU conservatrices et vérification SHA-256 du modèle. La commande ne modifie pas `.env` et n’active aucun fournisseur de génération.

Dans `.env` :

```dotenv
CAP_MENTOR_STT_ENABLED=true
CAP_MENTOR_WHISPER_BIN=/chemin/whisper.cpp/build/bin/whisper-cli
CAP_MENTOR_WHISPER_MODEL=/chemin/whisper.cpp/models/ggml-base.bin
```

Exécuter `php artisan config:clear`, redémarrer le moteur Python, puis `npm run build`. Les commandes build/dev préparent les ressources Silero et WebAssembly locales. `public/vad` est généré, ignoré de Git et doit être inclus dans le déploiement avec `public/build`. L’exemple distribué conserve le micro désactivé.

Le navigateur nécessite HTTPS ou localhost/127.0.0.1, avec autorisation microphone. La reconnaissance française a été testée ; les modes anglais/arabe/automatique sont proposés selon la langue d’interface, mais leur précision et la darija demandent une évaluation séparée. Le moteur base n’est pas une transcription continue instantanée : délai de plusieurs dizaines de secondes possible sur la machine actuelle. Une seule transcription locale simultanée est admise par processus ; les suivantes reçoivent une erreur réessayable. Les trames captées sont bornées à 20 secondes et la capture se ferme à cette limite ; un garde-fou de 30 secondes ferme également une capture qui ne produit pas de trames ; une prise de parole est arrêtée après environ 18 secondes pour respecter le plafond de 20 secondes avec les marges audio.

Ce lot n’intègre ni coordinateur de classe complet ni politique PPO entraînée. Silero est la détection de parole, Whisper la transcription, Piper la synthèse vocale. L’apprentissage par renforcement reste distinct.

Références : https://github.com/ricky0123/vad ; https://github.com/snakers4/silero-vad ; https://github.com/ggml-org/whisper.cpp ; https://onnxruntime.ai/.

Si la jauge reste à zéro : vérifier le périphérique choisi, les permissions et la sourdine système. Sur la machine locale Linux, `wpctl get-volume @DEFAULT_AUDIO_SOURCE@` permet de voir le statut MUTED ; activer le microphone dans les paramètres système avant de dicter. Le chargement du détecteur précède maintenant l’ouverture de la capture.
