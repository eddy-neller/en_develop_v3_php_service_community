<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplaySentMessage;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Un message envoyé, pour son seul auteur. Pas de cache (`DisplayListReceivedMessageQuery`).
 */
final readonly class DisplaySentMessageQuery implements QueryInterface
{
    /**
     * @param string $viewerId compte du lecteur (le `sub` du JWT)
     */
    public function __construct(
        public string $messageId,
        public string $viewerId,
    ) {
    }
}
