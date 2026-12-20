<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayReceivedContactCount;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Combien de demandes attendent la réponse du membre : la pastille du menu. Pas de cache
 * (`DisplayContactQuery`).
 */
final readonly class DisplayReceivedContactCountQuery implements QueryInterface
{
    /**
     * @param string $memberId compte du membre (le `sub` du JWT)
     */
    public function __construct(
        public string $memberId,
    ) {
    }
}
