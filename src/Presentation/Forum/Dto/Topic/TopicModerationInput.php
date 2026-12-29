<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Topic;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une action pour plusieurs sujets. Les actions sont celles de `TopicModeration` ; elles sont
 * validées ici, pour qu'une faute de frappe soit un 422 et non une erreur du cas d'usage.
 */
final class TopicModerationInput
{
    public const array ACTIONS = ['open', 'close', 'pin', 'unpin'];

    #[Groups(['forum_topic_moderation:write'])]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: self::ACTIONS, message: 'The action must be one of: open, close, pin, unpin.')]
    public string $action;

    /**
     * @var list<string>
     */
    #[Groups(['forum_topic_moderation:write'])]
    #[Assert\Count(min: 1, max: 100)]
    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)])]
    public array $topics = [];
}
