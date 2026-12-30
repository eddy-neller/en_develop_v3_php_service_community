# Vérifier la limite de contacts à l'acceptation

> `099962f` · *Cap the accepted contacts when a request is accepted*
> dimanche 27 décembre 2026, 13:03 · 11 fichiers, +192 −23 · sur `main`

## En bref

La limite de 50 n'était vérifiée qu'à l'**envoi** d'une demande. Recevoir n'a pas de limite : tout accepter la dépassait.

Accepter est maintenant refusé si l'un des deux a déjà 50 contacts. Le message dit lequel.

## À retenir

Les deux membres sont bloqués avant de compter. Sans cela, deux acceptations simultanées prendraient toutes les deux la dernière
place.

---

[← précédent](2026-12-27-1246-search-members-by-username-only.md) · [index](README.md) · [suivant →](2026-12-27-1305-let-a-member-accept-a-request-they-ignored.md)
