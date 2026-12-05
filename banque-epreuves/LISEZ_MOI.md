# Banque d’épreuves de mathématiques — Lycée Maroc

**Édition du 8 novembre 2026 — base initiale non exhaustive.**

Ce kit centralise **545 liens publics d’évaluations** pour aider un professeur débutant à préparer, vérifier, adapter et exploiter des épreuves. Il distingue le cursus marocain du cursus français de Louis Massignon.

## Fichiers à ouvrir

1. **`Catalogue_maths_Maroc.html`** — catalogue autonome avec recherche, filtres, liens et export CSV. Ouvrir dans un navigateur.
2. **`Index_epreuves_maths_Maroc.xlsx`** — base complète, statistiques, sources, grille de conception d’une épreuve et suivi d’utilisation.
3. **`Guide_professeur_debutant.docx`** — méthode de travail, checklists, plan d’action sur quatre semaines et fiches pratiques.
4. **`donnees/epreuves.csv`** — 545 lignes, encodage UTF-8 avec BOM, séparateur virgule.
5. **`donnees/sources.csv`** — sources, niveau d’intégration et précautions.

## Contenu quantifié

- 134 liens classés « Examen national » ;
- 17 liens classés « Examen régional » ;
- 20 documents rattachés aux archives Louis Massignon ;
- 6 sources effectivement intégrées au catalogue, plus des références complémentaires.

Ces chiffres mesurent **les liens indexés**, pas le nombre de sujets uniques : des doublons entre plateformes sont possibles. Ils ne mesurent pas non plus la couverture de tous les lycées du Maroc.

## Précautions obligatoires

- Vérifier chaque document avant utilisation : cursus, niveau, filière, année, langue, programme, chapitre, durée, barème et correction.
- Une épreuve présentée comme officielle par une plateforme reste indexée comme **« officielle signalée — source secondaire »**.
- Un corrigé d’enseignant ou de plateforme est traité comme une **proposition**, sauf preuve de son statut officiel.
- Ne pas inventer un établissement ou une année manquante ; conserver « Non indiqué » jusqu’à vérification.
- Respecter les droits d’utilisation et anonymiser les copies d’élèves. En cas de doute, partager le lien plutôt que redistribuer le PDF.

## Organisation Drive recommandée

```text
01_CURSUS_MAROCAIN/
  TC/  1BAC/  2BAC/
    filière / année / type_évaluation
02_CURSUS_FRANCAIS/
  Louis_Massignon/Seconde/année
03_REFERENTIELS_OFFICIELS/
04_CORRIGES/
05_VERSIONS_ADAPTEES/
99_A_TRIER/
Index_epreuves_maths_Maroc.xlsx
```

Nom de fichier conseillé : `CURSUS_Niveau_Filiere_Type_Annee_Semestre_Etablissement_V01.pdf`.

## Mise à jour

Le script `scripts/collecter_sources.py` consulte les pages publiques et reconstruit les données. Les titres, rubriques et noms de fichiers servent à inférer certaines métadonnées : une relecture humaine est indispensable. Le script `scripts/generer_livrables.py` reconstruit le classeur, le guide et le catalogue.

```bash
python scripts/collecter_sources.py
python scripts/generer_livrables.py
```

Dépendances Python : `requests`, `beautifulsoup4`, `openpyxl`, `python-docx`.

## Prochaine phase recommandée

1. Choisir une classe prioritaire et valider 20 à 30 sujets réellement utilisables.
2. Dédoublonner par contenu et compléter les chapitres, langues, durées et établissements après lecture.
3. Contacter les lycées partenaires pour obtenir des archives internes autorisées, notamment Louis Massignon pour première et terminale.
4. Ajouter les cadres de référence officiels à jour et les relier à chaque filière.
5. Enrichir progressivement les filières techniques et les établissements actuellement absents.
