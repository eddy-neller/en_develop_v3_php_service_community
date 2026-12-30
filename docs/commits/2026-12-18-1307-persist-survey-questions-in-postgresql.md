# Enregistrer les sondages

> `06d7330` · *Persist survey questions in PostgreSQL*
> vendredi 18 décembre 2026, 13:07 · 11 fichiers, +1130 −1 · sur `main`

## À retenir

Un vote est une seule requête « + 1 ». Quand un administrateur change les réponses, leurs lignes sont bloquées et les votes
relus : un vote arrivé entre-temps provoque un refus, au lieu de disparaître avec la réponse supprimée.

---

[← précédent](2026-12-18-1303-add-the-survey-domain.md) · [index](README.md) · [suivant →](2026-12-18-1311-add-the-survey-use-cases.md)
