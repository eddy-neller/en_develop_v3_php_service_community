<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\Dto\Image;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule la présence du fichier est vérifiée ici : type, poids et dimensions relèvent du
 * `GalleryImageValidatorInterface`, qui relit le contenu.
 */
final class ImageUploadInput
{
    #[Groups(['gallery_image:write'])]
    #[Assert\NotNull(message: 'Please upload an image.')]
    public ?UploadedFile $imageFile = null;

    #[Groups(['gallery_image:write'])]
    #[Assert\NotBlank(message: 'Please choose a category.')]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $categoryId = null;
}
