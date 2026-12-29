# Stockage des images et des morceaux

> **En bref.** Une image téléversée part dans le **bucket S3 de ce service**, jamais sur le disque
> d'un conteneur. Un seul bucket pour tous les modules, un préfixe de clé par module (`site/` pour
> le portfolio, `userbar/` pour les membres, `partner/` pour les partenaires, `gallery/` pour la
> galerie, `news/` pour les actualités). Les morceaux du jukebox ont **leur propre bucket**, sous `jukebox/`. L'API rend une URL
> publique construite à partir d'une base configurable : en développement, un chemin que nginx
> relaie vers un émulateur S3 ; en production, un CDN placé devant chaque bucket.

Même mécanisme que `service_shop` (`service_shop/docs/image_storage.md`), recopié et non partagé :
les services ne partagent aucun code (`back_php/AGENTS.md`).

## Pourquoi pas le disque

`app` et `nginx` sont deux images, donc deux systèmes de fichiers. Hors du bind mount de dev, une
image écrite par `app` dans `public/uploads/` serait introuvable pour `nginx`, dès une seule instance
(`back_php/ARCHITECTURE.md`, blocage n°1). Le bucket est commun à toutes les instances.

## Le parcours (portfolio)

```text
POST /api/community/sites/{id}/image          (multipart, champ imageFile, ROLE_ADMIN)
  └─ ReplaceSiteImageCommandHandler
       ├─ SiteImageValidatorInterface::validate()  PNG ou JPEG, 2 Mio, 1280x960 au plus
       ├─ SiteImageStorageInterface::store()       → PutObject site/<nom>  (avant la transaction)
       ├─ transaction : Site::replaceImage()
       │    └─ échec → remove() du nouvel objet, le site garde l'ancien
       └─ après le commit : remove() de l'ancienne image → DeleteObject
```

Le site est relu **verrouillé** (`findByIdForUpdate()`) dans la transaction, comme tout ce qui porte un
fichier dans ce service, au remplacement et à la suppression : deux envois simultanés remplaceraient
sinon la même image, et l'un des deux nouveaux objets resterait orphelin.

La userbar d'un membre suit le même trajet (`POST /api/community/members/me/userbar`, champ
`userbarFile`, ou `/members/{userAccountId}/userbar` pour un administrateur), sous `userbar/` :
PNG, GIF ou JPEG, 200 Kio, **exactement** 350x19. La suppression du compte chez identity retire
aussi l'objet, après le commit (`DeleteMemberCommandHandler`).

L'image d'un partenaire suit exactement le trajet du portfolio, avec les mêmes bornes
(`POST /api/community/partners/{id}/image`), sous `partner/`. Le membre qui propose un partenaire
l'illustre tant qu'il est en attente ; publié, l'administrateur seul en change l'image
(`Partner::assertImageReplaceableBy()`). L'ancienne API laissait tout membre remplacer l'image de
n'importe quel partenaire : ce n'est pas repris.

L'image d'un article d'actualité suit le même trajet, avec les mêmes bornes
(`POST /api/community/news/articles/{id}/image`, ROLE_MODERATEUR), sous `news/`. Le droit se décide
après le dépôt, dans la transaction : l'administrateur illustre tous les articles, un modérateur
les siens seulement, et un refus (403) retire l'objet déposé pour rien. La suppression de l'article
retire son image après le commit.

Une image de la galerie est, elle, **son propre fichier** : `POST /api/community/gallery/images`
(multipart, `imageFile` et `categoryId`, ROLE_ADMIN) dépose l'objet sous `gallery/` avant la
transaction qui crée l'image, et le retire si elle échoue. PNG ou JPEG, 5 Mio, 2560x1920 au plus ;
le validateur rend aussi les dimensions, que l'image garde avec le poids du fichier. Remplacer le
fichier (`POST /gallery/images/{id}/image`) ou supprimer l'image retire l'ancien objet après le
commit, comme pour un site. Tous ces gestes sont réservés à l'administrateur.

- **Nom** : 32 caractères aléatoires et une extension dérivée du MIME vérifié. Aucun nom fourni par
  le client n'atteint le bucket.
- **Validation sur le contenu** : `NativeSiteImageValidator` relit l'image (`getimagesize()`) et
  exige que son type réel corresponde au `Content-Type` annoncé.
- **Un objet n'est jamais réécrit** : il porte `Cache-Control: public, max-age=31536000, immutable`.
- **URL publique construite à l'affichage** : le read model ne porte que le nom de l'objet ; les
  presenters (`SiteResourcePresenter`, `MemberResourcePresenter`, `PartnerResourcePresenter`,
  `GalleryResourcePresenter`, `NewsResourcePresenter`) en tirent l'URL par
  `SiteImageUrlResolverInterface`, `MemberUserbarUrlResolverInterface`,
  `PartnerImageUrlResolverInterface`, `GalleryImageUrlResolverInterface` ou
  `ArticleImageUrlResolverInterface`. La userbar de l'auteur d'un commentaire passe par le même
  résolveur que celle du membre. Une query mise en cache ne
  garde ainsi aucune URL absolue, qui survivrait à un changement de `IMAGE_PUBLIC_URL`.
- **Suppression après le commit** : un échec n'annule pas la commande déjà validée. Il laisse un
  objet orphelin, journalisé (`Unable to delete site image object.`). La suppression d'un site
  retire son image de la même façon.
- **S3 injoignable** : le dépôt échoue (500, `Unable to store site image.`) au bout de 30 s au plus,
  tentatives comprises (`BoundedS3ClientFactory`), et le site garde son image précédente.

## Les morceaux du jukebox : un second bucket

Un morceau suit le trajet d'une image de la galerie, avec un autre lecteur et un autre bucket :

```text
POST /api/community/jukebox/songs             (multipart : songFile, categoryId, title ; ROLE_ADMIN)
  └─ UploadSongCommandHandler
       ├─ SongAudioReaderInterface::read()       getID3 : MP3, 10 Mio, durée et tags
       ├─ titre : celui envoyé, sinon les tags (« artiste - titre »), sinon le nom du fichier
       ├─ SongAudioStorageInterface::store()     → PutObject jukebox/<nom>.mp3, bucket audio
       ├─ transaction : Song::upload(), song_count + 1
       │    └─ échec → remove() du nouvel objet
       └─ (remplacement, suppression) après le commit : remove() de l'ancien objet
```

- **Un bucket à part** (`AUDIO_BUCKET`, `community-audio` en dev), servi sous son propre chemin
  (`AUDIO_PUBLIC_URL`, `/uploads/audio/community`) : en production, le CDN applique au son sa propre
  politique (requêtes `Range`, durée de cache, poids des objets), sans toucher à celle des images.
- **Le contenu décide, pas le MIME annoncé** : un navigateur envoie un MP3 en `audio/mpeg`,
  `audio/mp3` ou `application/octet-stream`. `GetId3SongAudioReader` refuse tout fichier où getID3
  ne trouve pas de trame MPEG, ou dont il ne tire pas de durée (422). L'objet est toujours rangé en
  `.mp3`, `Content-Type: audio/mpeg`.
- **Seule `msDuration` est stockée** ; le presenter en tire le « MM:SS » de l'ancienne API
  (`duration`), et l'URL par `SongAudioUrlResolverInterface`.
- **Lecture par morceaux** : un lecteur audio demande le fichier par plages (`Range: bytes=…`).
  nginx transmet l'en-tête en dev, l'émulateur répond 206 ; en production, S3 et CloudFront le font
  d'eux-mêmes.

## Taille d'un envoi

Trois barrières, et leur ordre décide de ce que lit le client :

| Barrière | Limite | Au-delà |
|---|---|---|
| Kong | aucune | — |
| nginx, `client_max_body_size` (`docker/nginx/nginx.conf`) | 11M | 413 en `application/problem+json` : « The request body exceeds 11 MiB. » ; rien n'atteint PHP |
| PHP, `post_max_size` et `upload_max_filesize` (`docker/app/php-fpm/php.ini`) | 11M, comme nginx | — |
| validateur (`app.song_audio.max_size` 10 Mio pour un morceau, `app.gallery_image.max_size` 5 Mio, `app.site_image.max_size` et `app.partner_image.max_size` 2 Mio, `app.member_userbar.max_size` 200 Kio) | la borne métier | 422, avec la borne exacte |

nginx porte la seule limite de transport, réglée sur la plus grosse borne métier plus une marge pour
l'enveloppe multipart : un fichier juste au-dessus de la borne reçoit le message du validateur, pas
un 413. PHP vaut autant que nginx : plus bas, il viderait une requête que nginx a laissé passer, et
le client lirait « fichier absent » au lieu d'une erreur de taille.

Les tests d'API passent par le noyau, sans nginx ni php-fpm : c'est `UploadLimitsTest`
(`tooling.env`) qui vérifie cet ordre, la marge, l'absence de limite démesurée et le message du 413.
Changer une borne métier peut donc imposer de changer les deux fichiers.

## Développement

| Pièce | Rôle |
|---|---|
| service `s3` de l'override | Adobe S3Mock, buckets `community-images` et `community-audio` créés au démarrage, volume `s3_data`, port `127.0.0.1:20924` |
| `docker/nginx/dev.d/community-images.conf` | relaie les **GET** de `/uploads/images/community/` vers le bucket des images |
| `docker/nginx/dev.d/community-audio.conf` | relaie les **GET** de `/uploads/audio/community/` vers le bucket audio, en-tête `Range` compris |
| `.env` | `S3_ENDPOINT=http://s3:9090`, `S3_PATH_STYLE_ENDPOINT=true`, clés factices `test` |
| `make fixtures` | dépose les captures versionnées de `assets/images/portfolio/site/` et la userbar de `venom` (`assets/images/member/userbar/`), sous le nom qu'elles avaient dans l'API en_develop_v2 ; puis les images de la galerie, une par visuel de `assets/images/gallery/`, rangées dans la catégorie que nomme le fichier (`manga-akira-02.jpg` → Manga › Akira) ; ensuite une photo de picsum.photos pour chaque partenaire et chaque article, sauf le dernier de chaque (voir ci-dessous) ; enfin les deux MP3 de `assets/songs/`, ceux de l'ancienne API, dans le bucket audio |

L'émulateur vit sur le réseau **par défaut** de la stack, comme la base : aucun autre service ne
peut joindre le bucket, et la stack démarre sans la brique `aws_local`.

S3Mock ne vérifie aucune signature : son port n'est publié que sur `127.0.0.1`, et nginx refuse tout
autre verbe que GET (403). Sans ce verrou, un `curl -X PUT` sur le port public de nginx écrirait
dans le bucket.

Le style de chemin est obligatoire avec l'émulateur : en style d'hôte virtuel, AsyncAws viserait
`community-images.s3`, qu'aucun DNS Docker ne résout. `S3ClientWiringTest` le vérifie.

Inspecter un bucket depuis l'hôte : `curl localhost:20924/community-images` (ou `community-audio`).

Partenaires et articles n'ont pas de visuel versionné : `PicsumImages` (dans les fixtures de dev)
télécharge pour eux une photo de `https://picsum.photos/seed/<graine>/<l>/<h>.jpg`, en parallèle.
Une graine rend toujours la même photo, et le nom de l'objet en est dérivé (`md5` de la graine) :
un rechargement réécrit les mêmes objets au lieu d'en accumuler. `make fixtures` a donc besoin
d'Internet pour ces images seulement : picsum injoignable, les contenus restent sans image et un
avertissement le dit, sans faire échouer le chargement. Le dernier partenaire et le dernier article
n'en ont jamais, pour que le cas « sans image » existe aussi en dev.

Certaines captures des fixtures dépassent les bornes d'un téléversement (jusqu'à 3,3 Mio,
1920x1080) : elles datent d'avant ces bornes, et une fixture ne passe pas par le validateur.

## Production

| Local | Production |
|---|---|
| S3Mock dans l'override | buckets S3 (images, audio) créés par l'IaC, propres à ce service |
| clés `test`/`test` dans `.env` | aucune clé : EKS Pod Identity, rôle IAM limité à `s3:PutObject` et `s3:DeleteObject` sur ces deux buckets |
| `S3_ENDPOINT=http://s3:9090`, style de chemin | `https://s3.${AWS_REGION}.amazonaws.com`, `S3_PATH_STYLE_ENDPOINT=false` |
| `IMAGE_PUBLIC_URL=/uploads/images/community`, relayé par nginx | URL du CDN (CloudFront avec accès d'origine restreint) ; le bucket reste privé |
| `AUDIO_PUBLIC_URL=/uploads/audio/community`, relayé par nginx | URL du CDN du bucket audio, qui transmet les requêtes `Range` |

## Tests

Aucune suite ne dépend d'un S3, que la CI n'a pas : en test, le Port est servi par
`InMemorySiteImageStorage`, dont l'état est statique pour survivre au redémarrage du noyau entre
deux requêtes d'un même test (`api.portfolio` vérifie ainsi qu'une image remplacée ou d'un site
supprimé est bien retirée). L'adaptateur S3 est éprouvé sur le vrai `S3Client` contre un client HTTP
simulé ; ces tests, la fabrique et le câblage du conteneur forment la suite `infra.adapter.storage`.

Le lecteur getID3, lui, n'est pas remplacé en test : `api.jukebox` envoie de vrais MP3, fabriqués
par le test (des trames silencieuses, avec ou sans tag ID3), et seul le bucket est en mémoire
(`InMemorySongAudioStorage`).
