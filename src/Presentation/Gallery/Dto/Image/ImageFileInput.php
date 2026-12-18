<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\Dto\Image;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class ImageFileInput
{
    #[Groups(['gallery_image:write'])]
    #[Assert\NotNull(message: 'Please upload an image.')]
    public ?UploadedFile $imageFile = null;
}
