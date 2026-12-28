# E.N Develop v3 — service_community

Service des **fonctionnalités communautaires** de la pile PHP d'E.N Develop v3 : livre d'or, portfolio,
partenaires, contact, sondages, jukebox, galerie, actualités, messagerie et forum, repris un à un de
l'API `en_develop_v2`.

Il ne gère **pas** les comptes : `service_identity` émet les JWT, ce service se contente de les
valider avec la clé publique de l'émetteur.

## État

Modules faits, sous `/api/community` (images et morceaux : [`docs/image_storage.md`](docs/image_storage.md)) :

| Module | Chemin |
|---|---|
| Guestbook (livre d'or) | `/signatures` |
| Portfolio | `/sites` |
| Member | `/members` |
| Partner | `/partners` |
| Survey (sondages) | `/survey/questions`, `/survey/answers` |
| Gallery (galerie) | `/gallery/categories`, `/gallery/images` |
| Jukebox | `/jukebox/categories`, `/jukebox/songs` |
| News (actualités) | `/news/articles`, `/news/comments` |
| Forum | `/forum/categories`, `/forum/topics`, `/forum/topics/moderate`, `/forum/posts` |
| Contact (carnet de contacts) | `/contacts`, `/contacts/received`, `/contacts/sent`, `/contacts/received/count`, `/contacts/with/{userAccountId}` |
| Mailbox (messagerie) | `/mailbox/received`, `/mailbox/received/count`, `/mailbox/received/moderate`, `/mailbox/sent` |

Tous les modules de l'API `en_develop_v2` sont migrés. Ordre de migration et décisions : [`AGENTS.md`](AGENTS.md).

## Stack

PHP 8.4 · Symfony 7.4 · API Platform 4.4 · Doctrine ORM 3 · PostgreSQL 18 · Redis 8 · RabbitMQ 4 ·
Clean Architecture + DDD + CQRS.

## Démarrage

Prérequis : Docker, et `service_identity` installé (pour sa clé publique JWT).

```bash
cp makefile.conf.dist makefile.conf
cp .env.dist .env            # puis renseigner APP_SECRET
make install
curl localhost:20920/health  # {"status":"ok","service":"service_community"}
```

Toutes les commandes passent par `make` et s'exécutent dans le conteneur `app` (`make help`).

| URL | |
|---|---|
| http://localhost:20920/health | sonde |
| http://localhost:20920/api/docs | documentation OpenAPI |
| http://localhost:20920/api/docs.jsonopenapi | la même en JSON (dev), que le front compare à ses fixtures |
| http://localhost:20926 | administration RabbitMQ (`guest` / `guest`), transport `async` |

## Qualité

```bash
make stan            # PHPStan + règle de dépendance (PHPat)
make phpcsfixer_dry
make rector-dry
make unit            # PHPUnit, toutes suites
```

GrumPHP rejoue l'ensemble à chaque commit.

## Documentation

- [`AGENTS.md`](AGENTS.md) — conventions, périmètre, suites de tests ; un `AGENTS.md` par couche sous `src/`.
- [`docs/`](docs/) — références techniques (CQRS, Domain Events, Compose, configuration Messenger).
- `../ARCHITECTURE.md` et `../AGENTS.md` — la pile PHP dans son ensemble.
