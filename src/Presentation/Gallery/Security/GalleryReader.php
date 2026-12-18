<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\Security;

use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui agit sur la galerie : un visiteur, un modérateur ou un administrateur. Les cas d'usage
 * décident de ce qu'il peut retoucher (`Image::assertEditableBy()`) ; il ne s'agit ici que de leur
 * dire qui il est, et de choisir les champs que le presenter lui montre.
 */
final readonly class GalleryReader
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

    public function isAdministrator(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }
}
