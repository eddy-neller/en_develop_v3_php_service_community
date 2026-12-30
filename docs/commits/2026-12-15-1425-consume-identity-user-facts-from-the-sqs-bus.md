# Écouter les comptes créés ailleurs

> `4eb487e` · *Consume identity user facts from the SQS bus*
> mardi 15 décembre 2026, 14:25 · 27 fichiers, +1925 −8

## En bref

Ce service a besoin de savoir qui sont ses membres, mais les comptes vivent dans `service_identity`. Il ne l'appelle pas et ne lit pas
sa base : il **écoute** ce que l'autre annonce, dans une file à lui.

```text
service_identity → SNS ─┬→ file du shop
                        └→ community-user-events → ce worker → message → (commit suivant) membre
```

Ce mécanisme a été construit pas à pas dans `service_shop` entre octobre et décembre, une panne après l'autre. Il arrive ici
**complet, avec toutes ses leçons**. Ce commit pose le transport ; les membres viennent dans `b4527b5`.

## Fichier par fichier

### Les messages (`Event/Integration/Identity/Message/`) *(nouveaux)*

Une classe par type d'annonce. La nouveauté par rapport au shop : le **pseudo**. Il est facultatif à la création et obligatoire au
renommage. Facultatif, parce que l'émetteur ne le publie pas encore : ce service peut ainsi être livré **avant** lui, sans rien
casser.

### `UserIntegrationEventSerializer.php` *(nouveau)*

| Reçu | Résultat |
|---|---|
| type et version connus | le message |
| type ou version inconnus | noté, accepté |
| texte invalide | gardé en entier dans la file d'échec |

Aucun des trois n'arrête le worker. La version est regardée avant le type, pour ne jamais lire un format qu'on ne connaît pas.

### `Fallback/` *(nouveau)*

Les deux derniers cas. Le refus d'un texte invalide le **relit d'abord** : si c'est notre lecture qui était fausse, il suffit de la
corriger et de rejouer.

### `BusOutageTolerantTransport`, `BoundedSqsTransportFactory` *(nouveaux)*

Bus en panne : le worker attend, de 1 à 30 secondes, au lieu de mourir. Bus muet : chaque demande est limitée à 30 secondes.

### `messenger.yaml`

La file d'échec est locale. Renvoyer un message raté dans SQS le ferait relire en boucle.

### `docker-compose.override.yaml`, `Makefile`

Seul `worker` rejoint le réseau du bus. `make network` crée ce réseau même si la brique du bus est éteinte : le service démarre
toujours seul.

### `.env.test`

File en mémoire : aucun test n'a besoin du bus.

## Ce qui manquait encore

Le transport reçoit ici les messages **par paquets de neuf**. Deux jours plus tard, une rafale en fera perdre : c'est `c670e40`.

J'ai lu les nouvelles classes et la configuration ; les tests, repris du shop, n'ont été que parcourus.

---

[← précédent](2026-12-14-1418-add-the-portfolio-module-skip-ci.md) · [index](README.md) · [suivant →](2026-12-15-1425-add-the-member-context-provisioned-by-identity-facts-skip-ci.md)
