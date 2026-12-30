# Retirer les anciens membres de démonstration

> `3f39595` · *Drop tombstones and stale demo members when loading fixtures*
> lundi 21 décembre 2026, 12:58 · 2 fichiers, +37 −3 · sur `main`

## Le changement

`make fixtures` garde la table des membres. Les comptes supprimés et ceux d'anciennes données y restaient. `MemberFixtures` les
retire. Les vrais membres ne sont pas touchés.

---

[← précédent](2026-12-21-1256-add-an-administrator-list-of-community-members.md) · [index](README.md) · [suivant →](2026-12-21-1502-refuse-to-publish-a-news-article-or-a-partner-without-an.md)
