<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Topic;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class TopicMoveInput
{
    /** Racine ou sous-catégorie. */
    #[Groups(['forum_topic:write'])]
    #[Assert\NotBlank]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public string $categoryId;
}
