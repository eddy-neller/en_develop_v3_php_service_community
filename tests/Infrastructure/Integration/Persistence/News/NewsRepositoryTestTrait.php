<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\News;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Pose en SQL ce dont un test a besoin autour du repository qu'il éprouve : un article sous les
 * commentaires, un commentaire sous l'article. Passer par l'autre repository mêlerait les deux tests.
 */
trait NewsRepositoryTestTrait
{
    private function insertArticle(EntityManagerInterface $em, string $id, bool $published = true, int $commentCount = 0): void
    {
        $em->getConnection()->insert('news_article', [
            'id' => $id,
            'author_id' => null,
            'title' => '{"en": "Article ' . substr($id, 0, 8) . '"}',
            'slug' => 'article-' . substr($id, 0, 8),
            'content' => '{"en": "The site is online."}',
            'published' => $published ? 'true' : 'false',
            'comment_count' => $commentCount,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }

    private function insertComment(
        EntityManagerInterface $em,
        string $id,
        string $articleId,
        ?string $authorId = null,
        string $createdAt = '2026-01-02 10:00:00',
    ): void {
        $em->getConnection()->insert('news_comment', [
            'id' => $id,
            'article_id' => $articleId,
            'author_id' => $authorId,
            'content' => 'Great article!',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
