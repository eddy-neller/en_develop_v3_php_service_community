<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\ModerateSignature;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé.
 */
final readonly class ModerateSignatureCommand implements CommandInterface
{
    public function __construct(
        public string $signatureId,
        public ?string $author,
        public ?string $message,
    ) {
    }
}
