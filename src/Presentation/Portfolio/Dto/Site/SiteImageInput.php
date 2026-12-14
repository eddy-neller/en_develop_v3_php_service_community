<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\Dto\Site;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule la présence du fichier est vérifiée ici : type, poids et dimensions relèvent du
 * `SiteImageValidatorInterface`, qui relit le contenu.
 */
final class SiteImageInput
{
    #[Groups(['portfolio_site:write'])]
    #[Assert\NotNull(message: 'Please upload an image.')]
    public ?UploadedFile $imageFile = null;
}
