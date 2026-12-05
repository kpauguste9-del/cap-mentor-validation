# Situations tirées du terrain

## Fondement
`cap-feedback.ods` réunit 2 882 retours de familles et d’élèves (niveau, matière, commentaire), dont 2 780 non vides. Le fichier contient des noms de professeurs, d’élèves et de parents. Il est exclu de git et n’est jamais envoyé à un fournisseur. Seuls des thèmes et des ordres de grandeur en sont tirés, par une détection de mots-clés (approximative, à confirmer par relecture humaine).

Le corpus est très majoritairement positif. Les qualités les plus citées sont :
- le suivi (≈ 172 retours) ;
- la patience (≈ 160) ;
- la clarté (≈ 158) ;
- la capacité à motiver (≈ 155).

Les plaintes sont rares mais concrètes :
- rythme ou programme (≈ 33 retours) ;
- explications trop rapides (≈ 40) ;
- cours annulés (≈ 15) ;
- retards (≈ 14) ;
- démotivation (≈ 12) ;
- manque d’exercices avant un contrôle (≈ 12) ;
- parent qui réexplique à la maison (≈ 11) ;
- demande de changement de professeur (≈ 10).

## Banque
`config/field_scenarios.php` contient 11 situations, dont 4 en écoute, 3 en clarté et 4 en prochaine étape. Chacune indique son thème, la proportion de retours qui la fonde, une persona, une première réplique et un critère de réussite tiré des pratiques saluées. Les prénoms ont été vérifiés : aucun n’apparaît dans le corpus. Matières, niveaux et jours ont été déplacés pour qu’aucune famille ne se reconnaisse. Une situation (« famille ravie ») entraîne à ne pas prolonger artificiellement les cours.

## Utilisation
- Simulation : section « Situations tirées du terrain » sous le catalogue. La carte est figée et la voix est celle du parent ou de l’élève.
- Après le bilan, les cadres envoyés au moteur pour générer une situation adaptative viennent de `settings` (thèmes terrain par compétence).
- Si la génération échoue ou si le moteur est arrêté, la banque fournit une situation de la même compétence, en évitant celles déjà jouées. Avant, l’application renvoyait une erreur.
- Les retours de l’équipe pédagogique restent prioritaires sur ces cadres.

Contenu à valider par le responsable pédagogique. Pour rejouer l’analyse sur un nouvel export, procéder localement, hors dépôt, et ne reporter que des effectifs.
