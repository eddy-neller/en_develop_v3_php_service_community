<?php

declare(strict_types=1);

namespace App\Application\Mailbox\ReadModel;

/**
 * Un auteur ou un destinataire, tel que le montre le module Member.
 */
final readonly class MailboxMember
{
    /**
     * @param string|null $username `null` tant que le pseudo n'est pas arrivé par le bus
     */
    public function __construct(
        public string $userAccountId,
        public ?string $username,
    ) {
    }
}
