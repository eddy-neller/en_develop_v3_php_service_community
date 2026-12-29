<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\Dto\Song;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Le titre et la catégorie d'un morceau ; un champ absent ou `null` ne change pas. Le fichier se
 * remplace par sa propre route. Le titre est validé par le domaine (`SongTitle`), qui le relit nettoyé.
 */
final class SongPatchInput
{
    #[Groups(['jukebox_song:write'])]
    public ?string $title = null;

    #[Groups(['jukebox_song:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $categoryId = null;
}
