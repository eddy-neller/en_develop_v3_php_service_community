# Des limites d'envoi cohérentes, et une erreur lisible

> `ef5742e` · *Size the upload limits on the largest upload, and answer 413 in JSON*
> mercredi 16 décembre 2026, 17:23 · 5 fichiers, +190 −3

## En bref

Le même travail que dans le shop le même jour (`d7ff249`), avec les tailles de ce service. Les limites avaient été recopiées d'un
squelette, sans rapport avec ce qu'on envoie vraiment :

| Porte | Avant | Après |
|---|---|---|
| Kong | aucune | aucune |
| nginx | 20 M | **4 M** |
| PHP | 25 M et 50 M | **4 M** |
| image d'un site | 2 Mio | 2 Mio |
| signature d'un membre | 200 Kio | 200 Kio |

La vraie règle est en bas du tableau. Les autres sont juste au-dessus, pour que ce soit le service qui réponde, avec un message exact.

## Fichier par fichier

### `docker/nginx/nginx.conf`, `docker/app/php-fpm/php.ini`

La même valeur des deux côtés. Un PHP plus bas que nginx viderait une demande acceptée, et la personne lirait « aucun fichier », ce qui
est faux.

### `docker/nginx/conf.d/default.conf`

Au-delà de 4 M, nginx répondait avec sa page HTML. Il répond maintenant 413 dans la forme JSON de toutes les erreurs de l'API.

### `tests/Environment/UploadLimitsTest.php` *(nouveau)*

Les tests d'API ne passent ni par nginx ni par PHP-FPM. Celui-ci lit les fichiers de configuration :

| Vérification | Ce qu'elle empêche |
|---|---|
| PHP au moins égal à nginx | « aucun fichier » à tort |
| un octet au-dessus de la règle atteint le service | un 413 sans explication |
| 2 Mio de marge au plus | revenir à une limite sans rapport |
| le texte annonce la vraie limite | un message périmé |

Quatre modifications volontaires ont été essayées ; toutes sont détectées.

### `docs/image_storage.md`

Un tableau explique qui répond quoi, selon la taille.

## Ce que ça implique ensuite

Tout envoi plus gros demandera de relever nginx et PHP. Ce sera le cas pour le jukebox : un morceau pèse bien plus que 4 Mo, et le test
le rappellera.

---

[← précédent](2026-12-16-1710-say-what-the-userbar-replacement-test-proves-about-the-cache.md) · [index](README.md) · [suivant →](2026-12-16-1746-cover-the-two-guards-the-coverage-check-found-untested.md)
