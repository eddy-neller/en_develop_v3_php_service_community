# Ne plus révéler qu'une demande a été ignorée

> `8d65ff7` · *Hide from its author that a request was ignored*
> dimanche 27 décembre 2026, 14:33 · 13 fichiers, +138 −24

## En bref

Quand Bob ignore la demande d'Ana, Ana ne doit pas le savoir. Le site affichait bien « en attente ». Mais l'API, elle, répondait
« ignorée ». Il suffisait de regarder la réponse dans le navigateur.

Cacher une information **dans l'écran** ne la cache pas.

## Trois fuites, pas une

| Fuite | Correction |
|---|---|
| l'état « ignorée » | l'auteur reçoit « demandée » |
| la date de la réponse | l'auteur reçoit la date de **son envoi** |
| le filtre `?state=ignored` | chercher l'une rend aussi l'autre |

La troisième est la plus discrète. Même avec un état maquillé, demander « seulement les ignorées » et recevoir une ligne aurait suffi.

## Fichier par fichier

### `Contact.php`

`statusSeenBy($membre)` et `updatedAtSeenBy($membre)` répondent selon **qui regarde**. La règle est dans le domaine, pas dans
l'affichage : un nouvel écran ou une nouvelle adresse la suivra aussi.

La condition est écrite dans le sens prudent : seul le **destinataire** voit la vérité. Toute autre personne reçoit la version
discrète.

### Les cinq cas d'usage

Répondre, demander, lire une demande, lire celle qui lie deux membres, lister. Tous passent maintenant le lecteur à `ContactItem`. Comme
ce paramètre est obligatoire, un oubli serait une erreur immédiate, et non une fuite silencieuse.

### `DisplayListContactQueryHandler.php`

Pour les demandes envoyées, « en attente » et « ignorée » deviennent un seul groupe.

### `ContactResource.php`

La documentation de l'API prévient : *« Ignored means asked: the author is not told »*.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testAnIgnoredRequestLooksPendingToItsAuthorOnly` | l'auteur ne voit rien, le destinataire voit tout |
| cinq combinaisons du filtre | les deux états sont toujours rendus ensemble |
| test d'API | état et date, par de vraies réponses, vus des deux côtés |

## Le lien avec le reste

La même précaution explique deux autres règles : une demande ignorée compte toujours dans la limite (`cdf9b99`), et la liste des envois
est triée par date d'envoi (`865cbf8`). Une seule des trois manquante, et l'information ressortirait.

---

[← précédent](2026-12-27-1428-read-the-topics-of-a-forgotten-author-locked.md) · [index](README.md) · [suivant →](2026-12-27-1446-test-the-locks-and-the-order-of-the-sent-requests.md)
