# Une seule demande entre deux membres

> `2a0c148` · *Add the Contact domain: requests between members*
> dimanche 20 décembre 2026, 23:06 · 25 fichiers, +1218 −0

## En bref

L'ancienne application écrivait **deux lignes** quand un contact était accepté : Ana → Bob, puis Bob → Ana. Pour rompre, il fallait
retrouver les deux. En oublier une laissait un contact à sens unique.

```text
Avant   Ana → Bob   +   Bob → Ana       deux lignes à tenir d'accord
Après   Ana → Bob, « acceptée »         une seule, lue dans les deux sens
```

## Fichier par fichier

### `Contact.php` *(nouveau)*

Toutes les règles y sont. Pour créer, le cas d'usage lui donne ce qu'il a lu sous verrou (la demande existante, le nombre de contacts) ;
c'est **l'objet** qui décide.

| Action | Qui |
|---|---|
| répondre | le destinataire, une seule fois |
| retirer sa demande | son auteur, à tout moment |
| rompre un contact accepté | l'un ou l'autre |
| supprimer une demande **en attente ou ignorée** | son auteur seulement |

La dernière ligne surprend. Pourquoi le destinataire ne pourrait-il pas effacer une demande qu'il ignore ? Parce que son auteur pourrait
alors la renvoyer aussitôt, et recommencer sans fin. **C'est la demande ignorée qui protège.**

### `ContactStatus.php` *(nouveau)*

Trois états : demandée, acceptée, ignorée.

### Les exceptions *(nouvelles)*

Chaque refus dit ce qui se passe : « déjà en contact », « demande déjà envoyée », « il vous a déjà écrit ». À quelqu'un d'étranger, la
réponse est *introuvable* : elle ne confirme pas que deux membres se connaissent.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| six situations de demande déjà existante | dans les deux sens, avec le bon message |
| 49 passe, 50 non | la limite exacte |
| étranger | introuvable |
| retraits permis et refusés | tout le tableau ci-dessus |

## Ce qui a changé depuis

Trois de ces règles ont été revues :

- une demande ignorée peut finalement être **acceptée** plus tard (`56d708c`) ;
- la limite unique de 50 est devenue deux limites (`cdf9b99`) ;
- l'auteur ne sait plus qu'il a été ignoré (`8d65ff7`).

---

[← précédent](2026-12-20-2041-load-a-demo-forum-and-record-the-forum-module-as-done.md) · [index](README.md) · [suivant →](2026-12-20-2309-persist-contact-requests-in-postgresql.md)
