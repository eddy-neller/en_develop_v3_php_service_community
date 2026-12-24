# Événements d'intégration : ce que ce service reçoit de `service_identity`

> **En bref.** Quand un compte naît, change de pseudo ou disparaît chez `service_identity`, celui-ci
> publie un fait sur un topic SNS. Ce service en reçoit une copie dans **sa** file SQS,
> `community-user-events`, et la traduit en un `Member` : un membre par compte, qui garde le pseudo
> le plus récent, et devient une pierre tombale quand le compte est supprimé ; les partenaires que ce
> compte avait proposés restent, sans propriétaire. Aucun appel HTTP entre les deux services, aucune
> base partagée : seulement ce contrat JSON.
>
> Repris de service_shop, qui consomme le même topic pour ses clients et a payé chacun des pièges
> décrits ici : [`../../service_shop/docs/integration_events.md`](../../service_shop/docs/integration_events.md).
> Sources : [`src/Infrastructure/Symfony/Messenger/Event/Integration/`](../src/Infrastructure/Symfony/Messenger/Event/Integration/).

## Le contrat, version 1

```json
{ "id": "<eventId>", "type": "identity.user.registered", "version": 1,
  "occurredAt": "2026-12-15T09:00:00+00:00",
  "data": { "userAccountId": "<uuid>", "username": "venom" } }
```

| Type | `data.username` | Réaction ici |
|---|---|---|
| `identity.user.registered` | facultatif | provisionner le membre |
| `identity.user.created_by_admin` | facultatif | la même |
| `identity.user.renamed` | **obligatoire** | changer le pseudo, si le fait est plus récent |
| `identity.user.deleted` | — | pierre tombale, auteur effacé de ses contenus, demandes de contact supprimées, messagerie vidée |

`id` est frappé par l'émetteur et reste identique à chaque redélivrance : c'est la clé de
déduplication de l'inbox (`processed_event`, `event_id` jusqu'à 64 caractères — le contrat
n'en fixe pas le format).

### Le pseudo

C'est la seule donnée de profil du contrat, et elle y est **par décision** (2026-12-14) : News et
Forum devront afficher un auteur, et ce service ne peut ni appeler identity ni lire sa base. Un
pseudo est public par nature — c'est le nom sous lequel un membre signe ce qu'il écrit.

Il est **facultatif sur les créations** : c'est ce qui a permis à ce service de se livrer **avant**
l'émetteur. Une création sans pseudo provisionne un membre sans pseudo, qu'un renommage ou une
création plus récente complétera.

### À traiter plus tard : l'avatar et les rôles de l'auteur d'un commentaire

**Décidé le 2026-12-19, pas encore fait.** Sous un commentaire d'actualité, l'API en_develop_v2
montrait l'avatar et les rôles de son auteur. `/api/community/news/comments` ne montre que ce que ce
service sait : pseudo, citation, signature, userbar (`CommentResource`). L'avatar vit chez
`service_identity` (`/uploads/images/user`), et les rôles ne voyagent que dans le jeton de celui qui
appelle, jamais sur le bus.

**La cible** : les faire voyager comme le pseudo. Un ajout au contrat, donc sans changer `version`,
le consommateur livré d'abord (`back_php/AGENTS.md`, règle 1) :

| Rive | Travail |
|---|---|
| ce service | `avatarName` et `roles` facultatifs dans `data`, copiés dans `Member` au fait le plus récent, comme le pseudo ; `NewsAuthor` les rend, le presenter construit l'URL de l'avatar sur la base publique d'identity |
| identity | publier les deux sur les créations et les renommages, et un fait de plus quand l'avatar ou les rôles changent |

**Par où commencer** : la rive consommatrice, tolérante à leur absence, puis l'émetteur. **Quand ça
devient nécessaire** : à la bascule du front sur ce service, si l'affichage des commentaires doit
rester celui d'avant ; le Forum en aura le même besoin.

**Piège à éviter** : lire l'avatar chez identity à l'affichage. Ce serait un appel synchrone entre
services, que la consigne d'autonomie exclut (`back_php/AGENTS.md`, règle 4).

## Ce que ce service garantit à l'émetteur

| L'émetteur fait… | Ce service… | Testé par |
|---|---|---|
| ajoute un champ au contrat | **l'ignore** et traite l'événement | `testItIgnoresFieldsItDoesNotKnow` |
| omet `username` sur une création | provisionne sans pseudo | `testACreationWithoutUsernameStaysReadable` |
| publie un type de plus | journalise un `warning` et **acquitte** | `testItTurnsAnUnknownTypeIntoAnAcknowledgedMessage` |
| passe en `version: 2` | journalise et **acquitte**, sans rien deviner | `testItTurnsALaterContractVersionIntoAnAcknowledgedMessage` |

> **Ce que rien ne vérifie.** L'émetteur décrit le même contrat dans son `UserIntegrationEventTest`.
> Aucun test ne compare les deux rives : seule la vérification de bout en bout attrape une rupture.
> Ce service est le **deuxième consommateur** du topic, le seuil auquel `back_php/ARCHITECTURE.md`
> jugeait le test *consumer-driven* nécessaire.

## Le chemin d'un message

```text
service_identity ──publie──▶ SNS identity-user-events ──▶ SQS community-user-events
                                                          (RawMessageDelivery : corps tel quel)
      │
      ▼  worker : messenger:consume user_events
UserIntegrationEventSerializer      contrat JSON ──▶ message + BusNameStamp('event.bus')
      │
      ▼  event.bus
…On…Handler                         once( dispatch ) : déjà traité ? ──▶ dispatch ──▶ marquer
      │
      ▼  command.bus
Provision / Rename / DeleteMember   transactional : membre + Domain Events (outbox)
Forget…Owner / Forget…Author        transactional : contenus du compte + Domain Events (outbox)
DeleteMemberContacts                transactional : demandes du compte + Domain Events (outbox)
ForgetMailboxMember                 transactional : boîte du compte, auteur effacé + Domain Events (outbox)
```

`identity.user.deleted` a **un handler par module qui garde un `userAccountId`** :
`DeleteMemberOnUserDeletedHandler`, `ForgetPartnerOwnerOnUserDeletedHandler`,
`ForgetGalleryImageOwnerOnUserDeletedHandler`, `ForgetJukeboxSongOwnerOnUserDeletedHandler`,
`ForgetNewsArticleAuthorOnUserDeletedHandler`, `ForgetNewsCommentAuthorOnUserDeletedHandler`,
`ForgetForumAuthorOnUserDeletedHandler` (sujets, messages et nombre de messages du membre, en une
seule commande : ils vivent dans les mêmes tables du forum),
`DeleteContactsOnUserDeletedHandler` (ses demandes et ses contacts **disparaissent**, des deux côtés :
un contact n'a pas de sens sans ses deux membres, quand un message reste lisible sans auteur) et
`ForgetMailboxMemberOnUserDeletedHandler` (sa boîte est vidée ; ses messages restent chez leurs
destinataires, sans auteur, et un message que plus personne ne peut lire est supprimé).
L'inbox retient le couple (événement, handler) : si l'un échoue, Messenger rejoue le message, et ceux
qui avaient réussi s'abstiennent. Un module qui garde un `userAccountId` ajoute le sien, sans toucher
aux autres.

Le handler **traduit, il ne décide pas** : pas de lecture, pas de transaction. Le cas d'usage ouvre
la sienne ; l'inbox est marquée **après**, hors d'elle. Une panne entre les deux fait rejouer la
commande, que sa convergence rend inoffensive.

## L'ordre n'est pas garanti, le résultat si

SQS livre au-moins-une-fois et sans ordre. Les règles de `Member` rendent le résultat indépendant de
l'ordre d'arrivée :

- **Le pseudo le plus récent gagne**, d'après `occurredAt` chez l'émetteur, mémorisé dans
  `username_as_of`. Un fait plus ancien est ignoré. Le contrat date à la seconde : deux renommages de
  la même seconde se départagent par l'arrivée.
- **Un renommage reçu avant la création** provisionne le membre : le compte existe forcément, puisqu'il
  a été renommé. La création, plus ancienne, ne touchera pas au pseudo.
- **La suppression est définitive.** Reçue avant la création, elle crée directement la pierre tombale
  (`Member::tombstone()`). Aucun fait ultérieur ne la ressuscite, et le pseudo est effacé.

### Limite connue : un jeton survit à son compte

Un access token reste valide jusqu'à son `exp`, donc jusqu'à 15 minutes après la suppression du
compte. Un partenaire proposé dans cet intervalle, **après** le passage de `ForgetPartnerOwner`, garde
un propriétaire qui n'existe plus. Il ne reste qu'un identifiant opaque, sans donnée personnelle, sur
un partenaire qu'un administrateur doit encore publier.

### Le piège du fuseau, payé à la vérification

`username_as_of` est une colonne sans fuseau, et PHP tourne en `Europe/Paris` dans l'image. Écrit
en UTC puis relu par Doctrine dans le fuseau par défaut, l'instant revenait **décalé d'une heure** :
un renommage de 10:30 passait pour plus récent que celui de 11:00 déjà appliqué, et l'écrasait. Les
tests unitaires ne pouvaient pas le voir, et le test du dépôt non plus, qui écrivait et relisait
dans le même fuseau. `MemberMapper` écrit et relit désormais cette colonne en UTC ;
`DoctrineMemberRepositoryTest::testUsernameAsOfSurvivesTheRoundTripAsTheSameInstant` passe au rouge
si on retire la conversion.

## Trois issues au décodage, et aucune ne perd le message

| Entrée | Issue | Trace |
|---|---|---|
| Type connu, version 1 | message d'intégration, handler dédié | logs du worker |
| Type inconnu, ou version > 1 | `UnsupportedIntegrationEvent` → **journalisé puis acquitté** | `warning` applicatif |
| JSON invalide, champ manquant ou mal typé | `UndecodableIntegrationEvent` → **rejeté sans retry, conservé** dans `failed_user_events` | `critical` « Removing from transport », corps complet dans la file d'échec |

Un échec **de handler** — Postgres indisponible, pseudo refusé par `MemberUsername` — suit le chemin
normal : retry différé de 10 s à 5 min, puis `failed_user_events`.

## Pièges hérités du shop

- **Jamais `DomainEventInterface` sur un message d'intégration, jamais `sign: true` sur leurs
  handlers.** `LogDomainEventHandler` déclare `sign: true` ; l'émetteur n'a pas notre `APP_SECRET`,
  chaque message serait refusé à la lecture, donc supprimé de la file.
- **Le sérialiseur s'injecte par `SerializerInterface`**, jamais par sa classe : `sign: true` le fait
  décorer par `SigningSerializer`, et le typer par sa classe casse la construction du handler **à
  l'exécution** (`IntegrationHandlersWiringTest`).
- **Un corps invalide ne doit jamais faire lever le sérialiseur** : `AmazonSqsReceiver` supprimerait
  le message, et le worker mourrait.
- **Un bus injoignable fait attendre le consommateur** (`BusOutageTolerantTransport`, 1 s doublé
  jusqu'à 30 s), et chaque requête SQS est bornée à 30 s (`BoundedSqsTransportFactory`), pour qu'une
  coupure sans réponse devienne une panne visible.

## Exploitation

```bash
make consume-user-events                                         # dépiler à la main, depuis `worker`
docker compose exec worker bin/console messenger:stats           # depuis `worker` : `app` ne joint pas SQS
docker compose exec app bin/console messenger:failed:show --transport=failed_user_events -vv
docker compose exec app bin/console messenger:failed:retry --transport=failed_user_events
```

Après une modification de `docker/app/supervisor/`, **reconstruire l'image** (`docker compose build
app`) : la configuration de Supervisor y est copiée, pas montée. Le programme
`messenger-consume-user-events` n'apparaît pas dans `supervisorctl status` sans cela.

## Vérification de bout en bout

Les deux stacks démarrées (`aws_local`, puis ce service). Publier sur le topic, comme le ferait
identity :

```bash
pub() {  # pub <eventId> <type> <occurredAt> <data-json>
  docker exec en_develop_v3_php_aws_local_localstack awslocal sns publish \
    --topic-arn arn:aws:sns:eu-west-3:000000000000:identity-user-events \
    --message "{\"id\":\"$1\",\"type\":\"$2\",\"version\":1,\"occurredAt\":\"$3\",\"data\":$4}"
}
A1=aaaaaaaa-0000-4000-8000-000000000001   # puis A2, A3, A4 sur le même modèle
pub "$(cat /proc/sys/kernel/random/uuid | tr -d -)" identity.user.registered 2026-12-15T09:00:00+00:00 "{\"userAccountId\":\"$A1\",\"username\":\"venom\"}"
docker compose exec database psql -U app -d app \
  -c "SELECT user_account_id, username, username_as_of, status FROM member"
```

Joué le 2026-12-15, après la correction du fuseau :

| Compte | Faits publiés, dans cet ordre | Résultat |
|---|---|---|
| A1 | création `venom` (09:00), **la même redélivrée**, renommage `neller` (11:00), renommage `stale` (10:30) | `neller`, 11:00 |
| A2 | suppression, puis création `ghost` (08:00) | pierre tombale, sans pseudo |
| A3 | renommage `eddy` (10:00), puis création `old` (09:00) | `eddy`, 10:00 |
| A4 | création sans `username` | actif, sans pseudo |

Et, dans le même passage : huit lignes d'inbox pour neuf faits traités (la redélivrance n'a rien
déclenché), un `identity.user.suspended` acquitté avec un `warning`, un corps `{"id": "casse`
conservé dans `failed_user_events`, et le même PID de consommateur d'un bout à l'autre. Le shop, qui
reçoit les mêmes faits, a provisionné ses clients en ignorant `username`, et acquitte
`identity.user.renamed` comme un type qu'il ne connaît pas.
