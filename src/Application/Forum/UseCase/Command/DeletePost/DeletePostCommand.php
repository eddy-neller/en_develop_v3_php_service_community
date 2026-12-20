<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\DeletePost;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeletePostCommand implements CommandInterface
{
    /**
     * @param string|null $editorId    compte qui supprime, `null` pour un appel sans compte
     * @param bool        $isModerator vrai pour un modérateur : il supprime tous les messages
     */
    public function __construct(
        public string $postId,
        public ?string $editorId,
        public bool $isModerator,
    ) {
    }
}
