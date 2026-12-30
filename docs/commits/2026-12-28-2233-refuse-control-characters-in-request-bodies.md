# Refuser les caractères de contrôle dans les requêtes

> `a6329bd` · *Refuse control characters in request bodies*
> lundi 28 décembre 2026, 22:33 · 9 fichiers, +202 −2 · sur `main`

## En bref

PostgreSQL coupe un texte à son premier caractère nul (`\0`), **sans erreur**. N'importe quel visiteur pouvait
donc faire ceci :

```text
auteur « E\0ddy »   → validation : 5 caractères, accepté
                    → PostgreSQL enregistre « E »
relecture           → « E » est trop court pour le Value Object → exception
                    → toute page de la liste qui contient cette signature répond 422
```

Une signature anonyme rendait ainsi une page illisible pour tout le monde, jusqu'à ce que quelqu'un corrige la
base à la main.

## Fichier par fichier

### `src/Infrastructure/ApiPlatform/Encoder/ControlCharacterGuard.php` *(nouveau)*

La règle : parcourir tout le corps décodé, imbrications comprises, et refuser un texte qui contient un
caractère de contrôle. Tabulation et retours à la ligne restent permis.

**Pourquoi à l'entrée, et pas dans chaque Value Object ?** Aucun champ, présent ou futur, ne peut être
oublié. Et un texte *déjà stocké* avec un tel caractère reste lisible : dans un Value Object, la règle
aurait fait échouer sa relecture.

### `src/Infrastructure/ApiPlatform/Encoder/ControlCharacterSafeJsonEncoder.php` *(nouveau)*

Il décore l'encodeur JSON de Symfony (`#[AsDecorator]`) et appelle la garde après le décodage. L'écriture
des réponses n'est pas touchée.

### `src/Infrastructure/ApiPlatform/Encoder/MultipartDecoder.php`

Les corps `multipart` ne passent pas par le JSON de Symfony : la garde y est appelée aussi. Les fichiers
joints en sont exclus, leur contenu est binaire.

### Les autres

`InvalidTextException.php` *(nouveau)* et sa traduction : la réponse est un 422, dans la langue de la requête.
`src/Presentation/AGENTS.md` précise qu'il n'y a **rien** à ajouter dans un DTO ni dans un Value Object.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testDecodeRefusesAControlCharacter` | caractère nul, échappement, suppression, texte imbriqué, texte seul |
| `testDecodeKeepsLineBreaksTabsAndEveryOtherText` | témoin : retours à la ligne, tabulations, accents et émojis passent |
| `testEncodeRefusesNothing` | un texte déjà stocké avec un tel caractère reste lisible |
| `SignatureTest`, « With a null character » | le scénario ci-dessus, par l'API |

---

[← précédent](2026-12-28-2059-cover-more-guestbook-cases-from-the-api-tests.md) · [index](README.md) · [suivant →](2026-12-28-2236-answer-an-empty-list-for-a-page-beyond-any-integer.md)
