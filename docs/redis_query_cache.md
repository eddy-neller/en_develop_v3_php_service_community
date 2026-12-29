# Cache Redis des Queries

Ce document décrit le cache applicatif (Redis, tag-aware) posé sur certaines Queries CQRS : ici on
cache le **résultat du handler**, avant toute sérialisation HTTP. Le service n'a pas de cache
HTTP Varnish.

## 1) Vue d'ensemble

```text
query.bus : logging → exception unwrapping → QueryCacheMiddleware → Messenger defaults → handler
```

`QueryCacheMiddleware` (`src/Infrastructure/Symfony/Messenger`)
intercepte chaque Query sur `query.bus`. Si la Query n'implémente pas `CacheableQueryInterface`, le
middleware est un no-op et délègue directement à la suite de la chaîne. Voir
[`CQRS_messenger.md`](CQRS_messenger.md) pour la place de ce middleware dans le pipeline complet.

**Les queries de Gallery sont cacheables, sous deux tags** : `gallery` pour les catégories
(`DisplayCategoryQuery`, `DisplayListCategoryQuery`), `gallery-images` pour les images
(`DisplayImageQuery`, `DisplayListImageQuery`). Pas un tag par catégorie : déplacer une catégorie ou
une image change les totaux de branche et le fil d'Ariane de catégories qu'on n'a pas chargées. Tout
événement Gallery purge les deux tags (`DomainEventCacheTags`), sauf une vue d'image
(`ImageViewedEvent`), qui ne purge que `gallery-images` : elle ne change que le `nbView` d'une image,
et le menu des catégories reste en cache. Le compteur reste écrit par un `UPDATE … + 1` atomique,
mais la vue est un fait de l'agrégat, publié dans la même transaction : le `nbView` se voit dès la
relecture.

**Les queries de Jukebox suivent la même règle, sous leurs propres tags** : `jukebox` pour les
catégories (`Jukebox\…\DisplayCategoryQuery`, `DisplayListCategoryQuery`), `jukebox-songs` pour les
morceaux (`DisplaySongQuery`, `DisplayListSongQuery`). Un fait du jukebox ne vide pas le cache de la
galerie, ni l'inverse. Une écoute (`SongListenedEvent`), publiée dans la transaction de l'incrément
atomique, ne purge que `jukebox-songs` : `nbListen` se voit dès la relecture, sans vider le menu.
Seule `DisplayCategorySongsQuery` (tous les morceaux d'une catégorie, sans pagination) porte les deux
tags : une catégorie supprimée doit répondre 404, pas sa liste en cache.

**Un clic sur un partenaire ou sur un site est un fait métier** (`PartnerClickedEvent`,
`SiteClickedEvent`) : l'agrégat l'enregistre, le handler le publie dans la transaction de
l'incrément, et `DomainEventCacheTags` purge le tag `partners` ou `portfolio-sites` comme pour tout
fait du module. Le nouveau `nbClic` se voit donc dès la relecture, sur la fiche et dans les
listes. Le compteur reste écrit par un `UPDATE … + 1`
atomique, jamais par `save()`. Tout fait de Member purge aussi `partners` : l'administrateur cherche
un partenaire par le pseudo de son propriétaire.

**La liste des membres a son propre tag, `community-members`** (`DisplayListMemberQuery`, réservée
à l'administrateur) : tout fait de Member la purge entière, à côté de la fiche du membre concerné.
Un renommage peut faire changer un membre de page, une suppression le retire, un provisionnement
l'ajoute. La recherche `q` fait partie de la clé.

**Les queries de News sont cacheables sous un seul tag `news`** (`DisplayArticleQuery`,
`DisplayListArticleQuery`, `DisplayListCommentQuery`) : un commentaire écrit change le `nbComment` de
son article dans toutes les listes. C'est aussi **le premier module purgé par les faits d'un autre** :
il affiche sous chaque article et chaque commentaire le pseudo et le profil public de l'auteur, lus
dans le module Member au moment de la query. Tout fait de Member purge donc, en plus de la fiche du
membre, le tag `news` (`DomainEventCacheTags`) ; sans quoi un membre renommé garderait son ancien
pseudo sous ses commentaires jusqu'à l'expiration du TTL. Le lecteur fait partie de la clé : un
article en attente n'est visible que de son auteur et de l'administrateur. Un commentaire seul, ouvert
pour être corrigé (`DisplayCommentQuery`), n'est pas mis en cache : la réponse dépend de qui la
demande.

**Les queries de Forum sont cacheables sous deux tags, comme Gallery** : `forum` pour les
catégories (`Forum\…\DisplayCategoryQuery`, `DisplayListCategoryQuery`), `forum-topics` pour les
sujets et les messages (`DisplayTopicQuery`, `DisplayListTopicQuery`, `DisplayPostQuery`,
`DisplayListPostQuery`). Une réponse change les compteurs et le dernier message de son sujet **et**
de sa catégorie : tout fait du forum purge donc les deux tags, et
`community-member-forum-posts` pour les fiches des membres, qui affichent leur nombre de messages.
Sauf une vue de sujet (`TopicViewedEvent`), qui ne change que le `nbView` du sujet et ne purge que
`forum-topics`. Comme
News, le forum affiche le pseudo et le profil public de ses auteurs, lus dans Member : tout fait de
Member purge aussi `forum` et `forum-topics` (`DomainEventCacheTags`). Le lecteur ne fait pas partie
de la clé : tout le forum est public, et les droits d'un membre sur un message ne se décident qu'à
l'écriture.

**Les queries de Survey ne sont pas cacheables, exprès** (`DisplayQuestionQuery`,
`DisplayListQuestionQuery`). Elles portent les votes, qui doivent se voir aussitôt. Or un vote est un
`UPDATE … SET vote_count = vote_count + 1` direct, sans agrégat chargé ni événement de domaine, donc
sans tag à purger. Le cacher servirait des résultats périmés pendant toute la durée du TTL. Leurs
événements n'ont donc aucun tag (`DomainEventCacheTags`).

## 2) Contrats

- **Application** — `App\Application\Shared\CQRS\Query\CacheableQueryInterface`
  (`src/Application/Shared/CQRS/Query/CacheableQueryInterface.php`) : étend `QueryInterface`, ajoute
  `cacheKey(): string`, `cacheTtl(): int`, `cacheTags(): array`. Une Query cacheable porte donc
  elle-même la logique de clé/TTL/tags — aucune configuration externe. C'est le **seul** contrat de
  cache connu de l'Application.
- **Infrastructure** — `App\Infrastructure\Adapter\Cache\QueryCacheInterface`
  (`src/Infrastructure/Adapter/Cache/QueryCacheInterface.php`) : contrat interne
  `get(key, ttlSeconds, tags, callback)` / `invalidateTags(tags)`. Ce n'est **pas** un Port : aucun
  use case ne l'injecte, seuls `QueryCacheMiddleware` et `CacheInvalidationMiddleware` le consomment
  (cf. `src/Infrastructure/AGENTS.md`).

## 3) Implémentation (Infrastructure)

- `App\Infrastructure\Adapter\Cache\SymfonyTagAwareQueryCache`
  (`src/Infrastructure/Adapter/Cache/SymfonyTagAwareQueryCache.php`) implémente `QueryCacheInterface`
  au-dessus du pool Symfony `cache.tag`.
- `config/packages/cache.yaml` :
  - `framework.cache.app: cache.adapter.redis`, `default_redis_provider: '%env(REDIS_URL)%'`.
  - Pool `cache.tag` → adapter `cache.adapter.redis_tag_aware` (permet `invalidateTags()`).
  - En `when@test`, `cache.tag` bascule sur `cache.adapter.array` (pas de Redis en tests).
- Redis local : `REDIS_URL` / `REDIS_PORT` dans `.env.dist`, service exposé par
  `docker-compose.override.yaml`.

Le résultat mis en cache est l'objet retourné par le handler (ReadModel, ex. `ImageList`,
`CategoryList`, `MemberItem`), sérialisé tel quel par le pool Symfony Cache. Ce sont des DTOs
`readonly` simples (pas d'entités Doctrine ni de closures), donc sérialisables sans précaution
particulière.

## 4) Mécanique du cache hit / miss (`QueryCacheMiddleware`)

```php
$result = $this->cache->get(
    key: $query->cacheKey(),
    ttlSeconds: $query->cacheTtl(),
    tags: $query->cacheTags(),
    callback: function () use ($envelope, $stack, &$handledEnvelope): mixed {
        $handledEnvelope = $stack->next()->handle($envelope, $stack);
        return $this->resultExtractor->extract($handledEnvelope);
    },
);
```

- **Miss** : le callback exécute la suite du pipeline (`handle()` réel), extrait le résultat via
  `HandledResultExtractor`, et `TagAwareCacheInterface::get()` le stocke sous `cacheKey()` avec
  `cacheTtl()` et les tags `cacheTags()`.
- **Hit** : le callback n'est jamais appelé, le handler n'est pas exécuté. Le middleware reconstruit
  un `HandledStamp` synthétique (`handlerName: 'query_cache'`) autour du résultat déjà en cache, pour
  que l'adapter de bus (`MessengerQueryBus`) conserve exactement le même contrat qu'un appel réel
  (`HandledResultExtractor` exige un unique `HandledStamp`).
- Une exception levée par le handler pendant un miss traverse le middleware sans être mise en cache
  (rien n'est stocké si le callback échoue).

## 5) Queries concernées aujourd'hui

26 Queries implémentent `CacheableQueryInterface`, des fiches comme des listes, toutes avec un TTL de
3600 s :

| Module | Queries | Tags |
|---|---|---|
| Forum | `DisplayCategoryQuery`, `DisplayListCategoryQuery` | `forum` |
| Forum | `DisplayTopicQuery`, `DisplayListTopicQuery`, `DisplayPostQuery`, `DisplayListPostQuery` | `forum-topics` |
| Gallery | `DisplayCategoryQuery`, `DisplayListCategoryQuery` | `gallery` |
| Gallery | `DisplayImageQuery`, `DisplayListImageQuery` | `gallery-images` |
| Guestbook | `DisplaySignatureQuery`, `DisplayListSignatureQuery` | `guestbook-signatures` |
| Jukebox | `DisplayCategoryQuery`, `DisplayListCategoryQuery` | `jukebox` |
| Jukebox | `DisplaySongQuery`, `DisplayListSongQuery` | `jukebox-songs` |
| Jukebox | `DisplayCategorySongsQuery` | `jukebox-songs`, `jukebox` |
| Member | `DisplayMemberQuery` | `community-member-<userAccountId>`, `community-member-forum-posts` |
| Member | `DisplayListMemberQuery` | `community-members`, `community-member-forum-posts` |
| News | `DisplayArticleQuery`, `DisplayListArticleQuery`, `DisplayListCommentQuery` | `news` |
| Partner | `DisplayPartnerQuery`, `DisplayListPartnerQuery` | `partners` |
| Portfolio | `DisplaySiteQuery`, `DisplayListSiteQuery` | `portfolio-sites` |

Les 12 autres implémentent seulement `QueryInterface` : elles passent le middleware sans jamais
toucher Redis. Ce sont toutes celles de Survey, de Contact et de Mailbox, et `DisplayCommentQuery` de
News. Un vote doit se voir aussitôt ; un carnet de contacts ou une boîte de messages n'est lu que par
son membre, qui doit voir aussitôt ce qui arrive.

**La clé** dit tout ce qui change la réponse :

- une fiche porte son identifiant (`gallery-image-item-<imageId>`) ;
- une liste paginée porte un hash SHA-256 de ses paramètres : page, taille, filtres, recherche, tri
  (`gallery-image-list-<sha256>`). `orderBy` y garde l'ordre de la requête : trier par
  publication puis par titre n'est pas trier par titre puis par publication ;
- quand la réponse dépend de **qui lit**, le lecteur en fait partie : News, Partner, et Portfolio pour
  les sites non publiés. L'oublier servirait à un visiteur ce que seul l'administrateur doit voir.

## 6) Invalidation par tags

`QueryCacheInterface::invalidateTags()` → `TagAwareCacheInterface::invalidateTags()` sur le pool
Redis tag-aware.

**Ce n'est pas un listener d'événements**, mais un middleware :
`App\Infrastructure\Symfony\Messenger\CQRS\Middleware\CacheInvalidationMiddleware`, placé sur
`command.bus`. Il purge les tags des événements enregistrés pendant la commande — collectés par
`PublishedDomainEventCollector`, traduits en tags par `DomainEventCacheTags` — **après le
`transactional()` du handler et avant la réponse HTTP**.

Les deux bornes comptent. Invalider avant le commit ferait recacher à un lecteur concurrent l'état
d'**avant** l'écriture. Confier l'invalidation au worker la ferait arriver quelques dizaines de
millisecondes après la réponse, et le client qui relit juste après son écriture ne verrait pas sa
propre modification.

`DomainEventCacheTags` reconnaît le module de l'événement à son marqueur
(`<Module>DomainEventInterface`), et rend ses tags :

| Fait | Tags purgés |
|---|---|
| Forum | `forum`, `forum-topics`, `community-member-forum-posts` |
| Forum, vue d'un sujet (`TopicViewedEvent`) | `forum-topics` |
| Gallery | `gallery`, `gallery-images` |
| Gallery, vue d'une image (`ImageViewedEvent`) | `gallery-images` |
| Guestbook | `guestbook-signatures` |
| Jukebox | `jukebox`, `jukebox-songs` |
| Jukebox, écoute d'un morceau (`SongListenedEvent`) | `jukebox-songs` |
| Member | `community-member-<userAccountId>`, `community-members`, `news`, `forum`, `forum-topics`, `partners` |
| News | `news` |
| Partner | `partners` |
| Portfolio | `portfolio-sites` |
| Contact, ContactForm, Mailbox, Survey | aucun |

La règle à retenir pour la suite : **une Query ne devient `CacheableQueryInterface` qu'avec son
invalidation.** Les deux ensemble, ou aucun des deux.

### À traiter plus tard : Redis injoignable pendant la purge

Décidé le 2026-10-24, pas encore fait. La purge appelle Redis **après** le commit, dans la requête
d'écriture, sans tolérance déclarée. Ce qui se passe si Redis ne répond pas n'a pas été vérifié :
on peut craindre une réponse 500 pour une écriture pourtant committée — un client qui la rejoue
la ferait deux fois — et un cache périmé jusqu'à son TTL.

Le chantier : mesurer d'abord (Redis arrêté, une commande qui invalide), puis **déclarer** la
tolérance au lieu de l'espérer — journaliser et répondre normalement, avec un TTL qui borne la
péremption, ou une autre issue si la mesure le justifie. Même sujet côté `service_shop`, où la purge
touche aussi Varnish.

## 7) Diagnostic

```bash
php bin/console debug:messenger query.bus   # vérifie que QueryCacheMiddleware est bien sur query.bus
php bin/console cache:pool:list              # liste les pools, dont cache.tag
php bin/console cache:pool:clear cache.tag   # purge tout le cache de queries
```

En tests (`when@test`), `cache.tag` utilise `cache.adapter.array` : pas de dépendance Redis, cache
non partagé entre process, réinitialisé à chaque exécution.
