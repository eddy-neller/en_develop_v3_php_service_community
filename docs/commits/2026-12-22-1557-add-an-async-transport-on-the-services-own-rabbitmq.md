# Une file de travail prête, même vide

> `9e7c43c` · *Add an async transport on the service's own RabbitMQ*
> mardi 22 décembre 2026, 15:57 · 20 fichiers, +776 −30

## En bref

Chaque service de la pile possède une file pour les traitements longs, sur son propre RabbitMQ. Celui-ci n'en avait pas. **Rien n'y est
encore envoyé** : c'est une décision assumée, pour que les services se ressemblent et que la file soit prête le jour venu.

Installer un outil inutilisé a un coût. Il ne doit donc surtout pas créer une nouvelle panne : c'est le vrai sujet de ce commit.

```text
RabbitMQ arrêté
Sans protection   le worker meurt → relancé → meurt … → abandonné au bout de 4 minutes environ
Avec              le worker attend 1, 2, 4 … 30 s, et reprend seul
```

## Fichier par fichier

### `BrokerOutageTolerantTransport.php` *(nouveau)*

Il enveloppe la file et transforme « serveur injoignable » en « aucun message pour l'instant ». Il est copié de `service_identity`, car
les services ne partagent aucun code.

**Un piège y est expliqué.** Demander un message à la bibliothèque ne fait rien tout de suite : la vraie lecture a lieu quand on
parcourt le résultat. Un `try/catch` autour de l'appel n'attraperait donc rien. D'où `iterator_to_array()`, qui force la lecture à cet
endroit.

**Seule une connexion impossible fait attendre.** Une file absente ou un message illisible ne se réparent pas avec le temps ; le worker
doit s'arrêter, et cela doit se voir.

### `messenger.yaml`

La file `async`, sa file d'échec en base, et un bus à part. Six essais, de 30 secondes à 15 minutes.

### `docker-compose.yaml`, `docker/rabbitmq/` *(nouveau)*

Le serveur et son espace propre. Aucun mot de passe dans son fichier de configuration : un commentaire dit pourquoi, car l'erreur avait
été faite ailleurs.

### `messenger-worker.conf`

Un processus de plus dans le worker. Il finit son message en cours avant de s'arrêter.

### `docker/app/Dockerfile`

L'extension PHP nécessaire.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| attentes | 1, 2, 4, 8, 16, 30, 30 secondes |
| autres erreurs | elles remontent, sans attendre |
| toutes les capacités gardées | en oublier une la désactiverait sans erreur |
| test de câblage | la protection est **vraiment** branchée ; les autres la construisent à la main |

## Une limite connue

RabbitMQ signale un mauvais mot de passe comme une connexion impossible. Le worker attend alors au lieu de s'arrêter. Chaque essai laisse
un avertissement dans les journaux.

---

[← précédent](2026-12-22-1538-add-the-blank-line-rector-expects-in-a-translations-test.md) · [index](README.md) · [suivant →](2026-12-22-1606-move-the-contact-form-from-identity-to-community.md)
