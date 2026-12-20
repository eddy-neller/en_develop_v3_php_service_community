<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\RequestContact;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RequestContactCommand implements CommandInterface
{
    /**
     * @param string $requesterId compte du membre qui demande (le `sub` du JWT)
     * @param string $recipientId compte du membre à qui il demande
     */
    public function __construct(
        public string $requesterId,
        public string $recipientId,
    ) {
    }
}
