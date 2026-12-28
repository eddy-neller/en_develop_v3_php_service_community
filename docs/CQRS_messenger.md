# CQRS synchrone avec Symfony Messenger

## Architecture

Les couches externes continuent à dépendre uniquement des contrats Application :

```text
Presentation / handlers d'intégration
        ↓
CommandBusInterface / QueryBusInterface          Application
        ↓
MessengerCommandBus / MessengerQueryBus          Infrastructure
        ↓
command.bus / query.bus                          Symfony Messenger
        ↓
*CommandHandler::handle() / *QueryHandler::handle()  Application
```

Application ne dépend pas de Symfony. Les adapters, l'extraction du résultat et les middlewares Messenger sont dans Infrastructure.

## Pourquoi les interfaces des bus sont dans l'Application

> Sources : [`CommandBusInterface`](../src/Application/Shared/CQRS/Command/CommandBusInterface.php),
> [`QueryBusInterface`](../src/Application/Shared/CQRS/Query/QueryBusInterface.php), leurs adaptateurs
> [`MessengerCommandBus`](../src/Infrastructure/Symfony/Messenger/CQRS/MessengerCommandBus.php) et
> [`MessengerQueryBus`](../src/Infrastructure/Symfony/Messenger/CQRS/MessengerQueryBus.php), la règle de
> dépendance [`DependencyRule`](../tests/Architecture/DependencyRule.php).

### L'idée, en clair

On pourrait croire que `CommandBusInterface` devrait vivre à côté de `MessengerCommandBus`, dans
l'Infrastructure : « le bus avec le bus ». C'est l'inverse. **Une interface appartient à la couche qui
s'en sert, pas à celle qui l'implémente.**

Les deux bus sont la porte d'entrée de l'Application :

- la Presentation (processors et providers API Platform) y dépose une Command ou une Query ;
- les handlers d'intégration (`ProvisionMemberOnUserCreatedHandler`,
  `RenameMemberOnUserRenamedHandler`, `DeleteMemberOnUserDeletedHandler`, puis un
  `Forget…OnUserDeletedHandler` par module qui garde un `userAccountId`) y déposent la Command
  qui traduit un fait de `service_identity`.

Le contrat « voici ce que l'Application accepte » lui appartient donc. Messenger n'est qu'une
manière de le tenir : c'est un adaptateur, il va dans l'Infrastructure.

```text
Presentation      handlers d'intégration (Commands seulement)
      │                    │
      └─────────┬──────────┘
                │ utilisent
                ▼
CommandBusInterface / QueryBusInterface      Application
                ▲
                │ implémentent
MessengerCommandBus / MessengerQueryBus      Infrastructure
```

Toutes les flèches vont vers l'Application : c'est la règle de dépendance. Ranger l'interface à côté
de son implémentation, c'est ranger par sorte technique ; la Clean Architecture range par sens de
dépendance.

### Ce qui casserait en les déplaçant dans l'Infrastructure

| Conséquence | Pourquoi |
|---|---|
| La Presentation dépendrait de l'Infrastructure | les processors et providers importeraient `App\Infrastructure\…\CommandBusInterface`, ce que `testPresentationIgnoresInfrastructure` refuse |
| Le contrat ne parlerait plus la langue de l'Application | `dispatch()` reçoit une `CommandInterface` ou une `QueryInterface`, rangées dans le même `Shared/CQRS/`. Il faudrait les déplacer aussi, et chaque Command, qui est une classe de l'Application, implémenterait alors une interface de l'Infrastructure, ce que `testApplicationDependsOnlyOnDomainAndItself` refuse |
| L'interface ne protégerait plus de rien | elle existe pour qu'on puisse remplacer Messenger sans toucher aux appelants. Si elle vit dans le dossier de Messenger, remplacer Messenger emporte le contrat avec lui |

Le même raisonnement place `DomainEventBusInterface` dans `Application/Shared/Port/`, et son
adaptateur `MessengerDomainEventBus` dans `Infrastructure/Symfony/Messenger/Event/Domain/`.

### Ce qui le vérifie

`make stan`, qui exécute les règles PHPat de `tests/Architecture/DependencyRule.php` :

- `testPresentationIgnoresInfrastructure` ferme l'Infrastructure à la Presentation ;
- `testPresentationTalksToApplicationThroughBuses` ne lui ouvre de l'Application que
  `App\Application\Shared\CQRS`, les Commands et Queries (pas leurs handlers) et les read models ;
- `testInfrastructureSeesOnlyApplicationContracts` (et `testIntegrationHandlersDispatchCommandsOnly` pour les handlers d'intégration) laisse l'Infrastructure voir
  `Shared\CQRS`, pour l'implémenter ou s'en servir.

Déplacer les interfaces dans l'Infrastructure fait échouer `make stan`, même avec une suite de
tests verte.

## Bus et synchronisme

Quatre bus sont configurés :

- `command.bus`, bus par défaut, pour les Commands ;
- `query.bus` pour les Queries ;
- `event.bus` pour les Domain Events, routés vers l'outbox Doctrine `domain_events`, et pour les faits
  reçus de `service_identity` ([`integration_events.md`](integration_events.md)) ;
- `async.bus` pour les messages techniques, sur le RabbitMQ du service. Rien n'y passe aujourd'hui
  ([`config/packages/messenger.md`](config/packages/messenger.md)).

Les Commands et Queries ne sont routées vers aucun transport. Messenger appelle donc immédiatement leur handler dans le processus courant. Les adapters exigent exactement un `HandledStamp` et retournent son résultat ; une commande `void` produit un résultat `null` valide.

Un message CQRS routé accidentellement vers un transport ne produit aucun résultat immédiat et est rejeté par l'adapter. L'asynchronisme doit utiliser un message technique ou un événement dédié, pas modifier silencieusement le contrat CQRS.

### Intégrité des messages asynchrones

Tous les handlers de Domain Events portent `sign: true`. Messenger signe
alors le corps sérialisé par HMAC SHA-256, avec `kernel.secret` (donc `APP_SECRET`), et stocke les
en-têtes `Body-Sign` et `Sign-Algo`. Un corps sans signature ou altéré est rejeté avant d'atteindre
le handler. Cela protège l'intégrité, **pas** la confidentialité : aucun secret ne doit être ajouté
aux messages pour autant.

**Les handlers des faits d'identity, eux, n'en portent jamais** : l'émetteur n'a pas notre `APP_SECRET`,
chaque message serait refusé.

Tous les producteurs et workers doivent partager le même `APP_SECRET`. Le changer impose de vider
d'abord `domain_events` et `failed_domain_events` : les messages signés avec l'ancien seraient refusés.

## Enregistrement des handlers

Les handlers conservent leur méthode `handle()` et implémentent `CommandHandlerInterface` ou `QueryHandlerInterface`. `_instanceof` ajoute automatiquement le tag Messenger avec le bus et la méthode appropriés :

```yaml
services:
    _instanceof:
        App\Application\Shared\CQRS\Command\CommandHandlerInterface:
            tags:
                - { name: messenger.message_handler, bus: command.bus, method: handle }
        App\Application\Shared\CQRS\Query\QueryHandlerInterface:
            tags:
                - { name: messenger.message_handler, bus: query.bus, method: handle }
```

La convention reste obligatoire : `FooCommand` correspond à `FooCommandHandler`, et `BarQuery` à `BarQueryHandler`. `HandlerConventionTest` vérifie le nom, l'interface, la méthode, son argument typé et la présence du test de use case.

### Pourquoi `handle()` plutôt que `__invoke()`

Le tag `method: handle` est explicite alors que Messenger route par défaut vers `__invoke()`. Choix assumé, pas un oubli :

- Les tests Application appellent `handle()` directement pour vérifier un handler isolé (`$handler->handle($command)`), hors du Bus — `handle()` est lisible et grep-able en test, alors que la syntaxe invoke (`$handler($command)`) est plus opaque et moins bien supportée par le « find usages » d'un IDE sur une méthode magique.
- `handle()` documente l'intention CQRS sur l'interface elle-même, indépendamment du fait que Messenger l'appelle ou non ; `__invoke()` est un mécanisme PHP générique sans rapport avec le vocabulaire métier.
- Le passage à `__invoke()` ne supprimerait aucune configuration : le tag `_instanceof` reste nécessaire pour distinguer `bus: command.bus` de `bus: query.bus`.

## Middlewares

L'ordre utile des middlewares est :

```text
command.bus : logging → exception unwrapping → cache invalidation → Messenger defaults → handler
query.bus   : logging → exception unwrapping → query cache → Messenger defaults → handler
```

Messenger enveloppe une exception de handler dans `HandlerFailedException`. Le middleware d'unwrapping relance l'unique exception originale afin de préserver les mappings API Platform et le contrat historique des buses.

Le cache des queries stocke uniquement le résultat. Sur un cache hit, le middleware ajoute un `HandledStamp` synthétique pour que l'adapter conserve exactement le même contrat que lors d'une exécution réelle du handler.

`CacheInvalidationMiddleware` purge les tags de cache des faits que la commande a publiés, après son
commit et avant la réponse : [`redis_query_cache.md`](redis_query_cache.md).

## Transactions et événements

Les Command handlers gardent leurs transactions courtes et explicites via `TransactionalInterface`. Aucun `DoctrineTransactionMiddleware` global n'est installé.

Les Domain Events sont publiés **dans** cette transaction, via `DomainEventBusInterface::publishAll()` appelé juste après la persistance de l'agrégat. `MessengerDomainEventBus` dispatche sur `event.bus`, qui route vers le transport `domain_events` : l'INSERT dans `messenger_messages` emprunte la connexion Doctrine courante, donc la transaction ouverte par le handler. Agrégat et événements sont commités ensemble, ou pas du tout.

Le dispatch s'arrête au `SendMessageMiddleware` — aucune réaction ne s'exécute pendant la requête HTTP. Les réactions sont exécutées par le worker `messenger:consume domain_events` (`make messenger-consume-events`).

Les workers Supervisor ont des limites de durée, mémoire, volume et échecs ; elles provoquent un
redémarrage après le message en cours. Utiliser `make messenger-stop-workers` au déploiement afin de
renouveler proprement les processus après publication du code.

Contrairement aux buses CQRS, `event.bus` porte `allow_no_handlers: true` et **aucun** `UnwrapHandlerFailedExceptionMiddleware` : Messenger s'appuie sur `HandlerFailedException` pour arbitrer retry / échec définitif, et un événement sans réaction dédiée ne doit pas faire échouer le worker.

> Cycle de vie complet des Domain Events — outbox, worker, idempotence, sérialisation, recettes d'ajout : [`domain_events.md`](domain_events.md).

## Diagnostic

```bash
php bin/console debug:messenger command.bus
php bin/console debug:messenger query.bus
php bin/console debug:messenger event.bus
php bin/console messenger:stats               # depuis `worker` : `app` ne joint pas SQS
php bin/console messenger:failed:show --transport=failed_domain_events
```

Chaque Command et Query applicative doit apparaître exactement une fois sur son bus, avec `method=handle`. Sur `event.bus`, `LogDomainEventHandler` apparaît sur `DomainEventInterface` — il couvre donc tout événement, présent ou futur.
