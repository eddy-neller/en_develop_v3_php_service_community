<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\ValueObject;

use App\Domain\SharedKernel\ValueObject\Uuid;

/**
 * Identifiant de la copie d'un message dans la boîte d'un destinataire.
 */
final readonly class ReceivedMessageId
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function fromString(string $value): self
    {
        return new self(Uuid::fromString($value, 'ReceivedMessageId'));
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }

    public function toString(): string
    {
        return $this->value->toString();
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }
}
