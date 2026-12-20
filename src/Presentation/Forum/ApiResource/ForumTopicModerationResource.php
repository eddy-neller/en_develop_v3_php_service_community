<?php

declare(strict_types=1);

namespace App\Presentation\Forum\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Forum\Dto\Topic\TopicModerationInput;
use App\Presentation\Forum\State\Topic\TopicModerationProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * La modération en lot : une action (ouvrir, fermer, épingler, désépingler) pour plusieurs sujets.
 * Sa réponse n'a pas la forme d'un sujet, d'où sa propre ressource (`src/Presentation/AGENTS.md`,
 * « la ressource est la réponse »).
 */
#[ApiResource(
    shortName: 'ForumTopicModeration',
    operations: [
        new Post(
            uriTemplate: '/forum/topics/moderate',
            status: 200,
            openapi: new Model\Operation(
                summary: 'Opens, closes, pins or unpins several topics at once',
                description: 'All or nothing: one unknown topic and none changes (404). A topic already in the requested state counts too.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: TopicModerationInput::class,
            name: 'community-forum-topics-moderate',
            processor: TopicModerationProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ForumTopicModerationResource
{
    #[Groups(['forum_topic_moderation:read'])]
    public int $count;

    /**
     * Les sujets demandés, dans l'ordre de la demande, tels qu'ils sont après l'action.
     *
     * @var list<ForumTopicResource>
     */
    #[Groups(['forum_topic_moderation:read'])]
    public array $topics = [];
}
