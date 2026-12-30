# Couvrir l'API des contacts, cas exacts et cas limites

> `40c307d` · *Cover the contact API with exact and edge cases*
> mardi 29 décembre 2026, 17:47 · 1 fichier, +456 −35 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Listes | contenu, ordre, pages ; chacun ne voit que ses propres demandes |
| Limites | 50 demandes sans réponse, 200 contacts, et ce qu'on peut encore faire une fois à la limite |
| Qui peut quoi | l'auteur retire, le destinataire répond, un admin n'a aucun droit particulier |
| Refus | chaque ligne est relue après coup ; chaque refus est vérifié en français |

---

[← précédent](2026-12-29-1737-accept-accents-and-surrounding-spaces-in-a-site-address.md) · [index](README.md) · [suivant →](2026-12-29-1754-refuse-the-contact-request-of-a-deleted-account.md)
