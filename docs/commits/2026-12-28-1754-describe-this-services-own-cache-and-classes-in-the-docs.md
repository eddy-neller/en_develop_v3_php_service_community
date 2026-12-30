# Décrire le vrai cache et les vraies classes du service

> `3fed305` · *Describe this service's own cache and classes in the docs*
> lundi 28 décembre 2026, 17:54 · 6 fichiers, +85 −58 · sur `main`

## En bref

La suite du commit précédent, pour ce qui venait cette fois d'**identity**. La page du cache portait même
l'avertissement « à réécrire ». C'est fait : elle décrit les 26 lectures réellement mises en cache.

## Fichier par fichier

### `docs/redis_query_cache.md`

Deux tableaux portent l'essentiel :

- **ce qui est en cache** : les 26 lectures, module par module, avec leurs étiquettes. Les 12 autres sont
  nommées aussi, avec la raison : un vote doit se voir aussitôt, une boîte de messages n'est lue que par son
  propriétaire ;
- **ce qui purge quoi** : pour chaque fait métier, les étiquettes effacées. Un nouveau message du forum purge
  par exemple aussi les fiches des membres, qui affichent leur nombre de messages.

La page rappelle aussi la règle à ne pas oublier : quand la réponse dépend de **qui lit**, le lecteur fait
partie de la clé. Sinon, un visiteur recevrait ce que seul l'administrateur doit voir.

### Les guides des couches

Au passage, quatre affirmations devenues fausses sont corrigées : l'appel à SQS **est** borné dans le temps,
`FileInterface` **existe** ici, Gedmo `Timestampable` n'est pas utilisé, et le schéma de sécurité s'appelle
`JWT`.

---

[← précédent](2026-12-28-1747-replace-the-shop-examples-of-the-docs-with-this-services-own.md) · [index](README.md) · [suivant →](2026-12-28-1759-describe-this-services-own-events-and-exceptions-in-the-docs.md)
