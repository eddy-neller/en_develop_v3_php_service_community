<?php

declare(strict_types=1);

namespace App\Domain\Member\ValueObject;

use App\Domain\Member\Exception\InvalidMemberUsernameException;

/**
 * Pseudo du membre, **recopié** de `service_identity`, qui en reste propriétaire.
 *
 * Les règles de ce VO sont volontairement plus larges que celles de l'émetteur (2 à 20 caractères
 * aujourd'hui) : ce service ne fait que recevoir un pseudo déjà validé. Le refuser parce que
 * l'émetteur a élargi ses règles bloquerait le provisionnement d'un membre pour un fait parfaitement
 * valide. Seuls le vide et un plafond de stockage sont vérifiés.
 */
final readonly class MemberUsername
{
    public const int MAX_LENGTH = 100;

    private function __construct(
        private string $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        $normalized = trim($value);

        if ('' === $normalized) {
            throw InvalidMemberUsernameException::empty();
        }

        if (mb_strlen($normalized) > self::MAX_LENGTH) {
            throw InvalidMemberUsernameException::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
