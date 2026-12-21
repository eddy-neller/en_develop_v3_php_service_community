<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayReceivedMessage;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Une copie reçue, pour son seul destinataire. La lire ne la marque pas lue : c'est un `PATCH`, comme
 * dans l'API en_develop_v2. Pas de cache (`DisplayListReceivedMessageQuery`).
 */
final readonly class DisplayReceivedMessageQuery implements QueryInterface
{
    /**
     * @param string $viewerId compte du lecteur (le `sub` du JWT)
     */
    public function __construct(
        public string $receivedMessageId,
        public string $viewerId,
    ) {
    }
}
