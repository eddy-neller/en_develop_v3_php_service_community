# Vérifier, agir, noter : écrit une seule fois

> `cd67068` · *Add once() to the inbox and use it in the bus handlers*
> jeudi 17 décembre 2026, 15:03 · 12 fichiers, +188 −128

## En bref

Chaque réaction répétait *déjà fait ? → agir → noter*. Inverser les deux dernières étapes aurait perdu des annonces sans erreur. La
méthode `once()` porte maintenant cet ordre, comme dans le shop une minute plus tôt (`a3f3ed9`).

```php
$this->ledger->once($event->eventId, self::class, fn () => $this->commandBus->dispatch(
    new DeleteMemberCommand($event->userAccountId),
));
```

## Fichier par fichier

### `DoctrineProcessedEventLedger.php`

`once()` : si c'est déjà noté, on s'arrête ; sinon on agit, puis on note. Une erreur pendant l'action remonte, et rien n'est noté : le
message sera rejoué.

### `ProvisionMemberOnUserCreatedHandler.php` : une explication fausse, corrigée

C'est la partie la plus instructive. Un commentaire interdisait d'ouvrir une transaction autour de la commande, « parce que
l'atomicité serait perdue ». C'est vrai avec MongoDB, d'où il avait été recopié. **Avec PostgreSQL, c'est faux** : la transaction
intérieure devient un simple point de reprise, et tout reste atomique.

La règle est pourtant bonne, pour une autre raison :

```text
transaction extérieure ouverte
   commande → « enregistré » (en fait, seulement un point de reprise)
            → cache vidé, fichier supprimé      ← trop tôt
transaction extérieure annulée                  ← trop tard pour les rattraper
```

Une bonne règle avec une mauvaise raison finit par être retirée par quelqu'un qui vérifie la raison.

### `ProcessedEventLedgerInterface.php`

Une seule question guide le choix : la réaction tient-elle la transaction de son effet ? Non → `once()`. Oui → les deux méthodes
séparées.

### Les trois réactions

Elles perdent quatre lignes chacune. Leur comportement est le même.

## Les tests

La vérification de l'ordre quitte les trois tests de réactions, où elle utilisait des objets simulés, pour un seul test sur la vraie
table.

| Test | Ce qu'il prouve |
|---|---|
| `testOnceMarksTheEventAfterTheEffect` | pendant l'action, rien n'est noté |
| `testOnceRunsTheEffectOncePerHandler` | deux réactions à la même annonce restent indépendantes |
| `testOnceMarksNothingWhenTheEffectFails` | l'erreur remonte intacte |

---

[← précédent](2026-12-17-1400-measure-coverage-with-pcov-instead-of-xdebug.md) · [index](README.md) · [suivant →](2026-12-17-1643-add-the-partner-domain.md)
