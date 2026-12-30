# Préparer des erreurs traduisibles

> `063ecf1` · *Keep the template and values of a domain exception message*
> mardi 22 décembre 2026, 13:27 · 48 fichiers, +171 −88

## En bref

Une erreur comme « Vous ne pouvez pas avoir plus de 50 contacts » mélange un texte et un nombre. Pour la traduire, il faut retrouver la
phrase dans un dictionnaire. Or, avec 50 ou avec 200, ce n'est plus la même phrase :

```text
Avant   "…more than 50 contacts…"       aucune clé fixe : introuvable dans un dictionnaire
Après   "…more than %limit% contacts…"  + { %limit% : 50 }   une clé, des valeurs à part
```

Rien n'est encore traduit. Ce commit rend la chose possible **sans changer un seul message**.

## Fichier par fichier

### `DomainException.php`

La base de toutes les erreurs métier. Elle reçoit le modèle et ses valeurs, et sait rendre trois choses :

| Méthode | Rend |
|---|---|
| `getMessage()` | la phrase complète, comme avant |
| `getMessageTemplate()` | le modèle, qui servira de clé |
| `getMessageParameters()` | les valeurs |

Le remplacement se fait ici, avec `strtr`, une fonction de PHP. Le domaine n'apprend rien de la traduction : il n'a pas le droit de
connaître Symfony.

La forme `%limit%` n'est pas choisie au hasard : c'est celle que le traducteur de Symfony attend. Le même modèle servira des deux côtés.

### Les 88 constructions d'erreurs

Un remplacement répété dans tous les modules :

```php
// avant
new self(sprintf('…at least %d characters long.', $min));
// après
new self('…at least %min% characters long.', parameters: ['%min%' => $min]);
```

Un gain au passage : `%min%` dit ce qu'il représente, là où `%d` ne disait que « un nombre ».

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| sans valeur | le message est son propre modèle |
| avec valeurs | phrase complète, modèle et valeurs, chacun à sa place |
| `testAFactoryKeepsTheTemplateOfItsMessage` | une vraie erreur du projet suit bien la forme |

Les autres tests n'ont **pas** changé. Ils vérifient les phrases anglaises exactes ; c'est la meilleure preuve que rien n'a bougé pour
l'extérieur.

## Le piège

Écrire de nouveau `sprintf()` dans une erreur fonctionnerait, mais elle resterait en anglais, sans avertissement. Je n'ai pas vu dans
ce commit de contrôle qui l'interdise.

---

[← précédent](2026-12-22-1120-stop-grumphp-from-waiting-for-an-answer-on-a-fixable-failure.md) · [index](README.md) · [suivant →](2026-12-22-1327-translate-the-detail-of-a-domain-error-into-the-request.md)
