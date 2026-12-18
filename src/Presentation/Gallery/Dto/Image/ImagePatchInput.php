<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\Dto\Image;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule la catégorie d'une image se change : le fichier se remplace par sa propre route.
 */
final class ImagePatchInput
{
    #[Groups(['gallery_image:write'])]
    #[Assert\NotBlank(message: 'Please choose a category.')]
    #[Assert\Uuid]
    public ?string $categoryId = null;
}
