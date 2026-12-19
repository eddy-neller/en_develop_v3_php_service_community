<?php

declare(strict_types=1);

namespace App\Presentation\News\Presenter;

use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\News\Port\ArticleImageUrlResolverInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\ReadModel\CommentItem;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\ApiResource\CommentResource;
use App\Presentation\News\Security\NewsReader;

/**
 * Choisit la langue des champs traduits : celle de la requête (`Accept-Language`, résolue par
 * Symfony parmi `enabled_locales`), sinon l'anglais. Le read model porte toutes les traductions,
 * la query reste ainsi indépendante de la langue, et son cache commun à tous les visiteurs.
 *
 * Les URL publiques de l'image d'un article et de la userbar d'un auteur se construisent ici pour la
 * même raison : elles dépendent du déploiement, pas de l'actualité.
 *
 * C'est aussi ici que se décident les champs réservés : un champ laissé à `null` n'apparaît pas
 * dans la réponse. L'état de publication et les traductions ne sont montrés qu'à qui corrige
 * l'article.
 */
final readonly class NewsResourcePresenter
{
    public function __construct(
        private ArticleImageUrlResolverInterface $imageUrlResolver,
        private MemberUserbarUrlResolverInterface $userbarUrlResolver,
        private NewsReader $reader,
    ) {
    }

    public function toArticleResource(ArticleItem $article, string $locale): ArticleResource
    {
        $resource = new ArticleResource();

        $resource->id = $article->id;
        $resource->title = $this->translate($article->title, $locale);
        $resource->slug = $article->slug;
        $resource->content = $this->translate($article->content, $locale);
        $resource->nbComment = $article->commentCount;
        $resource->imageUrl = $this->imageUrlResolver->resolve($article->imageName);
        $resource->createdAt = $article->createdAt;
        $resource->updatedAt = $article->updatedAt;

        if (null !== $article->authorId) {
            $resource->member = [
                'userAccountId' => $article->authorId,
                'username' => $article->author?->username,
            ];
        }

        if ($this->reader->isEditorOf($article)) {
            $resource->published = $article->published;
            $resource->translations = ['title' => $article->title, 'content' => $article->content];
        }

        return $resource;
    }

    public function toCommentResource(CommentItem $comment): CommentResource
    {
        $resource = new CommentResource();

        $resource->id = $comment->id;
        $resource->articleId = $comment->articleId;
        $resource->content = $comment->content;
        $resource->createdAt = $comment->createdAt;
        $resource->updatedAt = $comment->updatedAt;

        if (null !== $comment->authorId) {
            $author = $comment->author;

            $resource->member = [
                'userAccountId' => $comment->authorId,
                'username' => $author?->username,
                'quote' => $author?->quote,
                'signature' => $author?->signature,
                'userbarUrl' => $this->userbarUrlResolver->resolve($author?->userbarName),
            ];
        }

        return $resource;
    }

    /**
     * @param array<string, string> $translations
     */
    private function translate(array $translations, string $locale): string
    {
        return $translations[$locale] ?? $translations[LocalizedText::DEFAULT_LOCALE] ?? '';
    }
}
