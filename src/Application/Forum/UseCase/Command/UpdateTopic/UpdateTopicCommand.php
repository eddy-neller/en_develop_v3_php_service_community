<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\UpdateTopic;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé.
 */
final readonly class UpdateTopicCommand implements CommandInterface
{
    /**
     * @param string|null $editorId    compte qui corrige, `null` pour un appel sans compte
     * @param bool        $isModerator vrai pour un modérateur : il corrige tous les sujets
     * @param string|null $content     le message initial
     */
    public function __construct(
        public string $topicId,
        public ?string $editorId,
        public bool $isModerator,
        public ?string $title = null,
        public ?string $content = null,
    ) {
    }
}
