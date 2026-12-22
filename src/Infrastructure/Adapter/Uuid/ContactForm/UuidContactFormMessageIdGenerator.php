<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Uuid\ContactForm;

use App\Application\ContactForm\Port\ContactFormMessageIdGeneratorInterface;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;

final readonly class UuidContactFormMessageIdGenerator implements ContactFormMessageIdGeneratorInterface
{
    public function __construct(
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): ContactFormMessageId
    {
        return ContactFormMessageId::fromString($this->uuidGenerator->generate());
    }
}
