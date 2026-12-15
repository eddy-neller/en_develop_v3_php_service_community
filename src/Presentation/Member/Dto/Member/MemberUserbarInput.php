<?php

declare(strict_types=1);

namespace App\Presentation\Member\Dto\Member;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Format, poids et dimensions sont vérifiés par `MemberUserbarValidatorInterface`, dans le cas
 * d'usage : ici, seulement la présence du fichier.
 */
final class MemberUserbarInput
{
    #[Groups(['community_member:write'])]
    #[Assert\NotNull(message: 'Please upload a userbar.')]
    public ?UploadedFile $userbarFile = null;
}
