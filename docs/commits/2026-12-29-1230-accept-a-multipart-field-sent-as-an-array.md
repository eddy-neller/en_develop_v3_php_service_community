# Accepter un champ de formulaire envoyé en tableau

> `a20b6bf` · *Accept a multipart field sent as an array*
> mardi 29 décembre 2026, 12:30 · 3 fichiers, +34 −3 · sur `main`

## En bref

Un formulaire `multipart/form-data` peut envoyer un champ sous la forme `titre[fr]=Bonjour`. PHP en fait
lui-même un tableau. Or le décodeur n'attendait que des textes (`static function (string $element)`) :
avec un tableau, PHP levait une `TypeError`, et l'API répondait **500**.

## Le changement : `src/Infrastructure/ApiPlatform/Encoder/MultipartDecoder.php`

```php
$fields = array_map(static function (mixed $element): mixed {
    if (!is_string($element)) {
        return $element;      // PHP en a déjà fait un tableau : rien à décoder
    }
    // … décodage JSON du texte, comme avant
```

Le tableau passe tel quel, et c'est la validation habituelle qui répond.

Le contrôle des caractères invisibles (`a6329bd`) s'applique toujours : il descend dans les tableaux.

## Les tests

| Test | Ce qu'il prouve |
|---|---|
| `testDecodeKeepsAFieldSentAsAnArray` | le tableau ressort identique, même si l'une de ses valeurs ressemble à du JSON |
| « field sent as an array », dans les refus | un caractère invisible caché dans le tableau est encore refusé |
| `testPostImageIgnoresAnUnknownFieldSentAsAnArray` | un champ inconnu n'empêche plus l'envoi d'une image |

---

[← précédent](2026-12-29-1229-refuse-a-number-where-a-translated-text-is-expected.md) · [index](README.md) · [suivant →](2026-12-29-1231-explain-why-a-title-without-letter-or-digit-is-refused.md)
