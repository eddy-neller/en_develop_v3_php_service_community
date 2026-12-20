<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Query\DisplayPost;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\ReadModel\ForumAuthorIds;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\ValueObject\PostId;

final readonly class DisplayPostQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private PostRepositoryInterface $posts,
        private ForumAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayPostQuery $query): PostItem
    {
        $post = $this->posts->findById(PostId::fromString($query->postId)) ?? throw new PostNotFoundException();

        return PostItem::fromPost($post, $this->authors->findByIds(ForumAuthorIds::of([$post])));
    }
}
