<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

/**
 * Le résultat d'une modération en lot : les sujets demandés, dans l'ordre de la demande, tels
 * qu'ils sont après l'action. Ceux qui y étaient déjà comptent aussi.
 */
final readonly class ModeratedTopics
{
    /**
     * @param list<TopicItem> $topics
     */
    public function __construct(
        public int $count,
        public array $topics,
    ) {
    }
}
