# Filtrer les demandes sur plusieurs états

> `08f468c` · *Filter contact requests on several states*
> mardi 22 décembre 2026, 10:23 · 13 fichiers, +146 −56 · sur `main`

## En bref

Le site demande « en attente **ou** ignorées » : `state[]=asked&state[]=ignored`. L'API ne lisait qu'une valeur simple, jetait la
liste sans rien dire et rendait tout.

Elle accepte maintenant une valeur ou une liste. Un état inconnu est refusé.

---

[← précédent](2026-12-22-0938-seed-a-busy-demo-mailbox-as-en-develop-v2-did.md) · [index](README.md) · [suivant →](2026-12-22-1035-share-the-reading-of-a-list-query-parameter.md)
