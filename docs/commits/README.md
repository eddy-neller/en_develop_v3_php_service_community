# Commits expliqués — service_community

Un fichier par commit : le problème de départ, ce qui change fichier par fichier, ce que les tests
prouvent, et le piège à connaître. À lire dans l'ordre : beaucoup de commits s'appuient sur le précédent.

Chaque page décrit le code **au moment du commit**. Pour l'état actuel, le code et `AGENTS.md` font foi.

## Semaine du 28 décembre 2026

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
