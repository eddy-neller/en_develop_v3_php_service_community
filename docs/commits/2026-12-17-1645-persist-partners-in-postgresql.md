# Enregistrer les partenaires

> `2c9a14d` · *Persist partners in PostgreSQL*
> jeudi 17 décembre 2026, 16:45 · 10 fichiers, +885 −1 · sur `main`

## Le changement

- La liste filtre **en SQL** ce que le lecteur a le droit de voir : le total et les pages ne trahissent pas les partenaires en
  attente.
- Le compteur de clics n'est écrit que par sa propre requête. Enregistrer un partenaire ne peut pas l'écraser.
- `owner_id` n'est lié à aucune table : le compte vit dans Identity.

---

[← précédent](2026-12-17-1643-add-the-partner-domain.md) · [index](README.md) · [suivant →](2026-12-17-1645-store-partner-images-in-the-service-bucket.md)
