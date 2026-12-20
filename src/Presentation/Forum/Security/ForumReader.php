<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Security;

use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui écrit dans le forum : un membre, un modérateur ou l'administrateur (modérateur aussi, par la
 * hiérarchie des rôles).
 *
 * Les cas d'usage décident de ce qu'il **peut** (`Topic::assertEditableBy()`,
 * `Post::assertEditableBy()`) ; il ne s'agit ici que de leur dire qui il est.
 */
final readonly class ForumReader
{
    public function __construct(
        private Security $security,
    ) {
    }

    /**
     * Le `sub` du JWT, ou `null` pour un visiteur anonyme.
     */
    public function userAccountId(): ?string
    {
        return $this->security->getUser()?->getUserIdentifier();
    }

    public function isModerator(): bool
    {
        return $this->security->isGranted('ROLE_MODERATEUR');
    }
}
