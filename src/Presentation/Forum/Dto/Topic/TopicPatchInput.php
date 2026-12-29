<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Topic;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un champ absent ne change rien.
 */
final class TopicPatchInput
{
    #[Groups(['forum_topic:write'])]
    #[Assert\Length(
        min: 5,
        max: 80,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public ?string $title = null;

    /** Le message initial. */
    #[Groups(['forum_topic:write'])]
    #[Assert\Length(
        min: 5,
        max: 1000,
        normalizer: 'trim',
        minMessage: 'The content must be at least {{ limit }} characters long.',
        maxMessage: 'The content must be at most {{ limit }} characters long.'
    )]
    public ?string $content = null;
}
