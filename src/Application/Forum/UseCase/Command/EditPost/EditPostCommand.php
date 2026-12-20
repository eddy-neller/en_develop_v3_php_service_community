<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\EditPost;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class EditPostCommand implements CommandInterface
{
    /**
     * @param string|null $editorId    compte qui corrige, `null` pour un appel sans compte
     * @param bool        $isModerator vrai pour un modérateur : il corrige tous les messages
     */
    public function __construct(
        public string $postId,
        public ?string $editorId,
        public bool $isModerator,
        public string $content,
    ) {
    }
}
