# Couvrir l'API des sondages, cas exacts et cas limites

> `9ebedf2` · *Cover the survey API with exact and edge cases*
> mardi 29 décembre 2026, 13:38 · 1 fichier, +565 −0 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Listes | ordre, total et pages ; tri par nombre de réponses ; recherche dans une réponse |
| Publication | seul l'admin voit et demande les questions non publiées |
| Écriture | chaque refus est suivi d'une relecture : rien n'a changé |
| Votes | un vote compte pour **un**, quoi que dise la requête |
| Réponses | elles se remplacent tant que personne n'a voté |

## À retenir

Les trois commits qui suivent portent sur ce même module : une régression (`36af5c3`), une documentation
incomplète (`714d407`) et une erreur 500 (`a87b617`).

---

[← précédent](2026-12-29-1312-run-the-pipeline-before-a-merge-not-after-it.md) · [index](README.md) · [suivant →](2026-12-29-1339-accept-a-null-id-for-a-new-survey-answer-again.md)
