<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Url;

/**
 * Une adresse dont chaque lettre ou chiffre hors ASCII est remplacé par un `a`, pour la **vérifier** :
 * `filter_var()` ne connaît que l'ASCII et refuse `https://example.com/été`, qu'un navigateur ouvre.
 * C'est l'adresse d'origine qui se garde.
 *
 * Seulement les lettres et les chiffres : un espace insécable ou un caractère invisible reste, et fait
 * refuser l'adresse.
 */
final readonly class AsciiUrl
{
    private const string FOREIGN_LETTER = '/(?![\x00-\x7F])[\p{L}\p{M}\p{N}]/u';

    public static function of(string $url): string
    {
        // `null` quand le texte n'est pas en UTF-8 : il est rendu tel quel, et sera refusé.
        return preg_replace(self::FOREIGN_LETTER, 'a', $url) ?? $url;
    }
}
