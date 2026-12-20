<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayContact;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Une demande seule, pour l'un de ses deux membres.
 *
 * Pas de cache, pour aucune lecture du carnet : chacune n'est faite que pour un membre, et il veut voir
 * aussitôt la réponse qu'il vient de donner ou de recevoir.
 */
final readonly class DisplayContactQuery implements QueryInterface
{
    /**
     * @param string $viewerId compte du lecteur (le `sub` du JWT)
     */
    public function __construct(
        public string $contactId,
        public string $viewerId,
    ) {
    }
}
