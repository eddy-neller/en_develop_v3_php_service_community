<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Encoder;

use App\Domain\SharedKernel\Exception\InvalidTextException;

/**
 * Refuse tout corps de requête dont un texte n'est pas en UTF-8, ou porte un caractère de contrôle,
 * tabulation et retours à la ligne exceptés.
 *
 * Le caractère nul est celui qui coûte : PostgreSQL coupe le texte à cet endroit sans erreur. Une
 * signature de l'auteur `E\0ddy` était acceptée, stockée `E`, puis refusée par son Value Object à
 * chaque relecture : toute page de la liste qui la contenait répondait 422.
 *
 * Un texte mal encodé, lui, ne peut venir que d'un formulaire : le JSON est refusé avant, à la lecture.
 * PostgreSQL le refuse à l'écriture, et la réponse était une erreur 500.
 *
 * Contrôlé à l'entrée plutôt que dans chaque Value Object : aucun champ, présent ou futur, n'y
 * échappe, et un texte déjà stocké reste lisible.
 */
final readonly class ControlCharacterGuard
{
    private const string CONTROL_CHARACTERS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    /**
     * @throws InvalidTextException
     */
    public static function check(mixed $decoded): void
    {
        $values = [$decoded];

        array_walk_recursive($values, static function (mixed $value): void {
            if (!is_string($value)) {
                return;
            }

            if (!mb_check_encoding($value, 'UTF-8')) {
                throw InvalidTextException::notUtf8();
            }

            if (1 === preg_match(self::CONTROL_CHARACTERS, $value)) {
                throw InvalidTextException::controlCharacter();
            }
        });
    }
}
