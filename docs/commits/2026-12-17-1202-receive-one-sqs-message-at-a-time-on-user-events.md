# Un message à la fois, pour ne plus en perdre

> `c670e40` · *Receive one SQS message at a time on user_events*
> jeudi 17 décembre 2026, 12:02 · 4 fichiers, +96 −1

## En bref

Même défaut, même correctif que dans le shop (`8f7e6e2`), une minute plus tard. Le contrôle d'autonomie avait envoyé trente annonces ;
**douze ont disparu**, sans une ligne de journal.

```text
neuf messages reçus d'avance → un traité → remise à zéro du worker
→ les huit autres rendus à la file → reçus de nouveau → …
→ plus de cinq réceptions → SQS les écarte
```

Ici, la conséquence aurait été concrète : un compte créé sans membre, ou un compte supprimé dont le pseudo reste affiché.

## Fichier par fichier

### `config/packages/messenger.yaml`

```yaml
options:
  buffer_size: 1
```

Un seul message reçu à la fois : la remise à zéro n'a plus rien à rendre.

Le coût est d'une demande réseau par message. Pour des créations de compte, il est négligeable. Augmenter le nombre de réceptions
autorisées n'aurait fait que repousser le problème à une rafale plus grosse.

### `UserEventsTransportBufferTest.php` *(nouveau)*

En test, la file est en mémoire et ignore ce réglage : un test ordinaire ne verrait pas qu'il a disparu. Celui-ci lit donc le fichier
de configuration, construit le vrai transport et vérifie qu'une remise à zéro ne rend **aucun** message.

### `AGENTS.md`, `docs/config/packages/messenger.md`

Le réglage est ajouté à la liste de ce qu'il ne faut pas retirer, avec l'explication complète.

## Mesuré

Après le correctif : trente annonces sur trente, file de rebut vide.

## À retenir

Tout service futur qui écoutera le bus devra reprendre ce réglage. La valeur par défaut de la bibliothèque est neuf.

---

[← précédent](2026-12-16-1807-record-that-the-member-module-is-done.md) · [index](README.md) · [suivant →](2026-12-17-1400-measure-coverage-with-pcov-instead-of-xdebug.md)
