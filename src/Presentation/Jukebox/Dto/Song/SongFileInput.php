<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\Dto\Song;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class SongFileInput
{
    #[Groups(['jukebox_song:write'])]
    #[Assert\NotNull(message: 'Please upload an audio file.')]
    public ?UploadedFile $songFile = null;
}
