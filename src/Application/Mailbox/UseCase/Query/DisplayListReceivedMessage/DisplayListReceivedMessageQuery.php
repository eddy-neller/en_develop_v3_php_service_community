<?php

declare(strict_types=1);

namespace App\Application\Mailbox\UseCase\Query\DisplayListReceivedMessage;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Une page de la boîte de réception d'un membre, de la copie la plus récente à la plus ancienne.
 *
 * Pas de cache, pour aucune lecture de la messagerie : chacune n'est faite que pour un membre, et il
 * veut voir aussitôt le message qui vient d'arriver ou l'état qu'il vient de changer.
 */
final readonly class DisplayListReceivedMessageQuery implements QueryInterface
{
    /**
     * @param string       $memberId compte du membre (le `sub` du JWT)
     * @param list<string> $states   `unread`, `read`, `archived` ou `deleted`, l'un ou plusieurs ;
     *                               aucun pour tous les états
     */
    public function __construct(
        public string $memberId,
        public array $states = [],
        public ?string $page = null,
        public ?string $itemsPerPage = null,
    ) {
    }
}
