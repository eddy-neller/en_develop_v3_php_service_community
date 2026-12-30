# Décrire les événements et les exceptions du service

> `9b44a33` · *Describe this service's own events and exceptions in the docs*
> lundi 28 décembre 2026, 17:59 · 4 fichiers, +426 −574 · sur `main`

## En bref

Dernière partie du nettoyage. `domain_events.md`, `exception_handling.md` et `CQRS_messenger.md` parlaient
d'e-mails d'activation et de publication sur SNS, que ce service ne fait pas. Elles citent maintenant ses
propres modules.

## Fichier par fichier

### `docs/domain_events.md`

Réécrite, et raccourcie. Elle commence par un résumé, puis dit ce qui est propre à ce service :

- les événements servent surtout à **journaliser** et à **purger le cache** ;
- **un seul** a une réaction à lui, l'envoi du formulaire de contact ;
- ce service **ne publie rien** sur le bus, il ne fait qu'y écouter `service_identity` ;
- la table `processed_event` (les événements déjà traités) ne sert donc qu'aux faits reçus d'identity.

Elle ajoute deux recettes (ajouter un événement, ajouter une réaction) et un tableau « quelle exception
lever » dans un handler.

### `docs/exception_handling.md`

La quatrième catégorie manquait : `ForbiddenInterface`, **403**, pour « le bon rôle, mais pas sur **cette**
ressource ». Par exemple corriger le commentaire d'un autre membre.

### `docs/CQRS_messenger.md`

Il y a quatre bus et non trois (`async.bus` était oublié), et `CacheInvalidationMiddleware` figure enfin dans
l'ordre des middlewares.

### `src/Domain/AGENTS.md`

La catégorie 403, dans les règles aussi.

---

[← précédent](2026-12-28-1754-describe-this-services-own-cache-and-classes-in-the-docs.md) · [index](README.md) · [suivant →](2026-12-28-1827-describe-the-api-responses-in-the-openapi-schema.md)
