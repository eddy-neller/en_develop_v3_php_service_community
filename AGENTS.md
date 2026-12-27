# AGENTS.md

> Guide pour humains **et** agents (Claude/Copilot/Cursor/LLM) : conventions transverses, architecture, workflow.
> Objectif : code **lisible**, **testable**, **orienté métier**, API **robuste**.
>
> **Ne consigner ici que des règles transverses et des résumés.** Toute règle spécifique à une couche doit être écrite — en détail — dans le `AGENTS.md` de cette couche, jamais dans ce fichier.
>
> **Règles spécifiques à une couche** → fichier `AGENTS.md` du dossier correspondant (chargé à la demande) :
> - [`src/Domain/AGENTS.md`](src/Domain/AGENTS.md) — DDD, agrégats, Value Objects, events, règles métier
> - [`src/Application/AGENTS.md`](src/Application/AGENTS.md) — use cases, CQRS, Ports, handlers
> - [`src/Infrastructure/AGENTS.md`](src/Infrastructure/AGENTS.md) — adapters, Doctrine, mappers, index
> - [`src/Presentation/AGENTS.md`](src/Presentation/AGENTS.md) — API Platform, DTOs, State, sécurité

---

## Périmètre : les fonctionnalités communautaires

Ce service accueille les fonctionnalités communautaires reprises de l'API `en_develop_v2` :
livre d'or, portfolio, partenaires, contact, formulaire de contact, sondages, jukebox, galerie, actualités, messagerie,
forum. **Pas les comptes** : ils restent dans [`../service_identity`](../service_identity), émetteur
des JWT. Ne pas y réintroduire d'utilisateur, de mot de passe ni d'émission de token.

### Ce que ce service sait des utilisateurs

Uniquement ce que porte le JWT : `sub` (l'`userAccountId` d'identity) et `roles`. Un contenu écrit
par un membre garde son `userAccountId`, jamais une relation vers un utilisateur. Ce que l'ancienne
API stockait dans son `User` sans qu'identity l'ait repris (statistiques forum et messagerie,
signature, userbar) appartient à ce service, dans un agrégat `Member` provisionné par les faits
publics d'identity (`identity.user.registered`, `created_by_admin`, `renamed`, `deleted`) — sur le
modèle du `Customer` de service_shop. **Aucun appel HTTP vers identity**, aucune lecture de sa base
(`back_php/AGENTS.md`, règles 2 et 4). Réception, ordre et pièges :
[`docs/integration_events.md`](docs/integration_events.md).

**Le pseudo voyage sur le bus** (décision du 2026-12-14) : c'est par lui que News et Forum
afficheront un auteur. Seule donnée de profil du contrat, publique par nature ; `service_identity`
reste son propriétaire, ce service n'en garde qu'une copie datée, où le fait le plus récent gagne.

### Ordre de migration

Du module le plus petit et le moins couplé au plus lourd ; chaque module = domaine + cas d'usage +
fixtures + route Kong. Un module est terminé une fois mergé ici.

- **Back seul** : les fronts basculeront plus tard, dans un chantier séparé.
- **Aucune reprise des données** de l'ancienne API : les données viennent des fixtures.
- **Rien n'est retiré de l'ancienne API** : une fois tous les modules migrés, `en_develop_v2` est
  archivé tel quel, pour conserver le code obsolète.

| Étape | Module(s) | Ce qu'il introduit |
|---|---|---|
| 0 | squelette (fait) | stack, CQRS, outbox, validation JWT, `/health` |
| 1 | Guestbook (fait) | premier module, première route Kong `/api/community` ; recherche `q` sur l'auteur et le message, en base (fonction DQL `SEARCHABLE`), accents facultatifs |
| 2 | Portfolio (fait) | traductions (JSONB par langue), images dans un bucket S3 du service, compteur de clics sous quota Kong ; recherche `q` sur le titre, la description, le rôle, la technologie et l'url, en base (fonction DQL `SEARCHABLE`), accents facultatifs |
| 3 | Member (fait) | consommation des faits d'identity : file SQS, inbox, réseau `bus` ; le pseudo dans le contrat ; le profil public (`/members/{userAccountId}`, `/members/me`), la liste des membres actifs pour l'administrateur (`/members`, recherche `q` sur le pseudo seul, en base (fonction DQL `SEARCHABLE`), accents facultatifs), l'annuaire, la même liste moins celui qui la consulte, ouverte à tout compte connecté (`/members/others`, l'ancien `/users/me/other-users`, mais paginé) et la userbar (bucket S3, sous `userbar/`) ; le profil porte le nombre de messages du forum (`nbForumPost`), lu par un Port (`MemberForumPostCountReaderInterface`) dans le compteur que tient le forum, une requête par page, et tout fait du forum purge les fiches des membres (tag `community-member-forum-posts`) |
| 4 | Partner (fait), Survey (fait) | Partner : auteur = `userAccountId`, effacé quand le compte est supprimé, que l'administrateur change, comme le champ « Utilisateur » de l'ancien admin ; un contenu en attente, visible de son seul auteur, qui l'illustre jusqu'à sa publication ; recherche `q` sur le titre, la description, l'url et, pour l'administrateur seul, le pseudo du propriétaire, en base (fonction DQL `SEARCHABLE`), accents facultatifs. Survey : aucun auteur, l'administrateur seul écrit ; vote anonyme sous quota Kong, réponses figées dès le premier vote ; votes stockés par réponse, total de la question calculé, non stocké (un vote ne touche que sa réponse) ; lectures sans cache ; recherche `q` sur la question et ses réponses |
| 5 | Gallery (fait), Jukebox (fait) | arbre de catégories sans Gedmo NestedTree : `parent_id`, verrou consultatif à l'écriture, CTE récursive pour une branche, `Tree` du SharedKernel réutilisé par Jukebox ; compteur d'images stocké, total de branche calculé ; une catégorie non vide ne se supprime pas ; recherche `q` sur l'intitulé et la description, accents facultatifs (`TextSearch`), en mémoire comme les autres filtres de la liste. Jukebox : recherche `q` sur le titre des morceaux, en base (fonction DQL `SEARCHABLE`), accents facultatifs ; MP3 lus par getID3, dans un bucket audio à part, servis sous `/uploads/audio/community`. Galerie et jukebox se gèrent dans l'admin seulement : toute écriture est à `ROLE_ADMIN`, et ni une image ni un morceau ne garde son auteur |
| 6 | News (fait) | premier affichage public d'auteurs : un Port (`NewsAuthorDirectoryInterface`) lit pseudo et profil public dans la table `member`, une requête par page, et tout fait de Member purge aussi le cache des actualités ; un modérateur écrit et retouche ses articles, l'administrateur seul publie, et seulement un article illustré (409 sinon, de même pour un partenaire) ; un compte supprimé laisse ses articles et commentaires sans auteur ; recherche `q` sur le titre et le contenu des articles, dans toutes les langues, et sur le pseudo de l'auteur, lu dans la table `member` (fonctions DQL `SEARCHABLE` et `JSON_TEXT`) ; compteur de commentaires tenu par le repository, en SQL, dans la transaction du commentaire. Images de démonstration téléchargées de picsum par les fixtures, celles de Partner comprises ; avatar et rôles de l'auteur d'un commentaire reportés (`docs/integration_events.md`) |
| 7 | Forum (fait) | catégories à la façon de Discourse : une racine et ses sous-catégories, deux niveaux au plus, des sujets dans l'une comme dans l'autre ; la liste des sujets d'une catégorie donne les siens seuls, `includeSubcategories=true` y ajoute ceux de ses sous-catégories (comme la galerie et le jukebox) ; recherche `q` sur le nom et la description des catégories, en mémoire (`TextSearch`), la racine d'une sous-catégorie trouvée étant gardée ; recherche `q` sur le titre des sujets et le pseudo de leur auteur, en base (fonction DQL `SEARCHABLE`), accents facultatifs ; compteurs (sujets, messages, vues, nombre de messages d'un membre) et dernier message tenus par les repositories, en SQL, dans la transaction de l'écriture, sous verrous de ligne pris dans un ordre fixe, le sujet puis ses catégories par id (`ForumCounters`) ; rangs des catégories sans trou, sous verrou consultatif ; un sujet fermé refuse toute réponse, modérateur compris ; modération en lot par action nommée ; vue anonyme sous quota Kong ; un compte supprimé laisse ses sujets et messages sans auteur |
| 8 | Mailbox (fait) | messagerie privée entre membres, migrée en dernier ; deux agrégats : le message de l'auteur (destinataires figés) et une copie par destinataire, qui porte son état (non lu, lu, archivé, corbeille), modifiable dans les deux sens ; de 1 à 8 destinataires, membres connus, ni doublon ni soi-même ; une boîte accepte 80 non lus et 2 000 messages, corbeille comprise, sous verrou consultatif par boîte, et un destinataire plein refuse tout l'envoi (409) ; traitement par lot de 30 copies, par état nommé, tout ou rien ; lu par son seul destinataire, ou son seul auteur, 404 pour les autres ; lire ne marque pas lu ; l'auteur ne supprime pas un message envoyé ; compteurs calculés, non stockés ; aucun cache ; **aucun envoi d'e-mail ici** : un futur service Notification s'en chargera, pas de mailer ici ; un compte supprimé vide sa boîte et laisse ses messages chez leurs destinataires, sans auteur |
| 9 | Contact (fait) | carnet de contacts entre membres, séparé de Mailbox, migré avant lui : une seule ligne par paire de membres, quel que soit le sens (index unique en SQL sur la paire ordonnée, verrou consultatif sur les deux membres) ; seul le destinataire répond ; une demande ignorée peut encore être acceptée, et reste « en attente » pour son auteur, dans toutes les réponses de l'API (`Contact::statusSeenBy()`) ; une demande acceptée ne change plus ; l'auteur retire sa demande à tout moment, le destinataire ne rompt qu'un contact accepté ; 200 contacts acceptés au plus, vérifiés deux fois : à l'envoi, sur ceux de l'auteur ; à l'acceptation, sur ceux de chacun des deux membres ; 50 demandes envoyées et pas acceptées au plus, ignorées comprises, vérifiées à l'envoi ; lu par ses deux membres seulement, 404 pour les autres ; aucun cache, aucun e-mail ; un compte supprimé emporte toutes ses demandes |
| 10 | ContactForm (fait) | le formulaire de contact du site, repris de service_identity (`/api/util/send-mail`) sous `/api/community/send-mail`, ouvert sans compte sous quota Kong ; un agrégat sans table, dont l'événement attend dans l'outbox ; **aucun e-mail envoyé** tant que le service Notification n'existe pas, le worker ne journalise que les identifiants : [`docs/contact_form.md`](docs/contact_form.md) |

---

## Stack & versions

- **PHP** 8.4 (`declare(strict_types=1);` obligatoire dans tout fichier PHP)
- **Symfony** 7.4 · **API Platform** 4.4 · **Doctrine ORM** 3 + Migrations · **PostgreSQL** 18
- **Redis** 8 : cache de queries et verrous, dédié à ce service
- **Tests** : PHPUnit + DAMA DoctrineTestBundle
- **Qualité** : PHPStan (+ PHPat), PHP-CS-Fixer, Rector, PHPCS, PhpMD, GrumPHP
- Ne pas introduire de dépendances imposant PHP < 8, Symfony < 7 ou API Platform < 4.
- Utiliser les attributs PHP natifs (Doctrine mapping, API Platform Metadata, listeners/decorators Symfony).

---

## Commandes principales

Utiliser **`make`** — **tout s'exécute dans le conteneur `app`** (`docker compose exec app`).
Ne jamais lancer `composer`, `bin/console` ou `vendor/bin/*` directement sur l'hôte.

```bash
make install              # Build images, containers, vendors, clé publique JWT, init DB dev+test
make reinstall            # Recrée les DB dev+test (migrations) sans rebuild
make up / make down       # Docker up/down (down-hard pour prune images/volumes)
make network              # Crée `en_develop_v3_php_edge` et `en_develop_v3_php_bus` si absents (idempotent, appelé par `up`)
make consume-user-events  # Dépile la file SQS des faits d'identity, dans `worker` (brique `aws_local` requise)
make messenger-consume-async # Dépile le transport `async` (RabbitMQ du service ; rien n'y est routé)
make jwt-public-key       # Copie la clé PUBLIQUE de ../service_identity (jamais la privée)
make jwt-test-keys        # Renouvelle la paire de TEST versionnée (config/jwt/test/)
make bash-app             # Shell dans le conteneur applicatif
make console c="…"        # bin/console dans le conteneur
make logs s=app           # Logs d'un service

# Qualité
make stan                 # PHPStan (porte aussi la règle de dépendance, PHPat)
make phpcsfixer_dry       # PHP-CS-Fixer dry-run
make phpcsfixer_fix       # PHP-CS-Fixer auto-fix
make phpcs                # PHPCS
make phpmd                # PhpMD
make rector-dry / rector  # Rector dry-run / auto-fix

# Tests
make unit                         # Suite complète
make unit-filter f=ClassNameTest  # Test ciblé
make unit-suite s=<suite>         # Suite ciblée (voir table)
make unit-coverage                # Coverage HTML dans coverage/
make coverage-check               # Suite + garde-fou de couverture (aussi lancé par GrumPHP et la CI)
make coverage-baseline            # Réécrit coverage-baseline.json (la dette ne peut que baisser)
```

**Toute ligne de `src/` est couverte**, sauf exception écrite : `<exclude>` de `phpunit.dist.xml`
ou `@codeCoverageIgnore` pour le définitif, `coverage-baseline.json` pour la dette. GrumPHP refuse
le commit sinon. Règles, commandes et pièges : [`docs/coverage.md`](docs/coverage.md).

`make install` commence par `git f && git plr` : il suppose une branche suivie sur GitLab.

### Les clés JWT

Ce service **valide** les tokens, il n'en émet pas. Même règle que service_shop :

- `config/jwt/public.pem` — clé **publique** de service_identity, copiée par `make jwt-public-key`.
  Non versionnée. Un changement de clé chez l'émetteur impose de relancer la cible (écart connu,
  `back_php/ARCHITECTURE.md`, « Vers JWKS »).
- **Ne jamais copier `private.pem` ni `JWT_PASSPHRASE` ici.** Un service qui valide ne doit pas
  pouvoir émettre.
- `config/jwt/test/` — paire dédiée aux tests, **versionnée volontairement** : elle ne protège rien et
  rend la suite reproductible sans que l'émetteur tourne. Sa clé privée n'est déclarée que sous
  `when@test` (`config/packages/lexik_jwt_authentication.yaml`).
- Un compte révoqué garde l'accès au plus la durée de vie d'un access token (`jwt_ttl` de
  service_identity, 900 s) : le claim `auth_version` est volontairement ignoré, comme dans le shop (`service_shop/AGENTS.md`, « fenêtre de révocation »).

### Topologie Docker

```text
front ──> gateway Kong :20800 ──> nginx (alias `service-community`) ──> app  (php-fpm:9000)
          (back_php/gateway)      │                                     worker (Messenger)
                                  │                                         │
                                  └── réseau `en_develop_v3_php_edge` ──────┘
                                                                        ├─ database (postgres)
                                                                        ├─ redis
                                                                        ├─ rabbitmq (transport `async`)
                                                                        └─ s3 (émulateur, dev seulement)

worker ──> réseau `en_develop_v3_php_bus` ──> aws_local : LocalStack (SNS + SQS), file `community-user-events`
           (dev uniquement)                   — en production, AWS, joint par l'egress normal
```

Ports hôte : nginx **20920**, PostgreSQL 20922, Redis 20923, l'émulateur S3 20924 et RabbitMQ 20925 (administration 20926) (tous sauf nginx sur `127.0.0.1` seulement :
publiés sur toutes les interfaces, les conteneurs des autres services les joindraient par la
passerelle du bridge Docker, et la règle 2 ne tiendrait plus que par convention).

Dans `.env`, les hôtes sont les **noms de services** (`database`, `redis`) avec leurs ports internes ;
les variables `*_EXPOSED_PORT` ne servent qu'à publier les ports sur la machine hôte.

Kong route vers ce service `/api/community`, `/uploads/images/community` (images de tous les
modules) et `/uploads/audio/community` (morceaux du jukebox, dans un bucket à part), relayés en dev
par nginx vers l'émulateur S3 : [`docs/image_storage.md`](docs/image_storage.md).
Un compteur anonyme (clics, vues, écoutes, votes) a sa propre route Kong, sous quota par IP : chaque module qui en ajoute un
y déclare la sienne (`gateway/kong/kong.yml`).

#### Une seule image, deux rôles

`app` et `worker` sont **le même artefact**, distingué par la variable `SUPERVISOR_ROLE` que lit le
`[include]` de `supervisor.conf` : `web` ne lance que php-fpm, `worker` ne lance que les
consommateurs Messenger — deux sur l'outbox (`domain_events`), un sur la file SQS des faits
d'identity (`user_events`), un sur le transport `async` (RabbitMQ du service, où rien n'est routé
aujourd'hui). Pas de cron : répliqué, le worker exécuterait chaque
tâche une fois par instance. **Ne pas séparer les Dockerfile** : un worker qui ne tourne pas sur le
binaire testé est une classe de panne entière. Détail : [`docs/docker_compose_architecture.md`](docs/docker_compose_architecture.md).

#### `docker-compose.yaml` décrit le workload, l'override décrit le poste de dev

Le fichier de base ne contient que ce qui doit tourner partout. Ports publiés, bind mount du code
et le rattachement au réseau de la passerelle vivent dans `docker-compose.override.yaml`.
**Ne pas remettre de réglage de développement dans le fichier de base.**

#### Le Dockerfile est multi-étages, et l'étape `prod` doit le rester

`base` → `vendor` → `prod` / `dev` / `ci`. L'étape `prod` est la cible par défaut ; `dev` n'est
sélectionnée que par l'override, `ci` que par `make ci-image` (image des jobs de `.gitlab-ci.yml`).

- **`nano`, `telnet`, `ping` ne sont que dans `dev` ; PCOV et Composer, dans `dev` et `ci`.**
  PCOV ne sert qu'à mesurer la couverture : il est éteint par défaut, et `bin/coverage` l'allume.
  **Le même pilote** en `dev` et en `ci`, jamais un autre : la baseline en dépend
  ([`docs/coverage.md`](docs/coverage.md)).
- **L'image de CI part de `base`, jamais d'un Dockerfile à part** : les tests tournent sur les
  extensions PHP de l'image déployée. L'ancien `docker/ci/` en avait dérivé en silence (cron lancé à
  chaque job, Xdebug actif, `php.ini` propre). Après toute modification de `base` : `make ci-image-push`.
- **L'image `:ci` du registre vieillit seule, et c'est `composer install` qui le dit.** `base` part du
  tag flottant `php:8.4-fpm`, mais l'image du registre n'est reconstruite qu'à la main. Or
  `roave/security-advisories` est verrouillé en `dev-latest` : dès qu'une version de PHP sort pour une
  faille, le job échoue sur « roave/security-advisories dev-latest conflicts with php … <8.4.27 »,
  alors que tout passe en local, où la base a été retirée entre-temps. **Le lock n'y est pour rien,
  ne pas y toucher** : `make ci-image` (qui tire la base avec `--pull`), vérifier la version de PHP
  dans l'image, puis `make ci-image-push`. Vécu le 22/10/2026 dans service_identity : image en 8.4.25, 8.4.27 exigée.
  L'image `prod` est dans le même cas : la reconstruire avec `--pull`.
- L'étape `vendor` lance `composer install --no-dev` **dans l'image**. Avant, `vendor/` étant exclu
  par `.dockerignore` et jamais installé, l'image ne contenait **aucune dépendance** : elle ne
  pouvait démarrer que grâce au bind mount de développement. Le symptôme était nul en local et total
  ailleurs.
- `assets:install` y est lancé avec **`APP_ENV=prod`**, et ce n'est pas décoratif : `.env` est exclu
  du contexte, donc sans lui le noyau démarre en `dev` et charge MakerBundle, que `--no-dev` vient de
  ne pas installer. Le build échoue alors sur un « class not found » sans rapport apparent.

#### Ni `container_name`, ni `fastcgi_pass` en dur sur `app` et `nginx`

Docker refuse de répliquer un service portant un `container_name`. Il n'en reste que sur les
singletons (`database`, `redis`).

Le `fastcgi_pass` de nginx passe par une variable et le résolveur `127.0.0.11`. **Écrit en dur, le nom
est résolu une seule fois au démarrage** : toutes les répliques sauf une restent à zéro requête, sans
la moindre erreur. Mesuré dans service_identity : `151627 / 0 / 0` octets de logs avant correction, une répartition réelle
après. Vérification :

```bash
docker compose up -d --scale app=3
for c in $(docker compose ps -q app); do
  printf "%-40s %s
" "$(docker inspect --format '{{.Name}}' $c)" \
    "$(docker logs $c 2>&1 | grep -c 'GET /index.php')"
done
```

Compter des **lignes** d'access log, pas des octets : le volume dépend de l'état des caches, le nombre
de requêtes non.

#### Le réseau `en_develop_v3_php_edge`

Seul `nginx` le rejoint, sous l'**alias `service-community`** — que la passerelle visera. Un alias
explicite est obligatoire : toutes les stacks ont un service nommé `nginx`, donc `nginx` y est ambigu.

Postgres et Redis restent sur le réseau par défaut : c'est ce qui garantit **par la topologie**, et non
par discipline, qu'aucun autre service ne joint cette base.

Le réseau est `external` : c'est `make network` (idempotent, appelée par `make up`) qui le crée, pour
que le service **démarre seul** sans dépendre de la passerelle.

#### Le réseau `en_develop_v3_php_bus`

Seul `worker` le rejoint, dans l'override, et liste `default` à côté — déclarer `networks:` remplace
le rattachement implicite, et l'oublier couperait le worker de Postgres et de Redis. Ni `app`, ni
`nginx`, ni les bases : les y attacher donnerait à LocalStack un chemin vers eux. Conséquence à
connaître : `messenger:stats` sans argument échoue depuis `app`, qui ne joint pas SQS — c'est le
cloisonnement qui fonctionne. `make network` crée ce réseau aussi : brique `aws_local` éteinte, le
service démarre et répond, et son consommateur attend le retour du bus.

> Routage, cloisonnement et règles de la passerelle : `back_php/gateway/AGENTS.md`.
> Vue d'ensemble de la pile PHP : `back_php/ARCHITECTURE.md`.

---

## Architecture (Clean Architecture + DDD)

```text
Presentation  →  Application  →  Domain
                     ↓
                  Ports (interfaces)
                     ↑
              Infrastructure (adapters)
```

### Règles d'or (dépendances)

- **Domain** : PHP pur uniquement. Aucune dépendance vers Application/Infrastructure/Presentation ni framework (Symfony, Doctrine, API Platform, Ramsey).
- **Application** : dépend de Domain + Ports. Jamais de Presentation/Infrastructure ni framework. **Orchestration uniquement, pas de logique métier.**
- **Infrastructure** : implémente les Ports. Dépend de Domain + frameworks. Jamais de Presentation.
- **Presentation** : expose l'API, parle à Application **uniquement via les Buses CQRS** + DTOs. Jamais d'accès direct aux repos/services Infrastructure ni aux implémentations concrètes des Ports.

**Ces règles sont vérifiées, pas seulement écrites** : `tests/Architecture/DependencyRule.php`
(PHPat, extension de PHPStan) les traduit en règles que `make stan` applique — donc GrumPHP à chaque
commit et la CI. Une violation sort comme une erreur PHPStan `phpat.<règle>`. Changer une règle de
dépendance, c'est changer **les deux** : le `AGENTS.md` de la couche et la méthode correspondante.
Ne jamais faire taire une violation par un `ignoreErrors` sans l'écrire comme écart connu dans le
`AGENTS.md` de la couche. Diagnostic et remèdes : skill `regle-dependance` (`back_php/.claude/skills/`).

### CQRS — mantra transverse

- Tout cas d'usage passe par `CommandBusInterface` (écritures) / `QueryBusInterface` (lectures).
- **« Toujours via le Bus, jamais via le Handler »** : aucun code hors Application n'appelle `handle()`.
- Découverte automatique par Messenger, avec convention obligatoire : `FooCommand` → `FooCommandHandler`, `BarQuery` → `BarQueryHandler`. Détails : [`src/Application/AGENTS.md`](src/Application/AGENTS.md).

### Structure des dossiers

```text
src/Domain/         Cœur métier pur, par module (Model/, ValueObject/, Event/, Exception/)
src/Application/    Cas d'usage & orchestration (UseCase/Command|Query, Port/, Shared/CQRS)
src/Infrastructure/ Adapters & implémentations (Adapter/, Persistence/Doctrine/, ApiPlatform/, Symfony/)
src/Presentation/   Interface HTTP/API (ApiResource/, Dto/, State/, Presenter/, Security/, Validator/)
tests/              Tests des couches, organisés de la même façon que le code source
```

Dans `Domain/`, `Application/` et `Presentation/`, **un dossier = un module, sauf `Shared/`**
(`SharedKernel/` dans Domain) : ce qui sert tous les modules n'est jamais posé à plat à côté d'eux.
Lister `src/Domain/` donne la liste des modules. `Infrastructure/Adapter/` est rangé par
**fonction** (`Cache/`, `Storage/`…), et les modules apparaissent un niveau plus bas
(`Adapter/Storage/Gallery/`) : voir
[`src/Infrastructure/AGENTS.md`](src/Infrastructure/AGENTS.md).

---

## Conventions de code

- PSR-12 + conventions Symfony : indentation 4 espaces, 1 classe/fichier, types de retour explicites.
- Nommage : Classes/interfaces `PascalCase` · Méthodes/propriétés/paramètres `camelCase` · Constantes `UPPER_SNAKE_CASE` · Clés d'env/config `SNAKE_CASE`.
- Services `final` et `readonly` (handlers, providers, processors, adapters).
- `mixed` uniquement aux frontières (`ProcessorInterface`, `ProviderInterface`).
- Imports `use` explicites (pas de FQCN inline). Après un move/rename, vérifier et ajuster les `use` en haut de fichier.

---

## Tests — suites par périmètre

**`phpunit.dist.xml` est la référence et doit décrire l'intégralité de `tests/`.** Un `phpunit.xml`
local est gitignoré et peut le surcharger, mais une suite qui n'existerait que là-bas ne serait
jouée nulle part en CI — et l'oubli passerait pour un run vert.

Lancer la suite correspondante **avant chaque livraison** si le périmètre est touché
(`make unit-suite s=...`). L'arborescence de `tests/` reflète celle de `src/` ; seules les
correspondances suivantes ne s'en déduisent pas :

- `src/Presentation/Shared/Controller` (`GET /health`) → `api.health` ;
- validation du JWT par le firewall → `api.jwt`, sur le `DELETE` d'une signature (`ROLE_MODERATEUR`) ;
- schéma de la base (migrations) → `infra.persist`, qui couvre l'inbox `processed_event`, **et**
  `infra.symfony.messenger.event`, qui écrit dans l'outbox.

Chaque module ajoute ses suites (`domain.<module>`, `appli.<module>`,
`pres.state.<module>`, `api.<module>`) dans `phpunit.dist.xml` **et** dans ce tableau.

| Suite | Répertoire | Touche Postgres |
|---|---|---|
| `appli.contact` | `tests/Application/Unit/Contact` | non |
| `appli.contact_form` | `tests/Application/Unit/ContactForm` | non |
| `appli.forum` | `tests/Application/Unit/Forum` | non |
| `appli.gallery` | `tests/Application/Unit/Gallery` | non |
| `appli.guestbook` | `tests/Application/Unit/Guestbook` | non |
| `appli.jukebox` | `tests/Application/Unit/Jukebox` | non |
| `appli.mailbox` | `tests/Application/Unit/Mailbox` | non |
| `appli.member` | `tests/Application/Unit/Member` | non |
| `appli.news` | `tests/Application/Unit/News` | non |
| `appli.partner` | `tests/Application/Unit/Partner` | non |
| `appli.portfolio` | `tests/Application/Unit/Portfolio` | non |
| `appli.shared` | `tests/Application/Unit/Shared` | non |
| `appli.survey` | `tests/Application/Unit/Survey` | non |
| `domain.contact` | `tests/Domain/Contact/Unit` | non |
| `domain.contact_form` | `tests/Domain/ContactForm/Unit` | non |
| `domain.forum` | `tests/Domain/Forum/Unit` | non |
| `domain.gallery` | `tests/Domain/Gallery/Unit` | non |
| `domain.guestbook` | `tests/Domain/Guestbook/Unit` | non |
| `domain.jukebox` | `tests/Domain/Jukebox/Unit` | non |
| `domain.mailbox` | `tests/Domain/Mailbox/Unit` | non |
| `domain.member` | `tests/Domain/Member/Unit` | non |
| `domain.news` | `tests/Domain/News/Unit` | non |
| `domain.partner` | `tests/Domain/Partner/Unit` | non |
| `domain.portfolio` | `tests/Domain/Portfolio/Unit` | non |
| `domain.shared` | `tests/Domain/SharedKernel/Unit` | non |
| `domain.survey` | `tests/Domain/Survey/Unit` | non |
| `infra.adapter.cache` | `tests/Infrastructure/Unit/Adapter/Cache` | non |
| `infra.adapter.slug` | `tests/Infrastructure/Unit/Adapter/Slug` | non |
| `infra.adapter.storage` | `tests/Infrastructure/Unit/Adapter/Storage`, `tests/Infrastructure/Integration/Adapter/Storage` | non |
| `infra.adapter.uuid` | `tests/Infrastructure/Unit/Adapter/Uuid` | non |
| `infra.api_platform` | `tests/Infrastructure/Unit/ApiPlatform`, `tests/Infrastructure/Integration/ApiPlatform` | non |
| `infra.persist` | `tests/Infrastructure/Integration/Persistence` (dont `Contact/`, `Forum/`, `Gallery/`, `Guestbook/`, `Jukebox/`, `Mailbox/`, `Member/`, `News/`, `Partner/`, `Portfolio/`, `Survey/`) | **oui** |
| `infra.symfony.event_listener` | `tests/Infrastructure/Unit/Symfony/EventListener` | non |
| `infra.symfony.event_subscriber` | `tests/Infrastructure/Unit/Symfony/EventSubscriber` | non |
| `infra.symfony.messenger.cqrs` | `tests/Infrastructure/Unit/Symfony/Messenger/CQRS`, `tests/Infrastructure/Integration/Symfony/Messenger/CQRS` | non |
| `infra.symfony.messenger.event` | `tests/Infrastructure/Unit/Symfony/Messenger/Event`, `tests/Infrastructure/Integration/Symfony/Messenger/Event` | **oui** |
| `infra.symfony.messenger.failure` | `tests/Infrastructure/Unit/Symfony/Messenger/Failure` | non |
| `infra.symfony.messenger.transport` | `tests/Infrastructure/Unit/Symfony/Messenger/Transport`, `tests/Infrastructure/Integration/Symfony/Messenger/Transport` | non |
| `infra.symfony.security` | `tests/Infrastructure/Unit/Symfony/Security` | non |
| `pres.state.contact` | `tests/Presentation/Unit/State/Contact` | non |
| `pres.state.contact_form` | `tests/Presentation/Unit/State/ContactForm` | non |
| `pres.state.forum` | `tests/Presentation/Unit/State/Forum` | non |
| `pres.state.gallery` | `tests/Presentation/Unit/State/Gallery` | non |
| `pres.state.guestbook` | `tests/Presentation/Unit/State/Guestbook` | non |
| `pres.state.jukebox` | `tests/Presentation/Unit/State/Jukebox` | non |
| `pres.state.mailbox` | `tests/Presentation/Unit/State/Mailbox` | non |
| `pres.state.member` | `tests/Presentation/Unit/State/Member` | non |
| `pres.state.news` | `tests/Presentation/Unit/State/News` | non |
| `pres.state.partner` | `tests/Presentation/Unit/State/Partner` | non |
| `pres.state.portfolio` | `tests/Presentation/Unit/State/Portfolio` | non |
| `pres.state.shared` | `tests/Presentation/Unit/State/Shared` | non |
| `pres.state.survey` | `tests/Presentation/Unit/State/Survey` | non |
| `pres.translations` | `tests/Presentation/Unit/ValidationTranslationsTest.php` | non |
| `api.contact` | `tests/Presentation/Api/Contact` | **oui** |
| `api.contact_form` | `tests/Presentation/Api/ContactForm` | **oui** |
| `api.forum` | `tests/Presentation/Api/Forum` | **oui** |
| `api.gallery` | `tests/Presentation/Api/Gallery` | **oui** |
| `api.guestbook` | `tests/Presentation/Api/Guestbook` | **oui** |
| `api.jukebox` | `tests/Presentation/Api/Jukebox` | **oui** |
| `api.mailbox` | `tests/Presentation/Api/Mailbox` | **oui** |
| `api.member` | `tests/Presentation/Api/Member` | **oui** |
| `api.news` | `tests/Presentation/Api/News` | **oui** |
| `api.partner` | `tests/Presentation/Api/Partner` | **oui** |
| `api.portfolio` | `tests/Presentation/Api/Portfolio` | **oui** |
| `api.survey` | `tests/Presentation/Api/Survey` | **oui** |
| `api.health` | `tests/Presentation/Api/Shared/HealthTest.php` | non |
| `api.jwt` | `tests/Presentation/Api/Shared/JwtAuthenticationTest.php` | non |
| `tooling.coverage` | `tests/Coverage` | non |
| `tooling.env` | `tests/Environment` | non |

Règles :

- **Un test hors de toute suite n'est jamais joué**, même par `make unit` : PHPUnit ne découvre que
  les répertoires et fichiers déclarés dans `<testsuites>`. Aucune erreur, aucun avertissement.
- **Toute nouvelle suite est déclarée dans `phpunit.dist.xml` et dans ce tableau, dans le même
  commit.** Même ordre dans les deux, pour qu'un écart saute aux yeux.
- **Un renommage de suite se reporte partout où elle est citée** : ce tableau, les `AGENTS.md` de
  couche, les commandes `make unit-suite s=…` documentées. Un nom obsolète fait échouer la commande
  sans rien dire du test qu'elle était censée lancer.
- **« Touche Postgres » = oui** : la suite écrit dans la base de test `app_test` — `POSTGRES_DB`
  suivi du suffixe `_test` de `doctrine.yaml` — et exige `make up` + `make install`.
  Une suite à « non » ne doit jamais en dépendre ; `api.health`, qui boote le noyau sans hériter de
  `BaseTest`, en est l'exemple.
- **Un fichier `*Test.php` abstrait** (`BaseTest`) n'appartient à aucune suite, et c'est normal.

Vérification — aucun fichier de test hors suite, stack démarrée :

```bash
docker compose exec -T app vendor/bin/phpunit --list-test-files \
  | grep -oE 'tests/.*Test\.php' | sort -u > /tmp/phpunit_listed.txt
find tests -name '*Test.php' | sort | comm -13 /tmp/phpunit_listed.txt -
# ne doit sortir que tests/Presentation/Api/BaseTest.php, abstraite
```

- Les suites API (`api.*`) sont exécutables dès que la stack Docker tourne et que la DB de test
  est initialisée (`make up` + `make install`) : elles émettent de vraies requêtes HTTP in-process
  contre `app_test`. Sans conteneurs ni DB de test, elles échouent en bloc — vérifier
  `docker compose ps` avant d'en conclure quoi que ce soit.
- **`Unit/` vs `Integration/`, sous la couche** : l'arborescence de `tests/` reproduit celle de `src/`,
  et c'est **à l'intérieur** de chaque couche que la distinction se fait — `tests/Application/Unit/`,
  `tests/Infrastructure/Unit/`, `tests/Infrastructure/Integration/`. Il n'existe pas de `tests/Unit/`
  ni de `tests/Integration/` à la racine. Un test qui boote le kernel Symfony, touche la DB ou lit le
  conteneur DI est un test d'**intégration** ; `Unit/` n'accueille que des
  `PHPUnit\Framework\TestCase` sans kernel (doubles pour toutes les dépendances). Seule
  `Infrastructure` a aujourd'hui un dossier `Integration/`.
- Ne pas ajouter de tests dans les dossiers exclus de `phpunit.dist.xml` (`<exclude>`) ; placer un
  nouveau test dans une suite existante, ou déclarer une nouvelle suite selon les règles ci-dessus.
- DB de test dédiée, initialisée par `make install` — ne **jamais** réutiliser la DB de dev pour les tests.

---

## Git & PR workflow

- Branches : `main` (stable), `feat/*`, `fix/*`, `chore/*`.
- La branche `main` est protégée : avant tout commit local, créer et utiliser une branche
  dédiée (`feat/*`, `fix/*` ou `chore/*`) adaptée au périmètre.
- Commits : sujet impératif ≤ 70 chars (« Add … », « Fix … », « Refactor … »). Body pour contexte, breaking changes, décisions d'architecture.
- Ne jamais committer de secrets (`.env`, `makefile.conf`, secrets CI). `.env.test` = valeurs par défaut test uniquement.
- `.env` est l’unique configuration locale, ignorée par Git ; `.env.dist` est son modèle complet et versionné.
- **Ce qui va dans `.env`, et ce qui n'y va pas** : l'environnement porte ce qui change d'un
  déploiement à l'autre (hôtes, ports, DSN, URL, identifiants, secrets) ; une règle du produit
  (borne, durée de vie, nombre d'essais) a une valeur fixe dans `config/services/parameters.yaml`.
  `.env.dist` déclare toutes les variables lues, et rien d'autre ; le `.env` local en a exactement
  les clés. Vérifié par la suite `tooling.env` (`tests/Environment/EnvironmentVariablesTest.php`),
  donc à chaque commit.
- Si les ports/services Docker changent : mettre à jour **à la fois** `.env`, `.env.dist` ET `docker-compose*.yml`.

---

## Performance & observabilité

- Collections toujours paginées.
- Éviter N+1 (joins, fetch modes, DTO read model).
- Cache Symfony si pertinent.
- Logs structurés et corrélables (request ID si possible).

---

## Documentation

- `README.md` : quickstart, env, commandes, architecture courte.
- `docs/` : références techniques (`CQRS_messenger.md`, `domain_events.md`) et **audits** d'architecture datés, `docs/audits/AAAA-MM-JJ-architecture.md` (instantanés **non normatifs**, jamais réécrits — les règles font foi dans les `AGENTS.md` ; produits par le skill `audit-archi`, qui compare chaque audit au précédent).
- `docs/config/` et `docs/src/` **reflètent l'arborescence du code** : la doc d'un fichier vit au
  même chemin, avec l'extension `.md` — par exemple
  [`docs/config/packages/messenger.md`](docs/config/packages/messenger.md), qui explique chaque
  option de `config/packages/messenger.yaml` et pourquoi elle a cette valeur.

---

## Git et hygiene

- Convention Git locale : pour committer, utiliser `git cm "<message>"`; pour pousser, utiliser `git ps && git f`.
- GitLab est le seul dépôt distant. GitHub est alimenté par le miroir GitLab : ne jamais y pousser directement.

---

## Checklist architecture (transverse)

- [ ] `make stan` vert : il porte la règle de dépendance (`tests/Architecture/DependencyRule.php`) —
      Domain pur, Application sans framework, Infrastructure sans use case ni Presentation,
      Presentation par les Buses seulement.
- [ ] Chaque Port Application a son implémentation dans Infrastructure avec binding dans `config/services.yaml`.
- [ ] `declare(strict_types=1);` dans tout nouveau fichier PHP.
- [ ] `make stan` et `make phpcsfixer_dry` passent ; suite(s) de tests concernée(s) vertes.
- [ ] `make coverage-check` vert : aucune ligne nouvelle sans test, et `coverage-baseline.json`
      n'a pas monté sans raison écrite dans la MR.
- [ ] Aucun réglage de développement (port publié, bind mount) dans `docker-compose.yaml` —
      il décrit le workload ; l'override décrit le poste.
- [ ] Ni PCOV ni Composer dans l'étape `prod` du Dockerfile.
- [ ] Aucun `container_name` sur `app`, `worker` ou `nginx` — ils doivent rester réplicables.
- [ ] `app` et `worker` partagent la même image (ancre `&app_image`), jamais deux Dockerfile.
- [ ] `nginx` joint `en_develop_v3_php_edge` sous l'alias `service-community`, et **lui seul** y est rattaché.
- [ ] `make up` fonctionne sans que la passerelle ait jamais tourné (le service démarre seul).
- [ ] `session: false` dans `framework.yaml`, **y compris en test** : le service est sans état (JWT),
      une session écrirait sur le disque local d'une seule réplique.

- [ ] Seule la clé **publique** de l'émetteur dans `config/jwt/` (hors `test/`) ; jamais `private.pem`
      ni `JWT_PASSPHRASE` hors de `when@test`.
- [ ] Toute ressource API sous `routePrefix: '/community'`.
- [ ] Seul `worker` rejoint `en_develop_v3_php_bus`, et il liste `default` à côté.
- [ ] Aucun message d'intégration n'implémente `DomainEventInterface`, aucun de leurs handlers ne
      déclare `sign: true`.
- [ ] Aucune suite ne dépend de la brique `aws_local` : `USER_EVENTS_TRANSPORT_DSN=in-memory://` en test.
- [ ] `user_events` garde `options.buffer_size: 1` : un lot plus grand renvoie une rafale en DLQ
      sans erreur (`UserEventsTransportBufferTest`, `docs/config/packages/messenger.md`).
- [ ] Le transport `async` reste décoré par `BrokerOutageTolerantTransport`
      (`BrokerOutageTolerantTransportWiringTest`) ; `MESSENGER_TRANSPORT_DSN=in-memory://` en test.
- [ ] Le transport `user_events` reste décoré par `BusOutageTolerantTransport`, et
      `messenger.transport.sqs.factory` est `BoundedSqsTransportFactory` (`SqsTransportFactoryWiringTest`).

> Checklists détaillées par couche : voir le `AGENTS.md` de chaque dossier.
