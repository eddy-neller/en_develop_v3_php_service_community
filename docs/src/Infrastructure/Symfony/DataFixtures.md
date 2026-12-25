# Les fixtures de dev

`make fixtures` remplit la base de dev avec des contenus de démonstration écrits par Faker. Les règles
à suivre pour en écrire une sont dans [`src/Infrastructure/AGENTS.md`](../../../../src/Infrastructure/AGENTS.md),
« Fixtures » ; les images sont décrites dans [`docs/image_storage.md`](../../../image_storage.md).

### À traiter plus tard : traduire les textes de démonstration

**Décidé le 2026-12-25, pas encore fait.** Trois champs de démonstration existent en anglais et en
français : le titre et le contenu d'un article (`NewsFixtures`), la description d'un partenaire
(`PartnerFixtures`). Faker ne sait pas traduire :

- les deux textes longs sont tirés séparément dans chaque langue (`realText()`), sans aucun rapport
  entre eux : changer la langue du site affiche un autre texte, et non sa traduction ;
- les titres se correspondent, mais parce que `NewsFixtures::TITLES` porte chaque modèle dans les
  deux langues, en dur.

**La cible.** Faker n'écrit que l'anglais, et un traducteur automatique en tire le français pendant
le chargement. Les modèles français de `TITLES` disparaissent. La traduction sera fidèle au sens,
parfois maladroite : c'est accepté pour des données de démonstration.

**L'outil**, à confirmer au moment de s'y mettre :

| Option | Pour | Contre |
|---|---|---|
| **LibreTranslate**, un conteneur de l'override (recommandé) | ni compte, ni clé, ni quota ; un clone neuf fonctionne tout seul | modèles à télécharger au premier démarrage, traduction moins fine |
| DeepL, en ligne | meilleure traduction attendue | un compte, une clé par poste, un quota mensuel (à vérifier) |

Un chargement traduit environ 35 000 caractères (15 articles, 15 partenaires), et tout est à
retraduire à chaque fois, puisque Faker tire de nouveaux textes.

**Par où commencer.**

1. Lancer LibreTranslate à part, limité à l'anglais et au français (`LT_LOAD_ONLY=en,fr`), et mesurer
   la taille de l'image, la mémoire prise et la durée pour 35 000 caractères. Un résultat trop lourd
   ou trop lent ramène à DeepL.
2. Ajouter le conteneur à `docker-compose.override.yaml`, sur le réseau par défaut de la stack comme
   `s3`, jamais sur `edge` ni `bus`, avec une version figée.
3. Écrire le client à côté de `PicsumImages` (`DataFixtures/dev/Shared/`), et le brancher dans les
   deux fixtures.

**À respecter.**

- Un traducteur injoignable ne fait pas échouer `make fixtures` : le texte anglais sert dans les deux
  langues et un avertissement le dit, comme pour les images de picsum.
- `make up` et `/health` ne l'attendent pas, premier téléchargement des modèles compris.
- Une fixture ne passe pas par les Value Objects : le français, souvent plus long que l'anglais, doit
  être vérifié contre les bornes du Domain (`ArticleTitle::MAX_LENGTH`, 100 caractères, par exemple).

Rien ne presse : seul le confort de la démonstration bilingue est en jeu.
