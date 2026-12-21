<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\Security;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Le membre qui consulte sa messagerie : le porteur du jeton, dont l'identifiant est le `sub`
 * (`JwtAuthenticatedUser::getUserIdentifier()`). Sa messagerie n'existe que pour lui ; les cas d'usage
 * décident de ce qu'il y voit et de ce qu'il y peut.
 *
 * `AccessDeniedException` laisse le firewall répondre 401 à un anonyme, par l'entry point JWT ; la
 * règle `security` de chaque opération l'a déjà écarté, ceci n'est qu'un filet.
 */
final readonly class CurrentMember
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function userAccountId(): string
    {
        $user = $this->security->getUser();

        if (!$user instanceof UserInterface) {
            throw new AccessDeniedException('Authentication required.');
        }

        return $user->getUserIdentifier();
    }
}
