<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\DeleteContact;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteContactCommand implements CommandInterface
{
    /**
     * @param string $memberId compte du membre qui retire la demande ou rompt le contact (le `sub` du JWT)
     */
    public function __construct(
        public string $contactId,
        public string $memberId,
    ) {
    }
}
