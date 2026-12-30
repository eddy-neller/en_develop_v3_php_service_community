# Dire qu'un PATCH supprime les traductions absentes

> `10360bd` · *Document that a PATCH deletes omitted translations*
> mardi 29 décembre 2026, 12:15 · 3 fichiers, +3 −2 · sur `main`

## En bref

Un champ traduit est remplacé **en entier**. Envoyer `{"title": {"en": "News"}}` supprime donc le titre
français. C'est le comportement voulu, mais la documentation ne le disait pas, et rien ne signalait la perte.

## Le changement

La description OpenAPI du `PATCH` le dit maintenant, dans `ArticleResource.php`, `PartnerResource.php` et
`SiteResource.php` : « a language left out is deleted ».

Aucun comportement ne change.

---

[← précédent](2026-12-28-2238-ignore-an-unreadable-text-in-the-query-parameters.md) · [index](README.md) · [suivant →](2026-12-29-1226-cover-the-portfolio-api-with-exact-and-edge-cases.md)
