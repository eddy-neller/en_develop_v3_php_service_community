# Couvrir l'API de la messagerie, cas exacts et cas limites

> `676839a` · *Cover the mailbox API with exact and edge cases*
> mardi 29 décembre 2026, 18:01 · 1 fichier, +599 −59 · sur `main`

## En bref

Même travail que pour les modules précédents. Aucun code de production ne change.

## Ce que les tests couvrent en plus

| Sujet | Exemple |
|---|---|
| Limites | 80 non lus, 2000 messages, 8 destinataires, 30 messages choisis à la fois |
| Boîte pleine | le message est refusé pour **tous** les destinataires, pas seulement pour celui-là |
| Copies | chacun ne touche que la sienne ; la dernière copie d'un message sans expéditeur l'efface |
| Textes | bornes, retours à la ligne, émojis, gardés tels quels |
| Refus | tous les messages et toutes les copies sont relus ; chaque refus est vérifié en français |

---

[← précédent](2026-12-29-1755-ignore-an-empty-state-filter.md) · [index](README.md) · [suivant →](2026-12-29-1804-refuse-the-message-of-a-deleted-account.md)
