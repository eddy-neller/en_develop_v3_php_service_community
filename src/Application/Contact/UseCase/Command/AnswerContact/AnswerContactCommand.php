<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Command\AnswerContact;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class AnswerContactCommand implements CommandInterface
{
    /**
     * @param string $memberId compte du membre qui répond (le `sub` du JWT)
     * @param string $answer   `accepted` ou `ignored`
     */
    public function __construct(
        public string $contactId,
        public string $memberId,
        public string $answer,
    ) {
    }
}
