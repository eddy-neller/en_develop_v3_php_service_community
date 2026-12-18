<?php

declare(strict_types=1);

namespace App\Presentation\Survey\Security;

use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui lit les sondages : un visiteur, un membre ou un administrateur. Seul ce dernier voit les
 * questions non publiées ; les cas d'usage en décident (`Question::isVisibleTo()`), il ne s'agit ici
 * que de leur dire qui lit.
 */
final readonly class SurveyReader
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function isAdministrator(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }
}
