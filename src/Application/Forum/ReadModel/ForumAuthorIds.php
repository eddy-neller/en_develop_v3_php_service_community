<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;

/**
 * Les comptes à demander à l'annuaire pour une page : auteurs des sujets, des messages et des
 * derniers messages, chacun une fois.
 */
final class ForumAuthorIds
{
    /**
     * @param iterable<Topic|Post|LastPost|null> $sources
     *
     * @return list<AuthorId>
     */
    public static function of(iterable $sources): array
    {
        $ids = [];

        foreach ($sources as $source) {
            $id = match (true) {
                $source instanceof LastPost => $source->authorId,
                $source instanceof Topic, $source instanceof Post => $source->getAuthorId()?->toString(),
                default => null,
            };

            if (null !== $id) {
                $ids[$id] = AuthorId::fromString($id);
            }
        }

        return array_values($ids);
    }
}
