# Oublier le propriétaire d'un compte supprimé

> `6a1619f` · *Forget the partner owner when the account is deleted*
> jeudi 17 décembre 2026, 16:52 · 6 fichiers, +268 −1 · sur `main`

## Le changement

Un second handler écoute la suppression d'un compte. Chacun note de son côté ce qu'il a traité : si l'un échoue et recommence,
l'autre ne refait pas son travail.

---

[← précédent](2026-12-17-1651-expose-the-partner-api.md) · [index](README.md) · [suivant →](2026-12-17-1654-seed-demo-partners-and-document-the-module.md)
