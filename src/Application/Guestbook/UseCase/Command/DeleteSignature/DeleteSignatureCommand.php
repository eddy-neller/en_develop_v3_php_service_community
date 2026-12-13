<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Command\DeleteSignature;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteSignatureCommand implements CommandInterface
{
    public function __construct(
        public string $signatureId,
    ) {
    }
}
