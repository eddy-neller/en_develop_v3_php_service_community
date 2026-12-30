# Supprimer deux sujets à la fois sans blocage

> `f08b137` · *Uncount the authors of a deleted topic in a fixed order*
> dimanche 27 décembre 2026, 14:11 · 4 fichiers, +36 −5

## En bref

Supprimer un sujet du forum retire ses messages, donc diminue le compteur de **chacun de ses auteurs**. Deux sujets supprimés en même
temps peuvent avoir des auteurs en commun :

```text
Suppression 1   corrige Ana … attend Bob
Suppression 2   corrige Bob … attend Ana   → PostgreSQL en annule une
```

C'est le même défaut que `4dbe213`, une demi-heure plus tôt, dans un endroit où il était mieux caché : ici, personne n'avait choisi
l'ordre.

## Fichier par fichier

### `DoctrineTopicRepository.php`

```sql
… GROUP BY author_id ORDER BY author_id
```

Deux mots suffisent. Sans `ORDER BY`, PostgreSQL rend les groupes **comme il veut**.

### `ForumCounters.php`, `docs/lock.md`

La règle générale du forum est complétée : le sujet d'abord, puis ses catégories, puis ses auteurs, chacun par identifiant croissant.
Une règle de verrou ne protège que si toutes les écritures la suivent.

## Le test, et son piège

`testDeletingATopicUncountsItsAuthorsInTheOrderOfTheirIds` a failli ne rien prouver. Sur une petite table, PostgreSQL **trie** pour
regrouper : l'ordre était bon par chance, même sans le correctif. Le test change donc la façon dont PostgreSQL travaille, pour qu'il
fasse comme sur une grande table.

Il lit ensuite `cmin`, le rang de la commande qui a écrit chaque ligne, puis vérifie que tous les compteurs correspondent encore au
contenu réel.

## Ce qui n'a pas changé

Les compteurs étaient justes. Seule la suppression pouvait échouer, et seulement si deux avaient lieu ensemble.

---

[← précédent](2026-12-27-1408-limit-contacts-to-200-and-unanswered-requests-to-50.md) · [index](README.md) · [suivant →](2026-12-27-1412-lock-the-topics-of-a-moderation-batch-in-a-fixed-order.md)
