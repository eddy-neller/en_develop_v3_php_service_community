<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;
use Ramsey\Uuid\Uuid;

final class ArticleMapper
{
    public function toDomain(ArticleEntity $entity): Article
    {
        $authorId = $entity->getAuthorId()?->toString();

        return Article::reconstitute(
            id: ArticleId::fromString($entity->getId()->toString()),
            authorId: null !== $authorId ? AuthorId::fromString($authorId) : null,
            title: ArticleTitle::fromTranslations($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            content: ArticleContent::fromTranslations($entity->getContent()),
            published: $entity->isPublished(),
            commentCount: $entity->getCommentCount(),
            imageName: $entity->getImageName(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, `createdAt` et nombre de commentaires ne sont écrits qu'à la création : réaffectés
     * à chaque `save()`, les deux premiers rendraient l'entité sale sans que rien n'ait changé
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »), et le compteur lu avec l'agrégat
     * effacerait les commentaires écrits entre-temps. L'auteur n'est réécrit que s'il change, pour
     * la même raison : un nouvel objet UUID à chaque mapping.
     */
    public function toDoctrine(Article $article, ?ArticleEntity $entity = null): ArticleEntity
    {
        if (!$entity instanceof ArticleEntity) {
            $entity = new ArticleEntity();
            $entity->setId(Uuid::fromString($article->getId()->toString()));
            $entity->setCommentCount($article->getCommentCount());
            $entity->setCreatedAt($article->getCreatedAt());
        }

        $authorId = $article->getAuthorId()?->toString();

        if ($entity->getAuthorId()?->toString() !== $authorId) {
            $entity->setAuthorId(null !== $authorId ? Uuid::fromString($authorId) : null);
        }

        $entity->setTitle($article->getTitle()->toArray());
        $entity->setSlug($article->getSlug()->toString());
        $entity->setContent($article->getContent()->toArray());
        $entity->setPublished($article->isPublished());
        $entity->setImageName($article->getImageName());
        $entity->setUpdatedAt($article->getUpdatedAt());

        return $entity;
    }
}
