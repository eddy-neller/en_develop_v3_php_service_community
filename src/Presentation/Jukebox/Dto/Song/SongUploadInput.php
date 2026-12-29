<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\Dto\Song;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule la présence du fichier est vérifiée ici : format, poids et durée relèvent du
 * `SongAudioReaderInterface`, qui relit le contenu ; le titre, du domaine (`SongTitle`).
 */
final class SongUploadInput
{
    #[Groups(['jukebox_song:write'])]
    #[Assert\NotNull(message: 'Please upload an audio file.')]
    public ?UploadedFile $songFile = null;

    #[Groups(['jukebox_song:write'])]
    #[Assert\NotBlank(message: 'Please choose a category.')]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $categoryId = null;

    /** Facultatif : vide ou absent, le titre vient des tags du MP3 s'ils conviennent, sinon du nom du fichier. */
    #[Groups(['jukebox_song:write'])]
    public ?string $title = null;
}
