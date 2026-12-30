# Commits expliqués — service_community

Un fichier par commit : le problème de départ, ce qui change fichier par fichier, ce que les
tests prouvent, et le piège à connaître. À lire dans l'ordre : beaucoup de commits s'appuient sur le précédent.

Chaque page décrit le code **au moment du commit**. Pour l'état actuel, le code et `AGENTS.md` font foi.

## Décembre 2026

### Dimanche 13 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 13:21 | [Créer le dépôt](2026-12-13-1321-initial-commit.md) `9beed87` | Vide. |
| 13:22 | [Poser le squelette du service communautaire](2026-12-13-1322-add-service-community-skeleton.md) `315ed94` | Il démarre, mais ne contient encore aucun module. |
| 15:07 | [Ajouter le livre d'or](2026-12-13-1507-add-the-guestbook-context.md) `8515e6a` | Le premier module repris. |
| 15:13 | [Limiter la reprise au serveur](2026-12-13-1513-scope-the-migration-to-the-back-end.md) `282c767` | Une décision, écrite. |

### Lundi 14 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 09:10 | [Versionner `assets/`](2026-12-14-0910-version-the-assets-directory-skip-ci.md) `7421eaf` | Ces images sont des sources. |
| 14:18 | [Réparer les arguments de `make`](2026-12-14-1418-stop-declaring-make-variables-as-phony-targets.md) `890d723` | Un « : » faisait échouer la commande. |
| 14:18 | [Ajouter le portfolio](2026-12-14-1418-add-the-portfolio-module-skip-ci.md) `08d79f0` | Les sites réalisés, avec leur image. |

### Mardi 15 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 14:25 | [Écouter les comptes créés ailleurs](2026-12-15-1425-consume-identity-user-facts-from-the-sqs-bus.md) `4eb487e` | Le worker lit sa propre file, traduit les annonces de l'identité, et supporte un bus en panne. |
| 14:25 | [Un membre par compte, quel que soit l'ordre d'arrivée](2026-12-15-1425-add-the-member-context-provisioned-by-identity-facts-skip-ci.md) `b4527b5` | Création, renommage et suppression donnent le même résultat, même reçus à l'envers ou deux fois. |
| 18:55 | [Ajouter le profil public d'un membre](2026-12-15-1855-add-the-public-profile-of-a-member.md) `de80474` | Ville, loisirs, métier, citation, signature, site. |
| 19:00 | [Ajouter la bannière d'un membre](2026-12-15-1900-add-the-userbar-of-a-member.md) `5004a99` | Une petite image sous ses messages. |
| 19:57 | [Retirer deux méthodes inutiles de `FileInterface`](2026-12-15-1957-remove-the-unused-file-name-and-extension-from-fileinterface.md) `7b551c0` | Le nom et l'extension du fichier. |
| 20:15 | [Refuser un commit qui laisse une ligne sans test](2026-12-15-2015-fail-a-commit-when-a-line-of-src-goes-untested.md) `8364ed7` | Le garde-fou de couverture. |
| 20:36 | [Tester tout le métier avec ses propres tests](2026-12-15-2036-cover-the-whole-domain-with-its-own-tests.md) `40e8ece` | Onze fichiers quittent la dette. |
| 20:37 | [Tester la publication d'un site](2026-12-15-2037-cover-the-whole-application-layer.md) `5be4ecd` | Seul le retrait l'était. |
| 20:37 | [Tester toute la Presentation](2026-12-15-2037-cover-the-whole-presentation-layer.md) `af9b586` | Le sens d'un tri. |
| 20:42 | [Reconstruire le cache avant de mesurer](2026-12-15-2042-rebuild-the-test-cache-before-measuring-coverage.md) `f35b499` | Il décrivait parfois une autre branche. |

### Mercredi 16 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 14:20 | [Expliquer où vivent les interfaces des bus](2026-12-16-1420-document-why-the-cqrs-bus-interfaces-live-in-application.md) `9fb6f9e` | Documentation seulement. |
| 15:41 | [Construire l'adresse des images au dernier moment](2026-12-16-1541-resolve-image-urls-in-the-presenters-not-the-handlers.md) `ffe572f` | Elle restait dans le cache. |
| 15:57 | [Donner une bannière au membre de démonstration](2026-12-16-1557-add-a-demo-userbar-and-test-a-failed-userbar-upload.md) `2b9dbac` | Et tester un envoi raté. |
| 16:04 | [Interdire les adresses d'images dans l'Application](2026-12-16-1604-forbid-the-application-from-resolving-public-file-urls.md) `ae6d65c` | La règle de `ffe572f`, vérifiée à chaque commit. |
| 16:25 | [Vérifier ce qui a sa place dans `.env`](2026-12-16-1625-check-which-variables-belong-in-the-environment.md) `c373d8b` | Un test lit les fichiers. |
| 17:10 | [Corriger ce qu'un test dit prouver](2026-12-16-1710-say-what-the-userbar-replacement-test-proves-about-the-cache.md) `3b840e9` | Un commentaire. |
| 17:23 | [Des limites d'envoi cohérentes, et une erreur lisible](2026-12-16-1723-size-the-upload-limits-on-the-largest-upload-and-answer-413.md) `ef5742e` | Un fichier trop gros reçoit une réponse JSON claire ; nginx et PHP ont la même limite. |
| 17:46 | [Tester deux refus oubliés](2026-12-16-1746-cover-the-two-guards-the-coverage-check-found-untested.md) `798e626` | Signalés par le garde-fou de couverture. |
| 18:07 | [Noter que le module Member est fait](2026-12-16-1807-record-that-the-member-module-is-done.md) `b8d9d02` | Une ligne du plan. |

### Jeudi 17 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 12:02 | [Un message à la fois, pour ne plus en perdre](2026-12-17-1202-receive-one-sqs-message-at-a-time-on-user-events.md) `c670e40` | Une rafale d'annonces finissait à la poubelle sans avoir été lue. |
| 14:00 | [Mesurer la couverture avec PCOV](2026-12-17-1400-measure-coverage-with-pcov-instead-of-xdebug.md) `46f1697` | Plus rapide que Xdebug. |
| 15:03 | [Vérifier, agir, noter : écrit une seule fois](2026-12-17-1503-add-once-to-the-inbox-and-use-it-in-the-bus-handlers.md) `cd67068` | L'ordre qui évite de perdre une annonce appartient maintenant à l'inbox. |
| 16:43 | [Écrire les règles des partenaires](2026-12-17-1643-add-the-partner-domain.md) `f178175` | Le métier d'abord. |
| 16:45 | [Enregistrer les partenaires](2026-12-17-1645-persist-partners-in-postgresql.md) `2c9a14d` | La table et ses requêtes. |
| 16:45 | [Ranger les images des partenaires](2026-12-17-1645-store-partner-images-in-the-service-bucket.md) `198828b` | Même stockage que le portfolio. |
| 16:47 | [Écrire les actions sur les partenaires](2026-12-17-1647-add-the-partner-use-cases.md) `07816b3` | Proposer, corriger, publier, supprimer, compter un clic. |
| 16:48 | [Partager le choix de la langue](2026-12-17-1648-share-the-request-locale-trait-between-contexts.md) `16e1f62` | Le portfolio l'avait pour lui seul. |
| 16:51 | [Ouvrir les routes des partenaires](2026-12-17-1651-expose-the-partner-api.md) `166010d` | `/api/community/partners`. |
| 16:52 | [Oublier le propriétaire d'un compte supprimé](2026-12-17-1652-forget-the-partner-owner-when-the-account-is-deleted.md) `6a1619f` | Le partenaire reste. |
| 16:54 | [Charger quinze partenaires de démonstration](2026-12-17-1654-seed-demo-partners-and-document-the-module.md) `555ce3b` | Et documenter le module. |
| 18:16 | [Lire d'abord où va chaque message](2026-12-17-1816-move-the-messenger-routing-above-the-transports.md) `ca92310` | L'ordre d'un fichier. |

### Vendredi 18 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 13:03 | [Écrire les règles des sondages](2026-12-18-1303-add-the-survey-domain.md) `645774f` | Une question et ses réponses. |
| 13:07 | [Enregistrer les sondages](2026-12-18-1307-persist-survey-questions-in-postgresql.md) `06d7330` | Deux tables. |
| 13:11 | [Écrire les actions sur les sondages](2026-12-18-1311-add-the-survey-use-cases.md) `2b06339` | Créer, publier, corriger, voter. |
| 13:17 | [Ouvrir les routes des sondages](2026-12-18-1317-expose-the-survey-api.md) `761e722` | `/api/community/survey`. |
| 13:18 | [Charger quinze sondages de démonstration](2026-12-18-1318-seed-demo-surveys-and-document-the-module.md) `eb25b6b` | Et documenter le module. |
| 14:30 | [Un arbre de catégories qui ne peut pas boucler](2026-12-18-1430-add-the-shared-tree-and-the-gallery-category-domain.md) `cf96eec` | Un outil commun lit la hiérarchie, et la galerie refuse de déplacer une catégorie sous elle-même. |
| 14:33 | [Écrire les règles des images de la galerie](2026-12-18-1433-add-the-gallery-image-domain.md) `036a9b3` | Qui peut les modifier. |
| 14:39 | [Enregistrer la galerie](2026-12-18-1439-persist-gallery-categories-and-images-in-postgresql.md) `f9e3803` | Un arbre sans extension. |
| 14:49 | [Écrire les actions sur la galerie](2026-12-18-1449-add-the-gallery-use-cases.md) `87c419d` | Catégories, images, vues. |
| 14:57 | [Ouvrir les routes de la galerie](2026-12-18-1457-expose-the-gallery-api.md) `63c34a9` | `/api/community/gallery`. |
| 15:00 | [Charger une galerie de démonstration](2026-12-18-1500-seed-demo-galleries-and-document-the-module.md) `bbed9f0` | Trente catégories, soixante images. |
| 15:43 | [Remplir la galerie avec de vraies photos](2026-12-18-1543-seed-the-demo-gallery-from-the-photo-folders.md) `558b293` | 64 images à la place de 8 captures. |
| 15:52 | [Noter que la galerie est faite](2026-12-18-1552-mark-the-gallery-module-as-done-in-the-migration-plan.md) `abcb2e8` | Une ligne du plan. |
| 17:16 | [Écrire les règles des catégories du jukebox](2026-12-18-1716-add-the-jukebox-category-domain.md) `6043dc0` | Copiées de la galerie, exprès. |
| 17:22 | [Écrire les règles des morceaux](2026-12-18-1722-add-the-jukebox-song-domain.md) `9c8fd6b` | Un titre, un fichier, une durée. |
| 17:29 | [Enregistrer le jukebox](2026-12-18-1729-persist-jukebox-categories-and-songs-in-postgresql.md) `9ff3cbe` | Mêmes choix que la galerie. |
| 17:40 | [Écrire les actions sur le jukebox](2026-12-18-1740-add-the-jukebox-use-cases.md) `e3f8857` | Envoyer, renommer, déplacer, écouter. |
| 17:47 | [Ouvrir les routes du jukebox](2026-12-18-1747-expose-the-jukebox-api.md) `7b87f70` | `/api/community/jukebox`. |
| 17:48 | [Un clic sur un partenaire se voit tout de suite](2026-12-18-1748-record-a-domain-event-when-a-partner-is-clicked.md) `2161cd7` | Le compteur affiché avait jusqu'à une heure de retard ; un événement vide maintenant le cache. |
| 17:49 | [Faire de même pour les sites du portfolio](2026-12-18-1749-record-a-domain-event-when-a-portfolio-site-is-clicked.md) `70145f6` | `SiteClickedEvent`. |
| 17:51 | [Faire de même pour les images de la galerie](2026-12-18-1751-record-a-domain-event-when-a-gallery-image-is-viewed.md) `d36c801` | `ImageViewedEvent`. |
| 17:51 | [Charger deux morceaux de démonstration](2026-12-18-1751-seed-demo-songs-and-document-the-jukebox-module.md) `ae8e611` | Et documenter le jukebox. |
| 18:15 | [Noter que le jukebox est fait](2026-12-18-1815-mark-the-jukebox-module-as-done-in-the-migration-plan.md) `744a2a0` | Deux lignes. |
| 18:19 | [Faire d'une écoute un événement](2026-12-18-1819-record-a-domain-event-when-a-jukebox-song-is-listened-to.md) `7251eb9` | `SongListenedEvent`. |
| 18:25 | [Réordonner les modules restants](2026-12-18-1825-reorder-the-remaining-migration-steps.md) `8974fa5` | Actualités, forum, messagerie, contacts. |

### Samedi 19 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 09:58 | [Ranger le stockage par module](2026-12-19-0958-group-storage-adapters-under-adapter-storage-one-folder-per.md) `99c8450` | `Adapter/Storage/<Module>`. |
| 09:59 | [Écrire cette règle de rangement](2026-12-19-0959-document-how-each-layer-folder-is-sorted-by-module-or.md) `f6b47e6` | Documentation seulement. |
| 10:25 | [Réunir les tests de stockage](2026-12-19-1025-merge-the-storage-adapter-suites-into-infra-adapter-storage.md) `460daac` | Une suite au lieu de six. |
| 10:34 | [Dire « module » pour un dossier du métier](2026-12-19-1034-call-the-folders-of-src-domain-modules-not-bounded-contexts.md) `5f6441c` | Le « bounded context », c'est le service entier. |
| 10:57 | [Finir ce changement de vocabulaire](2026-12-19-1057-say-module-not-context-for-a-folder-of-src-domain.md) `7b83b3a` | « Contexte » devient « module ». |
| 14:58 | [Écrire les règles des actualités](2026-12-19-1458-add-the-news-domain-articles-and-their-comments.md) `d2ab6ee` | Articles et commentaires. |
| 15:02 | [Enregistrer les actualités](2026-12-19-1502-persist-news-articles-and-comments-in-postgresql.md) `f679a89` | Deux tables. |
| 15:12 | [Écrire les actions sur les actualités](2026-12-19-1512-add-the-news-use-cases-their-author-directory-and-image.md) `7ea04e8` | Et trouver le nom des auteurs. |
| 15:21 | [Ouvrir les routes des actualités](2026-12-19-1521-expose-news-articles-and-comments-under-api-community-news.md) `fcf34d3` | `/api/community/news`. |
| 15:22 | [Un compte supprimé laisse ses articles, sans son nom](2026-12-19-1522-forget-the-news-authorship-of-a-deleted-account.md) `9c51c95` | Deux réactions de plus à la suppression d'un compte, chacune indépendante. |
| 15:24 | [Charger des actualités de démonstration](2026-12-19-1524-load-news-fixtures-and-record-the-module-as-done.md) `bc25382` | Et noter le module comme fait. |
| 15:36 | [Donner aux listes de la galerie ce dont le site a besoin](2026-12-19-1536-expose-haschildren-and-weight-in-the-gallery-lists.md) `7ce45a0` | Deux champs. |
| 16:11 | [Faire de même pour le jukebox](2026-12-19-1611-expose-haschildren-in-the-jukebox-category-list.md) `e8820f2` | `hasChildren`. |
| 16:39 | [Compter les sous-catégories du jukebox](2026-12-19-1639-expose-the-subcategory-count-in-the-jukebox-category-list.md) `573bc9a` | Pour le menu du site. |
| 16:44 | [Une vue d'image ne vide plus tout le cache](2026-12-19-1644-stop-a-view-or-a-listen-from-purging-the-category-cache.md) `13ebec3` | Regarder une photo ou écouter un morceau ne fait plus recalculer le menu des catégories. |

### Dimanche 20 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 15:28 | [Laisser les données de démonstration nommer leurs images](2026-12-20-1528-let-fixtures-upload-partner-and-article-images-by-name.md) `ae258f6` | Partenaires et articles. |
| 15:30 | [Donner des photos aux partenaires et aux articles](2026-12-20-1530-give-demo-partners-and-articles-picsum-images.md) `919df3e` | Prises sur picsum.photos. |
| 15:31 | [Compter les sous-catégories de la galerie](2026-12-20-1531-expose-the-subcategory-count-in-the-gallery-category-list.md) `615af68` | Comme pour le jukebox. |
| 17:58 | [Écrire les règles du forum](2026-12-20-1758-add-the-forum-domain-categories-topics-and-posts.md) `10f9cba` | Catégories, sujets, messages. |
| 18:07 | [Les compteurs du forum, justes même à plusieurs](2026-12-20-1807-persist-forum-categories-topics-and-posts-in-postgresql.md) `dbe8aef` | Nombre de sujets, de messages et dernier message sont enregistrés, et corrigés à chaque écriture. |
| 20:28 | [Écrire les actions du forum](2026-12-20-2028-add-the-forum-use-cases-categories-topics-posts-and-reads.md) `8106c90` | Treize écritures, six lectures. |
| 20:38 | [Ouvrir les routes du forum](2026-12-20-2038-expose-the-forum-api-under-api-community-forum.md) `386c7d4` | `/api/community/forum`. |
| 20:39 | [Un compte supprimé laisse ses messages, sans son nom](2026-12-20-2039-forget-the-forum-author-when-identity-deletes-the-account.md) `fb86e8c` | Le forum réagit à la suppression d'un compte par une seule commande. |
| 20:41 | [Charger un forum de démonstration](2026-12-20-2041-load-a-demo-forum-and-record-the-forum-module-as-done.md) `ea3ed6d` | Trente sujets, environ deux cents messages. |
| 23:06 | [Une seule demande entre deux membres](2026-12-20-2306-add-the-contact-domain-requests-between-members.md) `2a0c148` | Être en contact, c'est une demande acceptée, et non deux lignes qui doivent rester d'accord. |
| 23:09 | [Enregistrer les contacts](2026-12-20-2309-persist-contact-requests-in-postgresql.md) `b16e7bf` | Une seule ligne par paire. |
| 23:15 | [Écrire les actions sur les contacts](2026-12-20-2315-add-the-contact-use-cases-request-answer-withdraw-and-read.md) `a8d83a8` | Demander, répondre, retirer, lire. |
| 23:20 | [Ouvrir les routes des contacts](2026-12-20-2320-expose-the-contact-book-under-api-community-contacts.md) `0b2fd0a` | `/api/community/contacts`. |
| 23:22 | [Un compte supprimé quitte les carnets de contacts](2026-12-20-2322-delete-the-contacts-of-an-account-deleted-in-identity.md) `275b85f` | Ici on supprime vraiment, des deux côtés, contrairement aux messages. |
| 23:23 | [Charger des contacts de démonstration](2026-12-20-2323-seed-demo-contacts-and-record-the-contact-module-skip-ci.md) `df795f2` | Et corriger la documentation. |

### Lundi 21 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 09:25 | [Un message, et une copie par destinataire](2026-12-21-0925-add-the-mailbox-domain-messages-and-their-received-copies.md) `677c597` | La messagerie sépare ce que l'auteur a envoyé de ce que chacun en fait. |
| 09:26 | [Reprendre les vrais comptes de démonstration](2026-12-21-0926-mirror-identitys-dev-accounts-as-fixture-members.md) `e4c68d6` | On se connectait sans retrouver de membre. |
| 09:30 | [Des boîtes aux lettres qui ne débordent pas](2026-12-21-0930-persist-messages-and-their-received-copies-in-postgresql.md) `0a6c149` | Deux tables, un verrou par boîte, et le ménage quand un compte disparaît. |
| 09:36 | [Écrire les actions de la messagerie](2026-12-21-0936-add-the-mailbox-use-cases-send-file-delete-and-read.md) `17129eb` | Envoyer, classer, supprimer, lire. |
| 09:42 | [Ouvrir les routes de la messagerie](2026-12-21-0942-expose-the-mailbox-under-api-community-mailbox.md) `2756aab` | `/api/community/mailbox`. |
| 09:43 | [Vider la messagerie d'un compte supprimé](2026-12-21-0943-empty-the-mailbox-of-a-deleted-account.md) `0d609d5` | Ses messages envoyés restent. |
| 09:44 | [Charger une messagerie de démonstration](2026-12-21-0944-add-mailbox-dev-fixtures-and-record-the-module-as-done-skip.md) `1af8540` | Et noter la reprise comme terminée. |
| 10:53 | [Reprendre les bons prénoms dans ces données](2026-12-21-1053-name-the-mailbox-demo-members-after-identitys-dev-accounts.md) `780e872` | `alice` devient `venom`. |
| 12:56 | [Donner la liste des membres à l'administrateur](2026-12-21-1256-add-an-administrator-list-of-community-members.md) `26f1911` | `GET /community/members`. |
| 12:58 | [Retirer les anciens membres de démonstration](2026-12-21-1258-drop-tombstones-and-stale-demo-members-when-loading-fixtures.md) `3f39595` | Ils s'accumulaient. |
| 15:02 | [Refuser de publier sans image](2026-12-21-1502-refuse-to-publish-a-news-article-or-a-partner-without-an.md) `29359ad` | Articles et partenaires. |
| 19:51 | [Remplir les profils de démonstration](2026-12-21-1951-fill-demo-member-profiles-with-faker.md) `fad73a0` | Avec des données tirées au hasard. |

### Mardi 22 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 09:38 | [Remplir le carnet de contacts](2026-12-22-0938-seed-a-full-demo-contact-book-as-en-develop-v2-did.md) `2c171cf` | Cinq à dix contacts par compte. |
| 09:38 | [Remplir la messagerie](2026-12-22-0938-seed-a-busy-demo-mailbox-as-en-develop-v2-did.md) `fc0154a` | Cent cinquante messages sur un an. |
| 10:23 | [Filtrer les demandes sur plusieurs états](2026-12-22-1023-filter-contact-requests-on-several-states.md) `08f468c` | Une liste était ignorée. |
| 10:35 | [Partager cette lecture d'une liste](2026-12-22-1035-share-the-reading-of-a-list-query-parameter.md) `8ff6ebd` | La messagerie en a besoin aussi. |
| 10:37 | [Filtrer les messages reçus sur plusieurs états](2026-12-22-1037-filter-received-messages-on-several-states.md) `54c996b` | Même défaut. |
| 10:45 | [Montrer le nombre de messages du forum sur un profil](2026-12-22-1045-show-the-forum-post-count-on-a-members-profile.md) `9fab9e2` | `nbForumPost`. |
| 11:14 | [Ajouter un annuaire des membres](2026-12-22-1114-add-a-member-directory-listing-the-other-active-members.md) `2105841` | `GET /members/others`. |
| 11:20 | [Empêcher GrumPHP de poser une question](2026-12-22-1120-stop-grumphp-from-waiting-for-an-answer-on-a-fixable-failure.md) `fb29416` | Il attendait une réponse sans fin. |
| 13:27 | [Préparer des erreurs traduisibles](2026-12-22-1327-keep-the-template-and-values-of-a-domain-exception-message.md) `063ecf1` | Le texte d'une erreur et ses valeurs sont maintenant rangés séparément. |
| 13:27 | [Traduire les erreurs du métier](2026-12-22-1327-translate-the-detail-of-a-domain-error-into-the-request.md) `d466961` | Un membre français les lisait en anglais. |
| 13:35 | [Traduire les messages de validation](2026-12-22-1335-translate-the-constraint-messages-of-the-api-into-french.md) `fcb289c` | Vingt-neuf manquaient. |
| 14:26 | [Changer le propriétaire d'un partenaire](2026-12-22-1426-let-an-administrator-change-the-owner-of-a-partner.md) `3f92719` | L'ancienne administration le permettait. |
| 14:34 | [Trier les contacts par date d'acceptation](2026-12-22-1434-list-the-contacts-of-a-member-by-acceptance-date.md) `2726399` | C'est la date affichée. |
| 15:26 | [Expliquer pourquoi le total des votes est calculé](2026-12-22-1526-document-why-the-survey-vote-total-is-computed.md) `5b0e69d` | Documentation seulement. |
| 15:38 | [Ajouter une ligne vide](2026-12-22-1538-add-the-blank-line-rector-expects-in-a-translations-test.md) `2f434d5` | Pour Rector. |
| 15:57 | [Une file de travail prête, même vide](2026-12-22-1557-add-an-async-transport-on-the-services-own-rabbitmq.md) `9e7c43c` | Le service reçoit son propre RabbitMQ, et un arrêt de celui-ci ne tue pas son worker. |
| 16:06 | [Le formulaire de contact change de service](2026-12-22-1606-move-the-contact-form-from-identity-to-community.md) `2dc0988` | Il quitte la gestion des comptes pour les fonctions communautaires, et n'envoie plus d'e-mail pour l'instant. |
| 16:36 | [Retirer une couche inutile](2026-12-22-1636-log-the-contact-form-event-in-its-handler.md) `2ffb1ef` | Une interface pour une seule ligne de journal. |
| 16:38 | [Donner un nom exact au handler du formulaire de contact](2026-12-22-1638-rename-the-contact-form-handler-to.md) `0cc9be2` | Il ne transmet encore rien. |
| 16:53 | [Relever une limite de PhpMD](2026-12-22-1653-raise-phpmds-number-of-children-threshold-to-20.md) `21c1f8e` | De 15 à 20 classes filles. |
| 17:50 | [Construire le jukebox de démonstration depuis un dossier](2026-12-22-1750-build-the-jukebox-fixtures-from-the-song-folders.md) `24116b4` | Un dossier = une catégorie. |
| 18:43 | [Ignorer les morceaux du poste](2026-12-22-1843-ignore-the-local-jukebox-songs.md) `2a6889c` | Git n'en garde que deux. |
| 18:49 | [Ne plus versionner aucun morceau](2026-12-22-1849-stop-versioning-the-jukebox-songs.md) `a282a56` | Ils sont propres à chaque poste. |

### Jeudi 24 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 01:57 | [Renommer la pile `en_develop_v3`](2026-12-24-0157-rename-the-stack-to-en-develop-v3.md) `38f0d5d` | Elle ne sert plus seulement à la boutique. |
| 15:22 | [Suivre le nouveau groupe GitLab](2026-12-24-1522-point-the-ci-image-to-the-en-develop-v3-group.md) `2f55b0b` | L'image de la CI change d'adresse. |
| 17:17 | [Ne lister que les sujets de la catégorie ouverte](2026-12-24-1717-list-only-a-forum-categorys-own-topics-by-default.md) `a50d0f4` | Sans ceux de ses sous-catégories. |
| 18:01 | [Chercher une catégorie par son titre](2026-12-24-1801-search-the-gallery-and-jukebox-categories-by-title.md) `fc38a9d` | Galerie et jukebox. |
| 18:15 | [Chercher un morceau par son titre](2026-12-24-1815-search-the-jukebox-songs-by-title.md) `a13bf27` | Il y en a plus de 1 500. |
| 19:10 | [Chercher un site du portfolio par son titre](2026-12-24-1910-search-the-portfolio-sites-by-title.md) `ab9c07d` | Même recherche. |
| 19:22 | [Laisser un membre illustrer sa proposition](2026-12-24-1922-let-a-member-illustrate-their-own-pending-partner.md) `ca03159` | Seul l'administrateur le pouvait. |
| 19:29 | [Chercher un article par son titre](2026-12-24-1929-search-the-news-articles-by-title.md) `14ecc9a` | En anglais et en français. |
| 20:10 | [Chercher un partenaire par son titre](2026-12-24-2010-search-the-partners-by-title.md) `0dfce74` | Même recherche. |
| 20:23 | [Donner la date du projet dans la liste des sites](2026-12-24-2023-give-the-project-date-in-the-site-list.md) `832fe0c` | L'admin trie dessus. |
| 21:00 | [Chercher un sondage par sa question](2026-12-24-2100-search-the-survey-questions-by-title.md) `49dd651` | Même recherche. |
| 21:58 | [Chercher un sujet du forum par son titre](2026-12-24-2158-search-the-forum-topics-by-title.md) `c2ad7b9` | Même recherche. |

### Vendredi 25 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 18:24 | [Chercher dans le livre d'or](2026-12-25-1824-search-the-signatures-by-author-and-message.md) `28d1ef9` | Auteur et message. |
| 18:33 | [Chercher aussi dans le texte d'un article](2026-12-25-1833-search-the-articles-by-content-and-author.md) `1bb0d0f` | Et par son auteur. |
| 18:59 | [Écrire la recherche une seule fois](2026-12-25-1859-share-the-search-condition-between-the-repositories.md) `f16d270` | Chaque liste avait sa copie. |
| 19:01 | [Chercher dans tous les textes d'un site](2026-12-25-1901-search-every-text-of-the-sites.md) `13a448a` | Description, rôle, technologie, adresse. |
| 19:01 | [Chercher un partenaire par sa description, son adresse ou son propriétaire](2026-12-25-1901-search-the-partners-by-description-url-and-owner.md) `c648afe` | Avec une limite. |
| 19:02 | [Chercher un sondage par ses réponses](2026-12-25-1902-search-the-survey-questions-by-answer.md) `08c90b6` | Et non plus seulement par sa question. |
| 19:02 | [Chercher un sujet par son auteur](2026-12-25-1902-search-the-forum-topics-by-author.md) `76e9848` | Une condition de plus. |
| 19:05 | [Chercher un membre par sa ville ou son métier](2026-12-25-1905-search-the-members-by-city-and-job.md) `8c1892b` | Annulé deux jours plus tard. |
| 19:05 | [Chercher une catégorie par sa description](2026-12-25-1905-search-the-gallery-and-jukebox-categories-by-description.md) `bccbf28` | Galerie et jukebox. |
| 19:06 | [Chercher une catégorie du forum](2026-12-25-1906-search-the-forum-categories.md) `b63ae2f` | L'admin le faisait elle-même. |
| 20:00 | [Donner de vrais titres aux articles de démonstration](2026-12-25-2000-give-the-demo-news-articles-realistic-titles.md) `d627ee2` | Fini le faux latin. |
| 20:09 | [Donner de vrais titres aux sujets du forum](2026-12-25-2009-give-the-demo-forum-topics-realistic-titles.md) `15d3b20` | Selon leur catégorie. |
| 20:12 | [Noter une traduction à faire plus tard](2026-12-25-2012-plan-the-translation-of-the-demo-texts.md) `f01de97` | Documentation seulement. |
| 20:26 | [Ignorer les fichiers de gstack](2026-12-25-2026-ignore-the-local-gstack-files.md) `7656e66` | Un outil du poste. |
| 20:49 | [Tester toute l'Infrastructure](2026-12-25-2049-cover-the-whole-infrastructure-layer.md) `f732906` | La dette de couverture est vide. |
| 20:52 | [Jouer un test oublié](2026-12-25-2052-run-the-validation-translations-test.md) `e3e01f2` | Il n'appartenait à aucune suite. |
| 21:46 | [Une image et un morceau n'ont plus d'auteur](2026-12-25-2146-drop-the-author-of-gallery-images-and-songs.md) `14e7df2` | Une donnée que personne ne lisait disparaît, et avec elle les droits qu'elle décidait. |

### Samedi 26 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 17:45 | [Donner tous les morceaux d'une catégorie](2026-12-26-1745-add-a-route-listing-every-song-of-a-category.md) `d5d579c` | Pour la jouer en entier. |

### Dimanche 27 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 12:46 | [Ne chercher un membre que par son pseudo](2026-12-27-1246-search-members-by-username-only.md) `4813b11` | Les autres résultats semblaient faux. |
| 13:03 | [Vérifier la limite de contacts à l'acceptation](2026-12-27-1303-cap-the-accepted-contacts-when-a-request-is-accepted.md) `099962f` | On pouvait la dépasser. |
| 13:05 | [Laisser accepter une demande ignorée](2026-12-27-1305-let-a-member-accept-a-request-they-ignored.md) `56d708c` | C'était une impasse. |
| 13:18 | [Corriger deux commentaires sur les blocages](2026-12-27-1318-fix-the-deadlock-comments-of-the-member-locks.md) `c6ae49e` | Ils disaient « sans fin ». |
| 13:37 | [Deux déplacements croisés ne se bloquent plus](2026-12-27-1337-fix-a-deadlock-between-crossed-category-moves.md) `4dbe213` | Les compteurs des deux catégories sont toujours corrigés dans le même ordre. |
| 13:51 | [Mettre à jour les règles des contacts](2026-12-27-1351-update-the-contact-rules-in-the-module-table.md) `af53a95` | Une ligne de `AGENTS.md`. |
| 13:51 | [Décrire les vrais blocages du service](2026-12-27-1351-document-the-locks-this-service-really-takes.md) `de55575` | La page venait d'Identity. |
| 14:08 | [Deux limites de contacts au lieu d'une](2026-12-27-1408-limit-contacts-to-200-and-unanswered-requests-to-50.md) `cdf9b99` | On pouvait être empêché de demander un contact par des demandes reçues, jamais choisies. |
| 14:11 | [Supprimer deux sujets à la fois sans blocage](2026-12-27-1411-uncount-the-authors-of-a-deleted-topic-in-a-fixed-order.md) `f08b137` | Les auteurs perdent leurs messages comptés dans un ordre fixe. |
| 14:12 | [Modérer plusieurs sujets sans se gêner](2026-12-27-1412-lock-the-topics-of-a-moderation-batch-in-a-fixed-order.md) `faf08ca` | Un lot est lu verrouillé, et toujours dans le même ordre. |
| 14:20 | [Savoir d'un coup si deux membres se connaissent](2026-12-27-1420-find-the-request-that-links-a-member-to-another-one.md) `199c38f` | Une adresse rend la demande qui les lie, au lieu de faire lire tout le carnet. |
| 14:21 | [Modifier un sujet pendant qu'on le déplace](2026-12-27-1421-read-a-topic-locked-before-editing-or-moving-it.md) `f01eab1` | La lecture est verrouillée, pour que les compteurs des catégories restent justes. |
| 14:28 | [Oublier un auteur sans fausser les compteurs](2026-12-27-1428-read-the-topics-of-a-forgotten-author-locked.md) `092c019` | La dernière lecture sans verrou du forum est corrigée. |
| 14:33 | [Ne plus révéler qu'une demande a été ignorée](2026-12-27-1433-hide-from-its-author-that-a-request-was-ignored.md) `8d65ff7` | L'écran disait « en attente », mais la réponse de l'API disait la vérité. |
| 14:46 | [Des tests qui voient vraiment un verrou manquer](2026-12-27-1446-test-the-locks-and-the-order-of-the-sent-requests.md) `865cbf8` | Chaque règle des contacts a été cassée exprès, pour trouver ce que personne ne surveillait. |
| 15:19 | [Comparer deux identifiants sans tenir compte de la casse](2026-12-27-1519-compare-uuids-regardless-of-case.md) `16fffe3` | Une règle se contournait. |
| 15:20 | [Couper un slug à 128 caractères](2026-12-27-1520-cut-slugs-at-128-characters.md) `d28c995` | Un titre valide répondait 500. |
| 15:42 | [Chaque règle métier porte un nom](2026-12-27-1542-name-every-domain-rule-in-an-assert-method.md) `30f6850` | Un refus ne s'écrit plus au milieu d'une méthode, mais dans une méthode qui dit la règle. |
| 16:19 | [Refuser un compteur de clics négatif](2026-12-27-1619-refuse-a-negative-click-count-when-loading.md) `2e8e420` | Partenaires et sites. |
| 16:48 | [Étendre ces noms aux valeurs à plusieurs champs](2026-12-27-1648-name-the-rules-of-value-objects-with-several-fields.md) `ca13b9d` | `ImageFile`, `SongFile`, `MemberProfile`. |
| 17:02 | [Noter une limite à déplacer plus tard](2026-12-27-1702-plan-the-topic-moderation-batch-limit-in-the-domain.md) `208f161` | Documentation seulement. |
| 17:02 | [Expliquer comment réduire une limite](2026-12-27-1702-document-how-to-tighten-a-value-object-limit.md) `8a7c9a6` | Documentation seulement. |

### Lundi 28 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 17:25 | [Citer une règle métier qui existe encore](2026-12-28-1725-quote-a-business-rule-that-still-exists-in-the-agents-files.md) `1059c02` | Documentation : l'exemple parlait du panier, que ce service n'a pas. |
| 17:47 | [Remplacer les exemples du shop par ceux du service](2026-12-28-1747-replace-the-shop-examples-of-the-docs-with-this-services-own.md) `de35c88` | Documentation : les guides citaient des classes absentes d'ici. |
| 17:54 | [Décrire le vrai cache et les vraies classes du service](2026-12-28-1754-describe-this-services-own-cache-and-classes-in-the-docs.md) `3fed305` | Documentation : la page du cache listait deux lectures d'identity, au lieu des 26 d'ici. |
| 17:59 | [Décrire les événements et les exceptions du service](2026-12-28-1759-describe-this-services-own-events-and-exceptions-in-the-docs.md) `9b44a33` | Documentation : trois pages racontaient encore l'histoire d'identity. |
| 18:27 | [Décrire les réponses de l'API dans le schéma OpenAPI](2026-12-28-1827-describe-the-api-responses-in-the-openapi-schema.md) `b42fe99` | Le front peut comparer ses données de test à l'API réelle. |
| 20:59 | [Couvrir davantage de cas du livre d'or](2026-12-28-2059-cover-more-guestbook-cases-from-the-api-tests.md) `0f889fd` | Tests seulement : l'API du livre d'or passe de 30 à 89 tests. |
| 22:33 | [Refuser les caractères de contrôle dans les requêtes](2026-12-28-2233-refuse-control-characters-in-request-bodies.md) `a6329bd` | Un caractère invisible suffisait à casser une page entière du livre d'or. |
| 22:36 | [Une page démesurée rend une liste vide, et non une erreur 500](2026-12-28-2236-answer-an-empty-list-for-a-page-beyond-any-integer.md) `dae8f0e` | Le calcul du décalage dépassait un entier. |
| 22:38 | [Ignorer un texte illisible dans les paramètres](2026-12-28-2238-ignore-an-unreadable-text-in-the-query-parameters.md) `f01eaf3` | « ?q=%FF » n'est pas du texte valide : l'API répondait 500. |

### Mardi 29 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 12:15 | [Dire qu'un PATCH supprime les traductions absentes](2026-12-29-1215-document-that-a-patch-deletes-omitted-translations.md) `10360bd` | Documentation OpenAPI : envoyer seulement l'anglais efface le français. |
| 12:26 | [Couvrir l'API du portfolio, cas exacts et cas limites](2026-12-29-1226-cover-the-portfolio-api-with-exact-and-edge-cases.md) `2f3d962` | Tests seulement : listes exactes, bornes, images. |
| 12:29 | [Refuser un nombre là où un texte traduit est attendu](2026-12-29-1229-refuse-a-number-where-a-translated-text-is-expected.md) `10abf91` | Le nombre passait la validation, et l'API répondait 500. |
| 12:30 | [Accepter un champ de formulaire envoyé en tableau](2026-12-29-1230-accept-a-multipart-field-sent-as-an-array.md) `a20b6bf` | « champ[clé]=valeur » faisait répondre 500 à l'envoi d'image. |
| 12:31 | [Expliquer pourquoi un titre sans lettre ni chiffre est refusé](2026-12-29-1231-explain-why-a-title-without-letter-or-digit-is-refused.md) `4af3135` | Le message parlait d'un « slug vide », un champ que personne ne saisit. |
| 12:44 | [Couvrir l'API des partenaires, cas exacts et cas limites](2026-12-29-1244-cover-the-partner-api-with-exact-and-edge-cases.md) `c164a4b` | Tests seulement : qui voit quoi, et le changement de propriétaire. |
| 12:50 | [Trier dans l'ordre des champs demandés](2026-12-29-1250-sort-on-several-fields-in-the-order-of-the-request.md) `b547fb3` | Le serveur suivait l'ordre de sa propre liste. |
| 12:52 | [Refuser tout identifiant invalide avec le même message](2026-12-29-1252-refuse-every-invalid-identifier-with-the-same-message.md) `6aff40f` | Certains ressortaient avec « Invalid PartnerOwnerId », le nom d'une classe interne. |
| 12:53 | [Décrire qui peut illustrer et chercher un partenaire](2026-12-29-1253-describe-who-may-illustrate-and-search-a-partner.md) `e21d224` | Documentation : le commentaire de la ressource était incomplet. |
| 13:12 | [Lancer la pipeline avant un merge, pas après](2026-12-29-1312-run-the-pipeline-before-a-merge-not-after-it.md) `1680233` | Une seule pipeline par livraison, celle de la branche. |
| 13:38 | [Couvrir l'API des sondages, cas exacts et cas limites](2026-12-29-1338-cover-the-survey-api-with-exact-and-edge-cases.md) `9ebedf2` | Tests seulement : listes exactes, refus sans effet, un vote compte pour un. |
| 13:39 | [Accepter de nouveau un identifiant « null » pour une nouvelle réponse](2026-12-29-1339-accept-a-null-id-for-a-new-survey-answer-again.md) `36af5c3` | Régression introduite moins d'une heure plus tôt par `6aff40f`. |
| 13:40 | [Décrire ce que cherche la recherche des sondages](2026-12-29-1340-describe-what-the-survey-search-covers.md) `714d407` | Documentation : aussi dans les réponses. |
| 16:07 | [Refuser une réponse de sondage « null »](2026-12-29-1607-refuse-a-null-survey-answer-instead-of-failing.md) `a87b617` | Elle passait la validation, puis faisait répondre 500. |
| 16:08 | [Ignorer un filtre oui/non laissé vide](2026-12-29-1608-ignore-an-empty-boolean-filter-in-the-lists.md) `4846b48` | « ?published= » était lu comme « non publié ». |
| 16:11 | [Nommer le paramètre quand son identifiant est invalide](2026-12-29-1611-name-the-query-parameter-when-its-identifier-is-invalid.md) `abd9ca3` | « Invalid QuestionId » devient « question: This value is not a valid UUID ». |
| 16:40 | [Couvrir l'API de la galerie, cas exacts et cas limites](2026-12-29-1640-cover-the-gallery-api-with-exact-and-edge-cases.md) `2ffc645` | Tests seulement : contenu des listes, envois aux limites, refus sans effet. |
| 16:41 | [Décrire comment les listes de catégories lisent leurs filtres](2026-12-29-1641-describe-how-the-category-lists-read-their-filters.md) `46f8709` | Documentation : un parent mal formé est refusé, pas ignoré. |
| 16:46 | [Lire une catégorie parente quelle que soit la casse](2026-12-29-1646-read-a-parent-category-whatever-the-case-of-its-identifier.md) `e84bc42` | Un identifiant en majuscules ne trouvait aucune sous-catégorie. |
| 16:48 | [Trier les titres sans la casse ni les accents](2026-12-29-1648-sort-titles-without-their-case-nor-their-accents.md) `05d2ad8` | « Éclair » et « zebra » passaient après « Zoo ». |
| 17:04 | [Couvrir l'API du jukebox, cas exacts et cas limites](2026-12-29-1704-cover-the-jukebox-api-with-exact-and-edge-cases.md) `57f7c14` | Tests seulement : d'où vient un titre, fichiers refusés, écoutes. |
| 17:10 | [Refuser un texte de formulaire qui n'est pas en UTF-8](2026-12-29-1710-refuse-a-form-text-that-is-not-encoded-in-utf-8.md) `cd209c1` | Un titre mal encodé atteignait la base, et l'API répondait 500. |
| 17:12 | [Ignorer une étiquette MP3 inutilisable](2026-12-29-1712-ignore-an-mp3-tag-that-cannot-be-a-song-title.md) `ca82d57` | Un titre illisible dans le fichier faisait refuser le morceau, ou répondre 500. |
| 17:13 | [Trier les morceaux sans la casse ni les accents](2026-12-29-1713-sort-songs-without-the-case-nor-the-accents-of-their-title.md) `09d7b3a` | Un morceau n'a pas de slug : il se trie par la fonction de recherche. |
| 17:29 | [Couvrir l'API des membres, cas exacts et cas limites](2026-12-29-1729-cover-the-member-api-with-exact-and-edge-cases.md) `39b8c7b` | Tests seulement : profil, annuaire, bannières. |
| 17:30 | [Ne plus prétendre que les tests d'API prouvent la purge du cache](2026-12-29-1730-stop-claiming-that-the-api-tests-prove-the-cache-purge.md) `5af195c` | Leurs commentaires promettaient plus que ce qu'ils vérifient. |
| 17:34 | [Purger une fiche lue avec un identifiant en majuscules](2026-12-29-1734-purge-a-member-read-with-an-upper-case-identifier.md) `4bd7290` | Une modification restait invisible à cette adresse jusqu'à une heure. |
| 17:35 | [Trier les membres sans la casse ni les accents](2026-12-29-1735-sort-members-without-the-case-nor-the-accents-of-their.md) `c24530c` | « zoe » et « Éric » passaient après tous les pseudos en majuscule. |
| 17:37 | [Accepter les accents et les espaces dans une adresse de site](2026-12-29-1737-accept-accents-and-surrounding-spaces-in-a-site-address.md) `c6a7b5d` | « https://example.com/été » était refusé, alors qu'un navigateur l'ouvre. |
| 17:47 | [Couvrir l'API des contacts, cas exacts et cas limites](2026-12-29-1747-cover-the-contact-api-with-exact-and-edge-cases.md) `40c307d` | Tests seulement : limites de 50 demandes et 200 contacts, refus en français. |
| 17:54 | [Refuser la demande de contact d'un compte supprimé](2026-12-29-1754-refuse-the-contact-request-of-a-deleted-account.md) `cd57975` | Son jeton vit encore quelques minutes, et la demande restait pour toujours. |
| 17:55 | [Ignorer un filtre d'état laissé vide](2026-12-29-1755-ignore-an-empty-state-filter.md) `85af632` | « ?state= » répondait 422, alors que les filtres oui/non ignorent le vide. |
| 18:01 | [Couvrir l'API de la messagerie, cas exacts et cas limites](2026-12-29-1801-cover-the-mailbox-api-with-exact-and-edge-cases.md) `676839a` | Tests seulement : boîtes pleines, huit destinataires, copies supprimées. |
| 18:04 | [Refuser le message d'un compte supprimé](2026-12-29-1804-refuse-the-message-of-a-deleted-account.md) `a330095` | Même défaut que pour les contacts, dans la messagerie. |
| 18:05 | [Compter les messages reçus dans plusieurs états](2026-12-29-1805-count-the-received-messages-in-several-states.md) `3426966` | Le compteur ignorait « ?state[]=… », que la liste comprend. |
| 18:12 | [Couvrir l'API du formulaire de contact, cas exacts et cas limites](2026-12-29-1812-cover-the-contact-form-api-with-exact-and-edge-cases.md) `9daa6b7` | Tests seulement : ils relisent le message laissé dans l'outbox. |
| 18:17 | [Garder le nom et l'objet du formulaire de contact sur une ligne](2026-12-29-1817-keep-the-name-and-subject-of-the-contact-form-on-one-line.md) `2fbf378` | Un retour à la ligne pourrait ajouter un destinataire caché. |
| 18:19 | [Ignorer les espaces autour des champs du formulaire de contact](2026-12-29-1819-ignore-the-spaces-around-the-fields-of-the-contact-form.md) `fbbad82` | « ada@example.com » entouré d'espaces était refusé. |
| 18:28 | [Couvrir l'API des actualités, cas exacts et cas limites](2026-12-29-1828-cover-the-news-api-with-exact-and-edge-cases.md) `1b35580` | Tests seulement : deux langues, publication, articles sans auteur. |
| 18:32 | [Refuser les articles et les commentaires d'un compte supprimé](2026-12-29-1832-refuse-the-articles-and-comments-of-a-deleted-account.md) `f852b13` | Même défaut que pour les contacts et la messagerie. |
| 18:34 | [Ignorer les espaces autour des articles et des commentaires](2026-12-29-1834-ignore-the-spaces-around-the-articles-and-comments.md) `bf4d811` | Le correctif du formulaire de contact, pour les actualités. |
| 18:35 | [Corriger ce que couvre la recherche des articles](2026-12-29-1835-correct-what-the-search-of-the-articles-covers.md) `47bb253` | Documentation : aussi le contenu et le pseudo de l'auteur. |
| 18:43 | [Couvrir l'API du forum, cas exacts et cas limites](2026-12-29-1843-cover-the-forum-api-with-exact-and-edge-cases.md) `8b2c0b3` | Tests seulement : rangs des catégories, modération, compteurs. |
| 18:45 | [Refuser les sujets et les messages d'un compte supprimé](2026-12-29-1845-refuse-the-topics-and-posts-of-a-deleted-account.md) `50cebee` | Le forum recréait en plus le compteur de messages du compte. |
| 18:47 | [Ignorer les espaces autour des textes du forum](2026-12-29-1847-ignore-the-spaces-around-the-forum-texts.md) `a2ced36` | Le même correctif, pour les catégories, les sujets et les messages. |
| 18:48 | [Compter une seule fois un sujet modéré deux fois](2026-12-29-1848-count-a-topic-moderated-twice-only-once.md) `4030cb4` | Le même identifiant en minuscules puis en majuscules passait pour deux sujets. |
| 18:49 | [Corriger ce que couvre la recherche des sujets](2026-12-29-1849-correct-what-the-search-of-the-topics-covers.md) `7787516` | Documentation : aussi le pseudo de l'auteur. |
| 18:54 | [Ignorer les espaces autour des textes de six modules](2026-12-29-1854-ignore-the-spaces-around-the-texts-of-six-modules.md) `8cc5f83` | La fin de la série : livre d'or, sondages, galerie, jukebox, partenaires, sites. |
| 21:27 | [Ne laisser aucun fichier orphelin quand plusieurs sont envoyés à la fois](2026-12-29-2127-leave-no-file-behind-when-several-are-sent-at-once.md) `d606e9f` | Deux envois simultanés remplaçaient la même image ; l'un des nouveaux fichiers restait pour toujours. |

### Mercredi 30 décembre 2026

| Heure | Commit | Ce qu'il change |
|---|---|---|
| 19:37 | [Trouver « cœur » en tapant « coeur »](2026-12-30-1937-find-and-oe-with-either-spelling.md) `584521f` | Et l'inverse, dans toutes les recherches. |
