# Deux limites de contacts au lieu d'une

> `cdf9b99` · *Limit contacts to 200 and unanswered requests to 50*
> dimanche 27 décembre 2026, 14:08 · 16 fichiers, +167 −103

## En bref

Une seule limite de 50 comptait tout ensemble : contacts, demandes envoyées **et demandes reçues**. Il suffisait que cinquante personnes
vous écrivent pour que vous ne puissiez plus rien demander à personne.

| | Avant | Après |
|---|---|---|
| contacts acceptés | 50, tout compris | **200** |
| demandes envoyées, pas acceptées | dans les 50 | **50** |
| demandes reçues | dans les 50 | sans limite : on ne les choisit pas |

## Fichier par fichier

### `Contact.php`

Deux constantes remplacent une. Le point le plus fin concerne les demandes **ignorées** : elles comptent toujours dans les 50. Pourquoi ?
Parce que leur auteur les croit en attente. Si elles cessaient de compter, il verrait une place se libérer, et comprendrait qu'il a été
ignoré.

Pour retrouver une place, il retire une demande. Le message d'erreur le dit.

La limite de 200 est vérifiée deux fois : à l'envoi pour l'auteur, puis à l'acceptation pour **les deux** membres. Entre les deux,
chacun a pu en accepter d'autres.

### `RequestContactCommandHandler.php`

Il compte les deux nombres après avoir verrouillé les membres.

### `DoctrineContactRepository.php`

Les contacts se comptent dans les deux sens, les demandes seulement du côté de l'auteur. Une fonction commune aux deux comptages est
supprimée : elle cachait justement cette différence.

### `translations/exceptions.fr.yaml`

Le nouveau message, en français. La clé contient `%limit%`, donc le nombre peut changer sans toucher à la traduction.

### Les données de démonstration

Elles respectent les deux nouvelles limites.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| 200 contacts, 50 en attente, **50 ignorées** | trois refus, le bon message |
| `testReceivedRequestsDoNotCountInTheLimit` | le défaut de départ est corrigé |
| juste en dessous des deux limites | la demande passe |
| comptage sur la vraie base | en attente et ignorées, envoyées seulement |

## Une conséquence

Un carnet de 200 contacts ne tient plus sur une page. L'écran qui lisait tout le carnet pour savoir si l'on connaît quelqu'un ne suffit
plus : `199c38f` ajoute une adresse pour cela.

---

[← précédent](2026-12-27-1351-document-the-locks-this-service-really-takes.md) · [index](README.md) · [suivant →](2026-12-27-1411-uncount-the-authors-of-a-deleted-topic-in-a-fixed-order.md)
