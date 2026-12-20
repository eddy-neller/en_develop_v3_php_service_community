<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Application\Forum\Port\ForumActivityReaderInterface;
use App\Application\Forum\ReadModel\CategoryActivity;
use App\Application\Forum\ReadModel\LastPost;
use App\Domain\Forum\ValueObject\TopicId;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit les compteurs et les derniers messages que `ForumCounters` tient à jour : une requête par
 * page, une jointure par lien, aucun recomptage.
 */
final readonly class DoctrineForumActivityReader implements ForumActivityReaderInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function categories(): array
    {
        /** @var list<array{category_id: string, post_count: int|string, post_id: string|null, topic_id: string|null, title: string|null, author_id: string|null, created_at: string|null}> $rows */
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT c.id AS category_id, c.post_count, p.id AS post_id, p.topic_id, t.title, p.author_id, p.created_at'
            . ' FROM forum_category c'
            . ' LEFT JOIN forum_post p ON p.id = c.last_post_id'
            . ' LEFT JOIN forum_topic t ON t.id = p.topic_id',
        );

        $activity = [];

        foreach ($rows as $row) {
            $activity[$row['category_id']] = new CategoryActivity(
                postCount: max(0, (int) $row['post_count']),
                lastPost: null !== $row['post_id'] && null !== $row['topic_id'] && null !== $row['title'] && null !== $row['created_at']
                    ? $this->lastPost($row['post_id'], $row['topic_id'], $row['title'], $row['author_id'], $row['created_at'])
                    : null,
            );
        }

        return $activity;
    }

    public function lastPostsOfTopics(array $topicIds): array
    {
        if ([] === $topicIds) {
            return [];
        }

        /** @var list<array{topic_id: string, title: string, post_id: string, author_id: string|null, created_at: string}> $rows */
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT t.id AS topic_id, t.title, p.id AS post_id, p.author_id, p.created_at'
            . ' FROM forum_topic t JOIN forum_post p ON p.id = t.last_post_id'
            . ' WHERE t.id IN (:ids)',
            ['ids' => array_map(static fn (TopicId $id): string => $id->toString(), $topicIds)],
            ['ids' => ArrayParameterType::STRING],
        );

        $lastPosts = [];

        foreach ($rows as $row) {
            $lastPosts[$row['topic_id']] = $this->lastPost($row['post_id'], $row['topic_id'], $row['title'], $row['author_id'], $row['created_at']);
        }

        return $lastPosts;
    }

    private function lastPost(string $postId, string $topicId, string $title, ?string $authorId, string $createdAt): LastPost
    {
        /** @var DateTimeImmutable $date */
        $date = $this->em->getConnection()->convertToPHPValue($createdAt, Types::DATETIME_IMMUTABLE);

        return new LastPost($postId, $topicId, $title, $authorId, $date);
    }
}
