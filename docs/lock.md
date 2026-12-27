# Verrous

> Ce qui empêche deux écritures simultanées de se marcher dessus dans ce service. La règle d'écriture
> d'un cas d'usage (quoi mettre dans la transaction) est dans
> [`src/Application/AGENTS.md`](../src/Application/AGENTS.md), « Transactions ».
>
> **Sources** : les repositories de
> [`src/Infrastructure/Persistence/Doctrine/`](../src/Infrastructure/Persistence/Doctrine/) et
> [`config/packages/lock.yaml`](../config/packages/lock.yaml).

## L'idée, en clair

Deux requêtes arrivent au même instant, lisent toutes les deux « il reste une place », et la prennent
toutes les deux. Une transaction seule ne l'empêche pas : elle ne fait pas attendre l'autre lecture.
Il faut un **verrou** : la première requête le prend, la seconde attend, puis relit un état à jour.

**Tous les verrous de ce service sont pris dans PostgreSQL et durent jusqu'à la fin de la
transaction.** PostgreSQL les relâche lui-même, au commit comme au rollback. Il y en a deux sortes :

| | Verrou de ligne | Verrou consultatif |
|---|---|---|
| Ce qu'on verrouille | une ligne qui existe déjà | un **nom** choisi par nous, sans lien avec une ligne |
| SQL | `SELECT … FOR UPDATE` | `SELECT pg_advisory_xact_lock(hashtext('…'))` |
| Quand | on modifie cette ligne, ou un compteur qui en dépend | la ligne n'existe pas encore, ou la règle porte sur un ensemble |
| Exemple | déplacer un morceau du jukebox | demander un contact, remanier un arbre de catégories |

Comme l'état est dans la base et non dans un conteneur, ils tiennent quel que soit le nombre de
répliques de `app` et de `worker`.

## Les verrous consultatifs

Un nom, haché par `hashtext()`. Qui demande un nom déjà pris attend ; qui ne le demande pas n'attend
jamais : **le verrou ne protège que contre les écritures qui le prennent aussi**. Les lectures ne
sont pas ralenties.

| Module | Méthode | Nom du verrou | Cas d'usage | Ce qu'il protège |
|---|---|---|---|---|
| Contact | `lockMembers()` | `community-contact-<membre>`, un par membre | `RequestContact`, `AnswerContact` | une seule demande par paire de membres, et les limites de 200 contacts acceptés et de 50 demandes envoyées |
| Mailbox | `lockMailboxes()` | `community-mailbox-<membre>`, un par destinataire | `SendMessage` | les plafonds d'une boîte : 80 non lus, 2 000 messages |
| Gallery | `lockTree()` | `gallery_category_tree` | `CreateCategory`, `UpdateCategory`, `DeleteCategory` | l'arbre des catégories |
| Jukebox | `lockTree()` | `jukebox_category_tree` | les mêmes | l'arbre des catégories |
| Forum | `lockLayout()` | `forum_category_layout` | les mêmes | les parents, et les rangs sans trou |

**Le verrou se prend avant la lecture qui décide**, jamais après : compter les contacts puis
verrouiller, c'est décider sur un nombre qui a pu changer.

## Les verrous de ligne

| Module | Où | Ce qu'il protège |
|---|---|---|
| Contact | `findByIdForUpdate()` | deux réponses à la même demande se suivent |
| Mailbox | `findByIdForUpdate()`, `findByIdsForUpdate()` | deux changements d'état d'une copie se suivent |
| Forum | `findByIdForUpdate()`, `findByIdsForUpdate()`, `findByAuthorForUpdate()` | un sujet n'est pas fermé pendant qu'on y répond, ni déplacé pendant qu'une autre écriture le sauvegarde |
| Forum | `ForumCounters::lockTopic()`, `lockCategories()` | les compteurs et le dernier message |
| Gallery, Jukebox | `lockCategoryOf()` | les compteurs `image_count` et `song_count` |
| News | `DoctrineCommentRepository::delete()` | un commentaire supprimé deux fois n'est décompté qu'une |
| Survey | `lockVoteCount()` | les réponses d'un sondage ne changent plus dès qu'il a un vote |

`lockCategoryOf()` verrouille **le morceau ou l'image**, et rend sa catégorie. Sans elle, deux
déplacements simultanés du même morceau partiraient tous deux de la catégorie lue au départ, qui
perdrait deux morceaux au lieu d'un.

Un `UPDATE` verrouille aussi sa ligne jusqu'au commit. C'est pourquoi un simple incrément
(`SET listen_count = listen_count + 1`) n'a besoin d'aucun verrou explicite.

## Toujours dans le même ordre

Une transaction qui prend **plusieurs** verrous peut en croiser une autre :

```text
Rock → Jazz : tient Rock, attend Jazz
Jazz → Rock : tient Jazz, attend Rock      → interblocage
```

PostgreSQL le détecte (au bout d'une seconde par défaut) et **fait échouer l'une des deux**
transactions. Aucune donnée n'est faussée, mais un utilisateur reçoit une erreur. Le remède : prendre
les verrous dans un ordre fixe. Les endroits qui le font :

| Où | Ordre |
|---|---|
| `lockMembers()`, `lockMailboxes()` | par identifiant de membre croissant |
| `findByIdsForUpdate()` (Mailbox, Forum), `findByAuthorForUpdate()` (Forum) | par identifiant croissant, de copie ou de sujet |
| déplacement d'un morceau ou d'une image | les deux compteurs, par identifiant de catégorie croissant |
| `ForumCounters` | le sujet, puis ses catégories, puis ses auteurs, chacun par identifiant croissant |
| `AnswerContact` | la demande (`findByIdForUpdate()`), puis les deux membres |

## Pourquoi pas Symfony Lock

Le composant est installé et configuré, mais **aucun code du service ne s'en sert**. Pour protéger
une écriture en base, il convient moins bien :

- **il se relâche à la main.** Relâché avant le commit, il laisse entrer une seconde requête qui ne
  voit pas encore l'écriture de la première : le doublon revient, sans erreur ;
- **il a une durée de vie.** S'il expire avant le commit, il ne protège plus rien ;
- **il ajoute une dépendance.** Redis arrêté, l'écriture échouerait alors que PostgreSQL répond.

Il redevient le bon choix quand ce qu'on protège **n'est pas une transaction** : une tâche planifiée
qui ne doit tourner qu'une fois, un appel à un service externe. La purge de l'inbox, pas encore faite,
en est un candidat ([`domain_events.md`](domain_events.md)).

### Ce que règle `LOCK_DSN`

```yaml
# config/packages/lock.yaml
framework:
    lock: '%env(LOCK_DSN)%'     # .env.dist : LOCK_DSN="${REDIS_URL}/1"

when@test:
    framework:
        lock: 'flock'
```

Son seul consommateur est le `DeduplicateMiddleware` de Messenger, présent par défaut sur les bus. Il
ne verrouille que les messages porteurs d'un `DeduplicateStamp`, et aucun n'en porte.

- **Redis, jamais `flock`, hors des tests.** `flock` pose un fichier dans le `/tmp` **du conteneur** :
  deux conteneurs obtiennent le même verrou, sans erreur. Mesuré sur `service_identity` le
  2026-09-14 ; la mesure et le script qui la rejoue sont dans son `docs/lock.md`.
- **La base 1**, parce que le cache occupe la base 0 : le vider n'emporte pas un verrou en cours.
- **`flock` en test**, parce que la CI ne démarre pas Redis et que tout y tourne dans un seul
  processus.

## Ce qui le vérifie

`make unit-suite s=infra.persist` :

- `DoctrineCategoryRepositoryTest` (Gallery, Jukebox, Forum), `DoctrineContactRepositoryTest` et
  `DoctrineMailboxRepositoryTest` : le verrou est tenu jusqu'à la fin de la transaction ;
- `DoctrineSongRepositoryTest` et `DoctrineImageRepositoryTest` : les compteurs se corrigent dans le
  même ordre dans les deux sens (`testTheCountersAreCorrectedInTheSameOrderBothWays`) ;
- `DoctrineTopicRepositoryTest` (Forum) : un lot de sujets se verrouille, et les auteurs d'un sujet
  supprimé se décomptent, par identifiant croissant.

**Aucun test ne fait tourner deux transactions en parallèle** : ils prouvent que le verrou est pris,
et dans quel ordre, pas l'attente elle-même.

## Points de vigilance lors d'une modification

- **Un verrou pris hors transaction ne sert à rien** : il se relâche aussitôt. Toujours dans le
  callback de `TransactionalInterface`, ou dans la transaction du repository.
- **Pas d'appel lent sous verrou** (HTTP, S3) : tous ceux qui attendent ce verrou attendent aussi
  l'appel.
- **Un nouveau verrou consultatif porte un nom propre à son module**, sans quoi deux modules sans
  rapport s'attendraient.
- **Plusieurs verrous dans une transaction : fixer leur ordre**, et compléter le tableau ci-dessus.

## Diagnostic

Les verrous tenus ou attendus, et qui bloque qui, depuis `psql` sur la base du service :

```sql
SELECT pid, state, wait_event_type, pg_blocking_pids(pid) AS bloque_par, left(query, 80) AS requete
FROM pg_stat_activity
WHERE datname = current_database() AND pid <> pg_backend_pid();
```
