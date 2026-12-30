# Faire d'un clic sur un partenaire un événement

> `2161cd7` · *Record a domain event when a partner is clicked*
> vendredi 18 décembre 2026, 17:48 · 11 fichiers, +237 −20 · sur `main`

## En bref

Le clic ne prévenait personne : le cache gardait l'ancien nombre. Il publie maintenant `PartnerClickedEvent` *(nouveau)*, qui
vide ce cache.

Le compteur reste écrit par « + 1 » en SQL : deux clics simultanés comptent toujours pour deux.

---

[← précédent](2026-12-18-1747-expose-the-jukebox-api.md) · [index](README.md) · [suivant →](2026-12-18-1749-record-a-domain-event-when-a-portfolio-site-is-clicked.md)
