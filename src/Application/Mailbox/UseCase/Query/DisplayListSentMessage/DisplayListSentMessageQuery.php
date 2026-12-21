<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayListSentMessage;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Une page des messages envoyés par un membre, du plus récent au plus ancien. Pas de cache
 * (`DisplayListReceivedMessageQuery`).
 */
final readonly class DisplayListSentMessageQuery implements QueryInterface
{
    /**
     * @param string $memberId compte du membre (le `sub` du JWT)
     */
    public function __construct(
        public string $memberId,
        public ?string $page = null,
        public ?string $itemsPerPage = null,
    ) {
    }
}
