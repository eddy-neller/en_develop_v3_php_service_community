<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Combien de copies une boîte contient, dans un état ou dans tous — le badge « 3 non lus » de l'en-tête.
 * Pas de cache (`DisplayListReceivedMessageQuery`).
 */
final readonly class DisplayReceivedMessageCountQuery implements QueryInterface
{
    /**
     * @param string      $memberId compte du membre (le `sub` du JWT)
     * @param string|null $state    `unread`, `read`, `archived` ou `deleted` ; tous sans lui
     */
    public function __construct(
        public string $memberId,
        public ?string $state = null,
    ) {
    }
}
