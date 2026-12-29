# Infrastructure Layer – Adapters & Frameworks

> **But** : implémenter les Ports Application et encapsuler les frameworks.
> Couche `src/Infrastructure/`. Règles transverses : voir `AGENTS.md` racine.

---

## Rôle

- Implémenter **tous les Ports** Application : repos, horloge, transactions, bus d'événements, etc.
- Encapsuler : Doctrine (ORM, migrations), Symfony (services, events, console), Ramsey (UUID), HTTP clients, queues, FS, etc.
- Implémenter les buses CQRS avec les bus Symfony Messenger synchrones et héberger leurs middlewares techniques.
- Héberger les **handlers de messages techniques Messenger** (`#[AsMessageHandler]`) : adaptation/IO uniquement, l'orchestration métier reste en Application.

---

## Dépendances

- Infrastructure peut dépendre de : `App\Application\...Port\...Interface` (Ports seulement), `App\Domain\...` (agrégats, VOs, events), frameworks & libs externes.
- Infrastructure ne doit **jamais** dépendre de `App\Presentation\*`.
- « Ports seulement » se lit au sens large : ce qu'Application expose comme **contrat** —
  `…\Port\*`, `Shared\CQRS\*` (buses, interfaces de messages, pour les adapters Messenger),
  `Shared\Messenger\Message\*` et `…\ReadModel\*`. Jamais un use case (Command, Query, Handler) ni un
  service applicatif.
- **Une exception, les handlers d'intégration** (`Symfony/Messenger/Event/Integration/Identity/Handler/`) :
  adaptateurs d'entrée du bus, ils traduisent un fait de `service_identity` en **Command** qu'ils
  dispatchent sur `CommandBusInterface`. Ils peuvent nommer la Command, jamais son handler ni une Query.
- Vérifié par `DependencyRule::testInfrastructureSeesOnlyApplicationContracts`,
  `testIntegrationHandlersDispatchCommandsOnly` et `testInfrastructureIgnoresPresentation` (`make stan`).

---

## Ports → Implémentations

| Port (Application) | Implémentation (Infrastructure) |
|---|---|
| `ClockInterface` | `SystemClock` |
| `TransactionalInterface` | `DoctrineTransactional` |
| `DomainEventBusInterface` | `MessengerDomainEventBus` |
| `Shared\Port\SlugGeneratorInterface` | `Adapter\Slug\SymfonySlugGenerator` |
| `ContactForm\Port\ContactFormMessageIdGeneratorInterface` | `Adapter\Uuid\ContactForm\UuidContactFormMessageIdGenerator` (le message n'est pas conservé : aucun repository) |
| `Contact\Port\ContactRepositoryInterface` | `Persistence\Doctrine\Contact\DoctrineContactRepository` (verrou consultatif par membre, index unique de la paire) |
| `Contact\Port\ContactMemberDirectoryInterface` | `Persistence\Doctrine\Contact\DoctrineContactMemberDirectory` (lit la table `member`) |
| `Forum\Port\CategoryRepositoryInterface` | `Persistence\Doctrine\Forum\DoctrineCategoryRepository` |
| `Forum\Port\TopicRepositoryInterface` | `Persistence\Doctrine\Forum\DoctrineTopicRepository` (compteurs : `ForumCounters`, contrat interne) |
| `Forum\Port\PostRepositoryInterface` | `Persistence\Doctrine\Forum\DoctrinePostRepository` (compteurs : `ForumCounters`, contrat interne) |
| `Forum\Port\ForumAuthorDirectoryInterface` | `Persistence\Doctrine\Forum\DoctrineForumAuthorDirectory` (lit la table `member` et `forum_member_stats`) |
| `Forum\Port\ForumActivityReaderInterface` | `Persistence\Doctrine\Forum\DoctrineForumActivityReader` |
| `Gallery\Port\CategoryRepositoryInterface` | `Persistence\Doctrine\Gallery\DoctrineCategoryRepository` |
| `Gallery\Port\ImageRepositoryInterface` | `Persistence\Doctrine\Gallery\DoctrineImageRepository` |
| `Gallery\Port\GalleryImageStorageInterface` | `Adapter\Storage\Gallery\S3GalleryImageStorage` (en test : `InMemoryGalleryImageStorage`) |
| `Gallery\Port\GalleryImageValidatorInterface` | `Adapter\Storage\Gallery\NativeGalleryImageValidator` |
| `Gallery\Port\GalleryImageUrlResolverInterface` | `Adapter\Storage\Gallery\GalleryImageUrlResolver` |
| `Jukebox\Port\CategoryRepositoryInterface` | `Persistence\Doctrine\Jukebox\DoctrineCategoryRepository` |
| `Jukebox\Port\SongRepositoryInterface` | `Persistence\Doctrine\Jukebox\DoctrineSongRepository` |
| `Jukebox\Port\SongAudioStorageInterface` | `Adapter\Storage\Jukebox\S3SongAudioStorage` (en test : `InMemorySongAudioStorage`) |
| `Jukebox\Port\SongAudioReaderInterface` | `Adapter\Storage\Jukebox\GetId3SongAudioReader` |
| `Jukebox\Port\SongAudioUrlResolverInterface` | `Adapter\Storage\Jukebox\SongAudioUrlResolver` |
| `Mailbox\Port\MessageRepositoryInterface` | `Persistence\Doctrine\Mailbox\DoctrineMessageRepository` (auteur effacé et messages orphelins supprimés en SQL) |
| `Mailbox\Port\ReceivedMessageRepositoryInterface` | `Persistence\Doctrine\Mailbox\DoctrineReceivedMessageRepository` (verrou consultatif par boîte, lignes d'un lot verrouillées par identifiant) |
| `Mailbox\Port\MailboxMemberDirectoryInterface` | `Persistence\Doctrine\Mailbox\DoctrineMailboxMemberDirectory` (lit la table `member`) |
| `Guestbook\Port\SignatureRepositoryInterface` | `Persistence\Doctrine\Guestbook\DoctrineSignatureRepository` |
| `Member\Port\MemberRepositoryInterface` | `Persistence\Doctrine\Member\DoctrineMemberRepository` |
| `Member\Port\MemberForumPostCountReaderInterface` | `Persistence\Doctrine\Member\DoctrineMemberForumPostCountReader` (lit `forum_member_stats`, que tient `ForumCounters`) |
| `News\Port\ArticleRepositoryInterface` | `Persistence\Doctrine\News\DoctrineArticleRepository` |
| `News\Port\CommentRepositoryInterface` | `Persistence\Doctrine\News\DoctrineCommentRepository` |
| `News\Port\NewsAuthorDirectoryInterface` | `Persistence\Doctrine\News\DoctrineNewsAuthorDirectory` (lit la table `member`) |
| `News\Port\ArticleImageStorageInterface` | `Adapter\Storage\News\S3ArticleImageStorage` (en test : `InMemoryArticleImageStorage`) |
| `News\Port\ArticleImageValidatorInterface` | `Adapter\Storage\News\NativeArticleImageValidator` |
| `News\Port\ArticleImageUrlResolverInterface` | `Adapter\Storage\News\ArticleImageUrlResolver` |
| `Partner\Port\PartnerRepositoryInterface` | `Persistence\Doctrine\Partner\DoctrinePartnerRepository` |
| `Partner\Port\PartnerImageStorageInterface` | `Adapter\Storage\Partner\S3PartnerImageStorage` (en test : `InMemoryPartnerImageStorage`) |
| `Partner\Port\PartnerImageValidatorInterface` | `Adapter\Storage\Partner\NativePartnerImageValidator` |
| `Partner\Port\PartnerImageUrlResolverInterface` | `Adapter\Storage\Partner\PartnerImageUrlResolver` |
| `Portfolio\Port\SiteRepositoryInterface` | `Persistence\Doctrine\Portfolio\DoctrineSiteRepository` |
| `Portfolio\Port\SiteImageStorageInterface` | `Adapter\Storage\Portfolio\S3SiteImageStorage` (en test : `InMemorySiteImageStorage`) |
| `Portfolio\Port\SiteImageValidatorInterface` | `Adapter\Storage\Portfolio\NativeSiteImageValidator` |
| `Portfolio\Port\SiteImageUrlResolverInterface` | `Adapter\Storage\Portfolio\SiteImageUrlResolver` |
| `Survey\Port\QuestionRepositoryInterface` | `Persistence\Doctrine\Survey\DoctrineQuestionRepository` |

`Shared\Port\FileInterface` n'a pas d'implémentation ici : c'est la forme du fichier téléversé, que
la Presentation fournit (`Shared\Adapter\SymfonyFileAdapter`).

Chaque module ajoute ici les siens (`<Module>RepositoryInterface` → `Doctrine<Module>Repository`, …).

> **Règle** : interface dans `src/Application/…/Port`, implémentation + dépendances framework dans `src/Infrastructure/...`, **binding dans `config/services.yaml`**.

### Contrats internes à Infrastructure (≠ Ports)

Une interface dont **aucun** use case / service applicatif n'est consommateur n'est pas un Port : elle
reste dans `src/Infrastructure/`, à côté de son implémentation.

| Contrat interne | Implémentation | Consommateurs |
|---|---|---|
| `Adapter\Cache\QueryCacheInterface` | `SymfonyTagAwareQueryCache` | `QueryCacheMiddleware`, `CacheInvalidationMiddleware` |
| `Adapter\Uuid\UuidGeneratorInterface` | `RamseyUuidGenerator` | repositories Doctrine, `UuidContactFormMessageIdGenerator` |
| `Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface` | `Persistence\Doctrine\Inbox\DoctrineProcessedEventLedger` | handlers `Symfony\Messenger\Event\Domain\Handler` et `…\Event\Integration\Identity\Handler` |

> Avant de créer une interface dans `src/Application/…/Port`, vérifier qu'elle est bien injectée par un
> handler ou un service applicatif. Sinon → `src/Infrastructure/`.

### Où vit l'accès Doctrine

**Un fichier qui connaît le schéma vit dans `src/Infrastructure/Persistence/`.** Le critère n'est pas
« est-ce une entité ? » mais « ce fichier nomme-t-il une table, une colonne, ou du SQL dialectal ? ».

C'est pour cela que `DoctrineProcessedEventLedger` a quitté `Symfony/Messenger/Event/` : il porte le nom
de la table `processed_event` et un `ON CONFLICT` propre à PostgreSQL. Avec la migration, ce
sont les deux seuls fichiers à dépendre de cette table ; les garder voisins évite qu'un renommage
oblige à fouiller un dossier `Symfony/`. Son **interface**, elle, reste auprès de ses consommateurs :
c'est le contrat, il ne connaît aucun schéma.

**Co-localiser interface et implémentation est la norme** — c'est ce que font `Adapter/Cache/`
et `Adapter/Uuid/`, dossiers nommés par la **fonction**, l'implémentation nommée par
la technologie. Ça ne pose aucun problème là : Redis, le cache Symfony et Ramsey ne nomment ni table
ni colonne.

**Sauf quand l'implémentation connaît le schéma** : elle part alors dans `Persistence/`, et le
contrat reste auprès de ses consommateurs. C'est le cas des repositories —
`<Module>RepositoryInterface` dans `Application/<Module>/Port/`, `Doctrine<Module>Repository`
dans `Persistence/Doctrine/<Module>/` — et c'est pour la même raison que `ProcessedEventLedgerInterface` reste dans
`Symfony/Messenger/Event/`. La mettre auprès de son adaptateur donnerait aux handlers un
`use App\Infrastructure\Persistence\Doctrine\Inbox\ProcessedEventLedgerInterface` : la flèche de
dépendance s'inverserait, le nom laisserait croire que Doctrine fait partie du contrat, et un second
adaptateur — une inbox Redis, un double en mémoire — n'aurait plus de place logique.

Vérification, qui doit ne rendre que les exceptions ci-dessous :

```bash
grep -rn '^use Doctrine' src/ | grep -v 'src/Infrastructure/Persistence'
```

- **Exception assumée** : les fixtures (`Symfony/DataFixtures/**`) étendent `Fixture` et reçoivent un
  `ObjectManager` — c'est le contrat du bundle, il n'y a pas de version sans Doctrine.
- Une commande console (`Symfony/Command/`) passe par les Bus, jamais par l'`EntityManager` :
  modifier une entité Doctrine sans passer par le Domain contourne ses invariants.

---

## Domain Events : outbox et idempotence

Les use cases publient leurs Domain Events **dans** leur transaction via `DomainEventBusInterface`
(cf. `src/Application/AGENTS.md`). `MessengerDomainEventBus` les écrit dans l'outbox Doctrine
(`messenger_messages`, queue `domain_events`) sur la connexion transactionnelle courante : agrégat et
événements sont commités ensemble. Les réactions ne s'exécutent qu'au worker
`messenger:consume domain_events`.

Règles pour un handler d'événement (`src/Infrastructure/Symfony/Messenger/Event/Domain/Handler/`) :

- Un handler par réaction, annoté `#[AsMessageHandler(bus: 'event.bus')]` — pas de subscriber monolithique.
- **Effet en base** : `markProcessed()` dans la même transaction que l'effet.
- **Effet externe** (e-mail, Redis) : `ProcessedEventLedgerInterface::once()`, qui marque après succès.
- **Journalisation seule** : pas de ledger, l'effet est idempotent par nature.
- Une situation métier attendue (token périmé ou remplacé, agrégat disparu) est un **no-op** : la
  journaliser, la marquer comme traitée, puis retourner normalement. Réserver
  `UnrecoverableMessageHandlingException` à un message réellement invalide, jamais à un état métier normal.
- Une **dépendance momentanément injoignable**, reconnue comme telle par son adaptateur, se rend à
  Messenger en `RecoverableMessageHandlingException` : rejouée sans limite de nombre, elle se rattrape
  seule au retour de la dépendance. Jamais pour un échec quelconque, qui n'atteindrait alors jamais la
  file d'échec. Modèle : `PublishUserIntegrationEventHandler` de service_identity.
- **Un appel réseau d'un worker est borné dans le temps**, sans quoi une connexion coupée sans
  réponse le bloque jusqu'à `default_socket_timeout` (300 s) et retient tous les messages derrière
  lui. La réception SQS l'est par `Symfony/Messenger/Transport/BoundedSqsTransportFactory` (30 s par
  requête).
- Tout handler consommant un transport asynchrone porte `sign: true` dans `#[AsMessageHandler]` :
  Messenger vérifie ainsi l'HMAC du corps avant le handler. La signature protège l'intégrité, jamais
  la confidentialité ; les messages restent dépourvus de secrets.
- Les événements sont sérialisés par le `PhpSerializer` de Messenger : **vider `domain_events` et `failed_domain_events`
  avant tout renommage ou déplacement** d'une classe d'événement ou d'un Value Object qu'elle transporte.
- **Un `messenger:failed:retry` qui échoue de nouveau laisse le message dans sa file d'échec** : c'est
  `Symfony/Messenger/Failure/KeepFailedReplayInFailureTransportListener` qui le garantit. Sans lui,
  Messenger supprimait un rejeu raté depuis `failed_domain_events`, sa propre file d'échec. Ne pas « corriger » en déclarant une file comme sa
  propre `failure_transport` : c'est exactement le cas où Messenger renonce.
- **Une base injoignable fait attendre le consommateur de l'outbox, elle ne le tue pas** :
  `Symfony/Messenger/Transport/DatabaseOutageTolerantTransport` décore `domain_events`, attend de 1 à
  30 s et rend « aucun message ». Sans lui, Supervisor passait le consommateur `FATAL` après quatre
  minutes de panne, et plus rien ne publiait au retour de la base. Seules les pertes de connexion
  comptent : toute autre erreur doit continuer de tuer le processus. Câblage gardé par
  `DatabaseOutageTolerantTransportWiringTest` (`infra.symfony.messenger.transport`).
- **Un broker injoignable fait attendre le consommateur `async`, il ne le tue pas** :
  `Symfony/Messenger/Transport/BrokerOutageTolerantTransport`, copié de service_identity, décore
  `async` sur le même motif. Rien n'est routé vers `async` aujourd'hui (le transport attend un
  traitement lourd) ; les e-mails n'y passeront pas, ils iront au futur service Notification par le
  bus. Câblage gardé par `BrokerOutageTolerantTransportWiringTest` (`infra.symfony.messenger.transport`).

> Référence complète (outbox, worker, régimes d'idempotence, diagnostic, recettes) :
> [`docs/domain_events.md`](../../docs/domain_events.md).

---

## Rangement de `Adapter/` — règle

**`Adapter/` est rangé par fonction**, jamais par module : `Cache/`, `Slug/`,
`Storage/`, `Time/`, `Uuid/`. Dans une fonction que plusieurs modules implémentent, **un dossier par module**, et ce qui
leur est commun reste à plat à côté d'eux :

```text
Adapter/Storage/
├── BoundedS3ClientFactory.php   le client S3 borné, commun à tous les modules
├── Gallery/                     S3GalleryImageStorage, NativeGalleryImageValidator, GalleryImageUrlResolver
├── Jukebox/  Member/  Partner/  Portfolio/
```

Une nouvelle fonction (un nouveau type de stockage, par exemple) ouvre son dossier au premier niveau
d'`Adapter/`, sur le même modèle.

`tests/` le reproduit.

---

## Rangement de `Symfony/Messenger/Event/` — règle

Deux compartiments, les mêmes dans service_shop, et `tests/` les reproduit :

```text
Symfony/Messenger/Event/
├── Domain/        nos Domain Events : bus, collecteur, `Handler/` (outbox)
├── Integration/   les faits des autres services, un dossier par émetteur
│   └── Identity/  sérialiseur, `Message/`, `Handler/`, `Fallback/`
└── Inbox/         `ProcessedEventLedgerInterface`, le registre d'idempotence des deux premiers ;
                   son implémentation Doctrine connaît le schéma : `Persistence/Doctrine/Inbox/`
```

Rien ne se pose à plat dans `Event/`.

## Événements d'intégration : ce qui vient de `service_identity`

`Symfony/Messenger/Event/Integration/` porte ce que `service_identity` publie sur le bus — un
message par type du contrat, leur sérialiseur, et les handlers qui les traduisent en commandes du
module Member. Rien de tout cela n'appartient au Domain : ce sont des faits **de l'émetteur**, dans
son vocabulaire, et **aucune classe n'est partagée entre les deux services**. Repris de service_shop,
qui a payé chacun de ces pièges ; le détail est dans [`docs/integration_events.md`](../../docs/integration_events.md).

Un dossier par **émetteur** (`Identity/` aujourd'hui), puis un par **rôle** — un nouvel émetteur
ajoute son dossier sans toucher aux autres :

```text
Event/Integration/Identity/
├── UserIntegrationEventSerializer.php   la frontière : JSON du contrat → message
├── Message/    le contrat, une classe par type
├── Handler/    traduit un fait en Command du module (`ProvisionMemberOnUserCreatedHandler`…)
└── Fallback/   ce qui ne se traduit pas : type inconnu acquitté, corps invalide conservé
```

| Classe | Rôle |
|---|---|
| `Message/UserIntegrationEvent`, `UserAccountCreatedIntegrationEvent` et leurs enfants | le contrat, une classe par type ; `username` facultatif sur les créations, obligatoire sur `renamed` |
| `UserIntegrationEventSerializer` | JSON → message, et relecture de ses propres renvois de retry. Ne lève jamais sur le contrat : rend `UndecodableIntegrationEvent` |
| `Fallback/UndecodableIntegrationEvent` + `RejectUndecodableIntegrationEventHandler` | un corps qui viole le contrat, conservé : rejeté sans retry vers `failed_user_events`, relu à chaque `messenger:failed:retry` |
| `Fallback/UnsupportedIntegrationEvent` + `LogUnsupportedIntegrationEventHandler` | type inconnu ou version postérieure : `warning` puis acquittement |
| `Handler/*Member*Handler` | `once()` autour du dispatch ; seuls autorisés à nommer une Command (PHPat) |
| `Symfony/Messenger/Transport/BusOutageTolerantTransport` | décore `user_events` : un bus injoignable fait attendre le consommateur au lieu de le tuer |
| `Symfony/Messenger/Transport/BoundedSqsTransportFactory` | remplace la fabrique SQS : chaque requête bornée à 30 s |

Règles, dont trois dont l'oubli ne lève rien :

- **Un handler traduit, il ne décide pas.** Pas de lecture, pas de règle, et surtout **pas de
  `transactional()`** : celle du cas d'usage n'y serait plus qu'un *savepoint*, et ce que la commande
  fait après son commit (purge du cache, retrait de fichier) partirait avant le vrai commit.
- **Le marquage de l'inbox suit l'effet**, hors de sa transaction, déjà validée : c'est l'ordre que
  tient `ProcessedEventLedgerInterface::once()`. L'ordre inverse échangerait un doublon contre une perte.
- **Jamais `DomainEventInterface` sur un message d'intégration, jamais `sign: true` sur leurs
  handlers.** `LogDomainEventHandler` déclare `sign: true` ; l'émetteur n'a pas notre
  `kernel.secret`, et chaque message serait refusé à la lecture, donc supprimé de la file.
- **Le sérialiseur s'injecte par `SerializerInterface`**, jamais par sa classe : `sign: true` le fait
  décorer par `SigningSerializer` (`IntegrationHandlersWiringTest`).

---

## Mapping Domain ↔ Persistence

- Entités Doctrine **≠** entités Domain.
- Les entités Doctrine vivent dans `src/Infrastructure/Persistence/Doctrine/<Module>/...`, à côté de
  leurs repositories et mappers, et leur nom se termine obligatoirement par `Entity`
  (`SignatureEntity`, `TopicEntity`, etc.).
- Elles sont exclues de l'autowiring et de l'autoconfiguration par le glob
  `src/Infrastructure/Persistence/Doctrine/**/*Entity.php` dans `config/services.yaml` : ne pas les
  enregistrer comme services.
- Le mapping Doctrine couvre `src/Infrastructure/Persistence/Doctrine` avec le préfixe
  `App\Infrastructure\Persistence\Doctrine` ; il ne retient que les classes portant des attributs ORM.
- Mappers dédiés :
  - `SignatureMapper::toDomain(SignatureEntity $entity): Signature`,
  - `SignatureMapper::toDoctrine(Signature $signature, ?SignatureEntity $entity = null): SignatureEntity`.
- Le mapper consomme des VOs Domain, appelle `Signature::reconstitute()` pour reconstruire l'agrégat **sans events**, et **préserve les timestamps** Domain.

### Champs immuables : n'écrire que sur la branche de création

L'UnitOfWork compare les champs par **identité stricte** (`!==`), pas par valeur. Un champ typé objet
réaffecté à chaque mapping (`Uuid::fromString(...)`, VO reconstruit…) produit une nouvelle instance :
égale par valeur, différente par identité. Doctrine le voit donc comme **modifié à chaque `save()`**.

Conséquences, toutes silencieuses :

- un `UPDATE` est émis même quand rien n'a changé ;
- le vrai changeset est noyé, ce qui masque les autres champs faussement sales.

**Do**

- Affecter l'identifiant **uniquement** dans la branche de création :

```php
public function toDoctrine(DomainFoo $foo, ?DoctrineFoo $entity = null): DoctrineFoo
{
    if (null === $entity) {
        $entity = new DoctrineFoo();
        $entity->setId(Uuid::fromString($foo->getId()->toString()));
    }

    $entity->setLabel($foo->getLabel()->toString()); // champs mutables : toujours réaffectés

    return $entity;
}
```

- Traiter de la même façon **tout champ objet immuable** — un rattachement fixé à la création dont le
  modèle de domaine n'expose aucun mutateur (ex. `Post::$topicId`).
- Pour un agrégat **entièrement** immuable (ex. `Message` de Mailbox : envoyé, jamais modifié),
  ne pas prévoir de chemin « entité managée » du tout : `MailboxMapper::messageToDoctrine()` ne prend
  pas de second paramètre et le `add()` du repository ne fait **pas** de `find()` préalable. L'identifiant venant de
  `nextIdentity()`, cette lecture est un aller-retour SQL perdant par construction ; un identifiant
  déjà pris doit échouer bruyamment plutôt qu'écraser en silence.

**Don't**

- `$entity ??= new DoctrineFoo();` suivi d'un `setId(...)` inconditionnel : c'est la forme exacte qui
  crée le faux positif.
- Se fier au fait que « ça marche » : le symptôme n'est visible ni dans les tests ni à l'œil nu, seulement
  dans le profiler SQL sous la forme d'un `UPDATE … SET id = ?, …`.

**Vérifier**

Sur un agrégat chargé depuis la base, un mapping aller-retour sans modification métier doit produire un
changeset **vide** :

```php
$mapper->toDoctrine($mapper->toDomain($entity), $entity);
$em->persist($entity);
$em->getUnitOfWork()->computeChangeSets();
$em->getUnitOfWork()->getEntityChangeSet($entity); // doit être []
```

> Attention : sur une entité **fraîchement créée**, les collections sont déjà initialisées et le
> changeset est trompeur. Toujours recharger depuis la base (`$em->clear()` puis `find()`) avant de
> mesurer — c'est le seul état qui reproduit un vrai cas d'usage.

---

## Pagination

**`Paginator` : préciser `fetchJoinCollection`**

`new Paginator($qb)` laisse le second argument à `true`. Ce mode n'est nécessaire que si la DQL
fetch-join une association **to-many** : sans lui, le `LIMIT` porterait sur des lignes dupliquées par
le produit cartésien. Doctrine passe alors par un détour en **3 requêtes** — comptage, puis ids
distincts de la page, puis `SELECT … WHERE id IN (?, ? … × itemsPerPage)`.

Aucune requête paginée du projet ne fetch-join de collection : toutes passent `false`, ce qui ramène
à **2 requêtes**. Un fetch-join **to-one** (`ManyToOne`) ne duplique pas les lignes et n'impose donc
pas `true` — le fetch-join reste actif, sans N+1 sur l'association.

> À l'ajout d'une nouvelle requête paginée : passer `false` par défaut, et ne repasser à `true` que
> si un `OneToMany` / `ManyToMany` est fetch-joint. Vérifier alors qu'une page ne contient pas de
> doublon et que deux pages consécutives ne se recouvrent pas.

**`setUseOutputWalkers(false)` quand la requête s'y prête**

Avec `fetchJoinCollection: false`, les *output walkers* ne pilotent plus que la requête de comptage.
Laissés actifs, ils produisent un COUNT à triple imbrication dont la sous-requête interne sélectionne
**toutes les colonnes** de l'entité (texte des messages compris) juste pour être comptées :

```sql
SELECT COUNT(*) FROM (SELECT DISTINCT id_0 FROM (SELECT g0_.id, g0_.author, g0_.message, … FROM guestbook_signature g0_))
```

Désactivés, Doctrine utilise `CountWalker` et génère `SELECT count(DISTINCT g0_.id) FROM guestbook_signature g0_`.

Condition de sûreté : `CountWalker` ne sait pas traiter un `HAVING`, et un `ORDER BY` sur une
expression aliasée ou calculée doit rester du ressort des output walkers. Aucune requête paginée du
projet n'est dans ce cas — les champs triables sont tous des colonnes d'entité, éventuellement d'une
entité jointe en to-one, ce qui reste supporté.

> **Vérifier après coup, pas seulement à la lecture** : le comptage est ce que change ce réglage.
> Comparer les en-têtes `X-Total-Count` / `X-Total-Pages` avant et après, cache vidé, sur chaque
> collection touchée.

**Toujours terminer le tri par une clé totale**

Un `ORDER BY` sur une colonne non unique ne définit pas un ordre complet : PostgreSQL ne garantit
pas l'ordre relatif des ex aequo, et `LIMIT/OFFSET` s'appuie sur deux requêtes distinctes. Une même
ligne peut donc apparaître sur deux pages, une autre sur aucune. Le tri par défaut des listes est
`createdAt DESC`, or `created_at` est un `timestamp(0)` — **précision à la seconde**, donc les ex
aequo sont possibles dès que deux lignes sont créées dans la même seconde.

Chaque `applyOrdering()` termine donc par l'identifiant :

```php
foreach ($orderBy as $field => $direction) {
    // … tri demandé par le client …
}

$qb->addOrderBy('s.id', 'ASC');
```

Le tri client reste prioritaire ; l'identifiant n'intervient qu'en départage.

> Symptôme si on l'oublie : intermittent, invisible en test, et il n'apparaît qu'à partir du moment
> où le plan change (tri externe, workers parallèles, bascule en index scan). Ne pas attendre de
> pouvoir le reproduire pour l'appliquer — sur les jeux de données actuels, il n'y a aucun ex aequo
> et le défaut est indétectable.

---

## Trier par titre : par le slug

La base (image `postgres:*-alpine`) compare les textes octet par octet, malgré sa collation
`en_US.utf8` : « Éclair » et « zebra » y passent après « Zoo ». Un titre se trie donc par son slug, sans
casse ni accents, en SQL (`'title' => 's.slug'`) comme en mémoire. Un texte sans slug, comme le titre
d'un morceau, se trie par `SEARCHABLE(s.title)`. Le pseudo d'un membre garde encore l'ordre d'octets.

---

## Index & contraintes Doctrine

**Do**

- Déclarer les index et contraintes uniques **dans l'entité Doctrine** via les attributs `#[ORM\Index]` / `#[ORM\UniqueConstraint]` (source de vérité), pas seulement dans la migration.
- Nommer explicitement en PascalCase :
  - index → `{Entité}{Colonnes}Idx` (ex. `ContactRequesterIdx`, `GalleryImageCategoryIdx`),
  - contraintes uniques → `{Entité}{Colonnes}Uniq` (ex. `PortfolioSiteTitleUniq`, `SurveyQuestionSlugUniq`).
- Déclarer **explicitement** les index implicites des clés étrangères (`ManyToOne` / `OneToOne`) pour figer leur nom.
- Garder des noms **identiques** entre les attributs d'entité et la migration.
- Vérifier l'absence de diff via `php bin/console doctrine:schema:update --dump-sql` après toute modification d'index.

**Don't**

- Laisser Doctrine générer un nom hashé (`IDX_…` / `UNIQ_…`) : cela crée un diff de renommage permanent au `schema:update`.
- Mettre un index récupérable en attribut uniquement dans la migration. Exceptions tolérées (sans équivalent attribut) : `CHECK` constraints et index fonctionnels (GIN/`trgm`, expressions).

---

## Gestion du temps

- `SystemClock` implémente `ClockInterface` :

```yaml
# config/services.yaml
services:
    App\Application\Shared\Port\ClockInterface:
        alias: App\Infrastructure\Service\SystemClock
```

- `new \DateTimeImmutable()` est **autorisé** dans Infrastructure (seule couche où l'horloge réelle est instanciée) :
  - `SystemClock::now()` → `new \DateTimeImmutable()`,
  - entités Doctrine (lifecycle callbacks, `prePersist`, constructeurs d'entités),
  - event subscribers, console commands.
- Domain et Application **ne doivent jamais** l'instancier directement (reçoivent `$now` ou injectent `ClockInterface`).

---

## Fixtures

Un seul jeu, `dev`, sous `Symfony/DataFixtures/dev/<Module>/` (livre d'or : 70 signatures). C'est la
seule source de données du service : rien n'est repris de la base de l'ancienne API.

- `make fixtures` **purge la base dev**, puis vide le cache des queries (`cache.tag`) : une fixture
  écrit sans passer par le bus, aucun Domain Event ne purge donc les listes déjà en cache.
  `make install` et `make reinstall` l'appellent.
- Enregistrées sous `when@dev` uniquement (`config/services.yaml`) : elles dépendent de
  `fakerphp/faker`, dépendance de dev. Les déclarer inconditionnellement casserait la compilation du
  conteneur après un `composer install --no-dev`.
- **Une fixture écrit des entités Doctrine, pas des agrégats** : elle court-circuite les Value Objects
  et doit donc respecter elle-même les bornes du Domain (en citant leurs constantes, ex.
  `SignatureAuthor::MAX_LENGTH`).
- **Il n'existe pas de fixtures `test`**, comme dans le shop : chaque test API pose son propre jeu par
  un seeder (`tests/Presentation/Api/<Module>/<Ressource>TestDataSeeder.php`) qui passe par les
  repositories, et DAMA l'annule à la fin du test. Pas de `doctrine:fixtures:load -e test` à jouer.
- Ajouter des fixtures `dev` uniquement si elles servent un parcours métier réaliste ou l'UX de développement ; ne pas préremplir un état qui doit naturellement démarrer vide.
- Les fixtures d'une feature déclarent leurs dépendances via `DependentFixtureInterface` et réutilisent les références des fixtures amont (`MemberFixtures`) au lieu de requêter une donnée arbitraire.
- Un seeder de test est déterministe : identifiants nommés en constantes, volumes limités, dates fixes.
- Ajouter des références (`addReference`) aux entités seedées si une feature aval doit composer ses propres données.
- Toute fixture déclare le groupe `dev` via `FixtureGroupInterface`.
- Traduire l'anglais de démonstration en français au chargement est décidé mais reporté :
  [`docs/src/Infrastructure/Symfony/DataFixtures.md`](../../docs/src/Infrastructure/Symfony/DataFixtures.md).

---

## Tests Infrastructure

Deux périmètres, jamais mélangés :

- **`tests/Infrastructure/Unit/`** — `PHPUnit\Framework\TestCase` **uniquement**. Aucun `bootKernel()`,
  aucun accès conteneur, aucune DB : l'adapter est instancié à la main avec des doubles (`ArrayAdapter`,
  stubs de `EntityManagerInterface`, etc.). Suites : `infra.api_platform`,
  `infra.symfony.messenger.cqrs`, `infra.symfony.messenger.event`, `infra.symfony.messenger.failure`,
  `infra.symfony.messenger.transport`, `infra.symfony.security`.
- **`tests/Infrastructure/Integration/`** — `KernelTestCase` : ce qu'on ne peut vérifier qu'avec le vrai
  Doctrine ou le vrai conteneur (requêtes DQL, mappers, outbox/ledger, câblage Messenger et bindings de
  Ports). Suites : `infra.api_platform`, `infra.persist`,
  `infra.symfony.messenger.cqrs`, `infra.symfony.messenger.event`, `infra.symfony.messenger.transport`.

> Règle : si un test a besoin du kernel, il n'a rien à faire dans `Unit/`. Inversement, un test qui boote
> le kernel sans jamais s'en servir doit passer en `TestCase`.

---

## Checklist Infrastructure

- [ ] Chaque Port Application a une implémentation claire dans `src/Infrastructure/...`.
- [ ] Le mapping Domain ↔ Doctrine est géré par des mappers dédiés (pas de raccourci).
- [ ] Identifiants et champs objets immuables affectés **uniquement** dans la branche de création du mapper ; un mapping aller-retour sans modification métier produit un changeset vide.
- [ ] Aucun côté inverse `OneToMany` déclaré sans code qui le lit ; aucune entité Doctrine exposée en `#[ApiResource]`.
- [ ] Aucun code Infra ne dépend de `src/Presentation/`.
- [ ] Tous les bindings Ports → Implémentations sont dans `config/services.yaml`.
- [ ] Index/contraintes déclarés dans l'entité (`#[ORM\Index]`/`#[ORM\UniqueConstraint]`), nommés `…Idx`/`…Uniq`, identiques à la migration, sans diff `schema:update`.
- [ ] Toute nouvelle feature persistée fournit ses fixtures `dev` si elles servent le parcours métier local, et un seeder pour ses tests API.
