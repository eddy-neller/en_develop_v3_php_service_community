# Reconstruire le cache avant de mesurer

> `f35b499` · *Rebuild the test cache before measuring coverage*
> mardi 15 décembre 2026, 20:42 · 2 fichiers, +18 −6 · sur `main`

## Le changement : `bin/coverage`

En test, Symfony ne surveille aucun fichier. Après un changement de branche, l'ancien cache citait une classe disparue.
`cache:clear` le jette ; `cache:warmup` ne faisait que le compléter.

---

[← précédent](2026-12-15-2037-cover-the-whole-presentation-layer.md) · [index](README.md) · [suivant →](2026-12-16-1420-document-why-the-cqrs-bus-interfaces-live-in-application.md)
