# Remplacer les exemples du shop par ceux du service

> `de35c88` · *Replace the shop examples of the docs with this service's own*
> lundi 28 décembre 2026, 17:47 · 7 fichiers, +34 −42 · sur `main`

## En bref

Les guides de ce service ont été recopiés du shop à sa création. Ils citaient encore `Money`, `AddToCart`,
`ShopCart` ou `Product`, qui n'existent pas ici. Un exemple introuvable ne se vérifie pas, et un agent ou un
développeur qui le cherche perd du temps. Chaque exemple nomme maintenant une classe de ce service, ou
disparaît quand aucune ne convient.

## Fichier par fichier

| Fichier | Exemples remplacés |
|---|---|
| `src/Application/AGENTS.md` | `AddToCartTest` → `PostSignatureTest`, calculs de prix → `CategoryPosition::atMost()` |
| `src/Domain/AGENTS.md` | `Money` → `CategoryPosition` et `SiteDate` |
| `src/Infrastructure/AGENTS.md` | noms d'entités et d'index : `SignatureEntity`, `ContactRequesterIdx`… |
| `src/Presentation/AGENTS.md` | `ShopCart` → `ContactResource`, `CustomerUserTrait` → `MemberProfileProcessorTest` |
| `docs/redis_query_cache.md`, `docs/src/…/Pagination.md` | l'histoire du module `Shop` disparaît |
| `HandlerConventionTest.php` | un commentaire |

## Ce qui n'a pas changé

Les règles. Seuls leurs exemples changent.

---

[← précédent](2026-12-28-1725-quote-a-business-rule-that-still-exists-in-the-agents-files.md) · [index](README.md) · [suivant →](2026-12-28-1754-describe-this-services-own-cache-and-classes-in-the-docs.md)
