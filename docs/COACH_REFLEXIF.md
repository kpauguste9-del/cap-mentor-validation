# Coach réflexif

Le coach accueille le professeur et lui demande comment s’est passée sa journée. Il l’aide ensuite à revenir sur un moment précis. Le coach écrit et parle, le professeur répond par écrit. Le miroir des gestes professionnels ne sert pas de grille. Il sert à choisir une question ouverte, puis le professeur compare lui-même sa pratique à ce miroir. Le coach ne note pas, ne juge pas et reprend les mots du professeur dans la synthèse.

## Déroulé

| Étape | Intervention du coach | Décision prise par Laravel |
|---|---|---|
| Accueil | Salutation selon l’heure et le prénom, puis question sur la journée | Aucune |
| Moment | Accueil de l’état exprimé (journée difficile, positive ou neutre), puis demande d’un moment précis | Ton de l’accueil d’après des indices lexicaux |
| Miroir | Question liée à un geste | Le geste est choisi d’après les indices du récit, sinon d’après l’objectif du profil |
| Pistes | Ce que le professeur garderait et ce qu’il essaierait autrement | Aucune |
| Synthèse | La piste du professeur, citée mot pour mot, puis la piste du miroir et sa source | Compétence d’entraînement associée au geste |

Les questions alternent quand un geste a déjà été exploré. Les cinq miroirs sont : climat de confiance, étayage et ajustement, tissage et sens, pilotage de la séance, alliance avec la famille. Les formulations de `config/coach.php` sont originales. Elles s’inspirent de Schön (1983), de Korthagen (ALACT, 2001), de Gibbs (1988) et du multi-agenda de Bucheton et Soulé (2009). Le rapprochement avec le référentiel MGP reste à arbitrer avec le responsable pédagogique (voir DECISIONS.md).

## Du coach à l’entraînement

Après la synthèse, **M’entraîner sur ce geste** génère une situation privée avec le moteur local et ouvre la simulation orale. Le lancement est idempotent et une seule simulation est liée à chaque échange.

## Retours de l’équipe pédagogique

Dans **Accompagnement**, un compte pédagogique ou administrateur avec double authentification confirmée choisit un professeur, un geste et le cadre d’une situation, en 120 caractères maximum et sans nom. Une observation interne est facultative. Le professeur ne voit jamais ces retours.

Lors de la prochaine génération, un retour en attente l’emporte sur le critère sans citation du bilan. Depuis le coach, seul un retour portant sur la même compétence est utilisé. Seuls la compétence et le cadre sont transmis au moteur. L’observation interne reste dans Laravel. Le retour est marqué « utilisé » une fois la situation enregistrée et ne peut plus être supprimé.

## Pilotes et fournisseurs

- `CAP_COACH_ENABLED=false` par défaut.
- `CAP_COACH_DRIVER=scripted` par défaut : questions éditoriales, aucun appel réseau.
- `CAP_COACH_DRIVER=local` : l’adaptateur FastAPI (`POST /coach`) reformule la question avec le modèle local. Laravel rejette une sortie qui ne se termine pas par une question ou qui sort des bornes de longueur. Il revient alors au texte éditorial, ainsi qu’en cas d’indisponibilité du moteur. Le prénom et l’identifiant ne sont jamais transmis.
- La voix (**Écouter**) et l’entraînement exigent `CAP_MENTOR_SIMULATION_ENABLED=true` et le moteur local. La voix du coach utilise SIWIS.

Aucun fournisseur hébergé n’est appelé. Un fournisseur externe ne sera branché qu’après l’autorisation prévue dans CAP_MENTOR_AI_ENGINE.md.

## Données

Les échanges sont chiffrés au repos et expirent après `CAP_COACH_RETENTION_DAYS` (30 jours par défaut). La purge horaire `cap:purge-simulations` les supprime. Le professeur peut supprimer l’échange en cours. Le cadre et l’observation des retours d’équipe sont également chiffrés. La durée de conservation de ces retours reste à fixer avec le responsable du traitement.

## Interface

La conversation utilise le composant officiel **Message Scroller** de shadcn (`@shadcn/react` 0.3.1, `resources/js/components/ui/message-scroller.tsx`) et le composant **Message**. Les fichiers viennent du registre `new-york-v4` et sont adaptés aux alias du projet. L’utilitaire CSS `scroll-fade-b` est défini dans `app.css`. La réponse du professeur s’affiche immédiatement. Ctrl + Entrée envoie la réponse. En cas de conflit entre onglets, le texte reste dans la zone de saisie et un bouton recharge la conversation.



## Limites

La détection du geste repose sur des indices lexicaux. Elle peut se tromper sur un récit ambigu, sans conséquence pour le professeur, puisque le miroir n’évalue rien. La qualité des reformulations du modèle 1,5B n’a pas été évaluée sur des récits réels. Les questions et les pistes attendent la validation du responsable pédagogique.
