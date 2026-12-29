<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayReceivedMessageCount;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Combien de copies une boîte contient, dans certains états ou dans tous — le badge « 3 non lus » de l'en-tête.
 * Pas de cache (`DisplayListReceivedMessageQuery`).
 */
final readonly class DisplayReceivedMessageCountQuery implements QueryInterface
{
    /**
     * @param string       $memberId compte du membre (le `sub` du JWT)
     * @param list<string> $states   `unread`, `read`, `archived` ou `deleted`, l'un ou plusieurs ;
     *                               aucun pour tous les états
     */
    public function __construct(
        public string $memberId,
        public array $states = [],
    ) {
    }
}
