<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayContactWithMember;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * La demande qui lie le lecteur à un autre membre, quel qu'en soit le sens et l'état. Le profil d'un
 * membre s'en sert pour savoir quoi proposer, sans lire tout le carnet. Pas de cache
 * (`DisplayContactQuery`).
 */
final readonly class DisplayContactWithMemberQuery implements QueryInterface
{
    /**
     * @param string $viewerId compte du lecteur (le `sub` du JWT)
     * @param string $memberId compte de l'autre membre
     */
    public function __construct(
        public string $viewerId,
        public string $memberId,
    ) {
    }
}
