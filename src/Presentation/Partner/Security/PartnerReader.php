<?php

declare(strict_types=1);

namespace App\Presentation\Partner\Security;

use App\Application\Partner\ReadModel\PartnerItem;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui lit les partenaires, ou en illustre un : un visiteur anonyme, un membre ou un administrateur.
 *
 * Les cas d'usage décident de ce qu'il **voit** (`Partner::isVisibleTo()`) ; il ne s'agit ici que
 * de leur dire qui il est, et de choisir les champs que le presenter lui montre.
 */
final readonly class PartnerReader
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

    /**
     * Le propriétaire doit savoir si son partenaire est encore en attente ; les autres membres ne
     * reçoivent que des partenaires publiés, le champ ne leur apprendrait rien.
     */
    public function seesPublicationOf(PartnerItem $partner): bool
    {
        return $this->isAdministrator()
            || (null !== $partner->ownerId && $partner->ownerId === $this->userAccountId());
    }
}
