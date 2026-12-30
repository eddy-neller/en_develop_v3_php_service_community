# Séparer deux limites de contacts

> `cdf9b99` · *Limit contacts to 200 and unanswered requests to 50*
> dimanche 27 décembre 2026, 14:08 · 16 fichiers, +167 −103 · sur `main`

## En bref

Les demandes **reçues** comptaient dans la limite de 50. Un membre pouvait donc être empêché de demander quelqu'un, à cause de
demandes qu'il n'avait pas choisies.

| Limite | Valeur |
|---|---|
| contacts acceptés | 200 |
| demandes envoyées, pas encore acceptées | 50 |

Une demande ignorée compte encore, car son auteur la voit toujours « en attente ». La retirer libère une place.

---

[← précédent](2026-12-27-1351-document-the-locks-this-service-really-takes.md) · [index](README.md) · [suivant →](2026-12-27-1411-uncount-the-authors-of-a-deleted-topic-in-a-fixed-order.md)
