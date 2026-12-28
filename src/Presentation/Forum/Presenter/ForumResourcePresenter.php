<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Presenter;

use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\ReadModel\ForumAuthor;
use App\Application\Forum\ReadModel\LastPost;
use App\Application\Forum\ReadModel\ModeratedTopics;
use App\Application\Forum\ReadModel\PostItem;
use App\Application\Forum\ReadModel\TopicItem;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Presentation\Forum\ApiResource\ForumCategoryResource;
use App\Presentation\Forum\ApiResource\ForumPostResource;
use App\Presentation\Forum\ApiResource\ForumTopicModerationResource;
use App\Presentation\Forum\ApiResource\ForumTopicResource;

/**
 * Les URL publiques des userbars se construisent ici : elles dépendent du déploiement, pas du forum,
 * et entreraient sinon dans le cache des queries.
 *
 * Un auteur se montre en entier sous un message (profil public et nombre de messages), en bref
 * ailleurs (pseudo) : c'est sous ses messages qu'un forum présente quelqu'un. Un champ laissé à
 * `null` n'apparaît pas dans la réponse.
 *
 * @phpstan-import-type CategoryLastPost from ForumCategoryResource
 * @phpstan-import-type ForumSubcategory from ForumCategoryResource
 * @phpstan-import-type ForumAuthorSummary from ForumTopicResource
 * @phpstan-import-type ForumProfile from ForumPostResource
 */
final readonly class ForumResourcePresenter
{
    public function __construct(
        private MemberUserbarUrlResolverInterface $userbarUrlResolver,
    ) {
    }

    public function toCategoryResource(CategoryItem $category): ForumCategoryResource
    {
        $resource = new ForumCategoryResource();

        $resource->id = $category->id;
        $resource->parentId = $category->parentId;
        $resource->name = $category->name;
        $resource->slug = $category->slug;
        $resource->description = $category->description;
        $resource->position = $category->position;
        $resource->nbTopic = $category->topicCount;
        $resource->nbPost = $category->postCount;
        $resource->nbTopicTotal = $category->totalTopicCount;
        $resource->nbPostTotal = $category->totalPostCount;
        $resource->lastPost = $this->categoryLastPost($category->lastPost);
        $resource->children = array_map($this->child(...), $category->children);
        $resource->createdAt = $category->createdAt;
        $resource->updatedAt = $category->updatedAt;

        return $resource;
    }

    public function toTopicResource(TopicItem $topic): ForumTopicResource
    {
        $resource = new ForumTopicResource();

        $resource->id = $topic->id;
        $resource->categoryId = $topic->categoryId;
        $resource->title = $topic->title;
        $resource->slug = $topic->slug;
        $resource->pinned = $topic->pinned;
        $resource->closed = $topic->closed;
        $resource->nbPost = $topic->postCount;
        $resource->nbView = $topic->viewCount;
        $resource->member = $this->briefMember($topic->authorId, $topic->author);
        $resource->createdAt = $topic->createdAt;
        $resource->updatedAt = $topic->updatedAt;

        if ($topic->lastPost instanceof LastPost) {
            $resource->lastPost = [
                'id' => $topic->lastPost->postId,
                'createdAt' => $topic->lastPost->createdAt,
                'member' => $this->briefMember($topic->lastPost->authorId, $topic->lastPost->author),
            ];
        }

        if ($topic->initialPost instanceof PostItem) {
            $resource->initialPost = [
                'id' => $topic->initialPost->id,
                'content' => $topic->initialPost->content,
                'member' => $this->fullMember($topic->initialPost->authorId, $topic->initialPost->author),
                'createdAt' => $topic->initialPost->createdAt,
                'updatedAt' => $topic->initialPost->updatedAt,
            ];
        }

        return $resource;
    }

    public function toModerationResource(ModeratedTopics $moderated): ForumTopicModerationResource
    {
        $resource = new ForumTopicModerationResource();

        $resource->count = $moderated->count;
        $resource->topics = array_map($this->toTopicResource(...), $moderated->topics);

        return $resource;
    }

    public function toPostResource(PostItem $post): ForumPostResource
    {
        $resource = new ForumPostResource();

        $resource->id = $post->id;
        $resource->topicId = $post->topicId;
        $resource->content = $post->content;
        $resource->initial = $post->initial;
        $resource->member = $this->fullMember($post->authorId, $post->author);
        $resource->createdAt = $post->createdAt;
        $resource->updatedAt = $post->updatedAt;

        return $resource;
    }

    /**
     * @return ForumSubcategory
     */
    private function child(CategoryItem $child): array
    {
        return [
            'id' => $child->id,
            'name' => $child->name,
            'slug' => $child->slug,
            'description' => $child->description,
            'position' => $child->position,
            'nbTopic' => $child->topicCount,
            'nbPost' => $child->postCount,
            'lastPost' => $this->categoryLastPost($child->lastPost),
        ];
    }

    /**
     * @return CategoryLastPost|null
     */
    private function categoryLastPost(?LastPost $lastPost): ?array
    {
        if (!$lastPost instanceof LastPost) {
            return null;
        }

        return [
            'id' => $lastPost->postId,
            'topicId' => $lastPost->topicId,
            'topicTitle' => $lastPost->topicTitle,
            'createdAt' => $lastPost->createdAt,
            'member' => $this->briefMember($lastPost->authorId, $lastPost->author),
        ];
    }

    /**
     * @return ForumAuthorSummary|null
     */
    private function briefMember(?string $authorId, ?ForumAuthor $author): ?array
    {
        if (null === $authorId) {
            return null;
        }

        return ['userAccountId' => $authorId, 'username' => $author?->username];
    }

    /**
     * @return ForumProfile|null
     */
    private function fullMember(?string $authorId, ?ForumAuthor $author): ?array
    {
        if (null === $authorId) {
            return null;
        }

        return [
            'userAccountId' => $authorId,
            'username' => $author?->username,
            'quote' => $author?->quote,
            'signature' => $author?->signature,
            'userbarUrl' => $this->userbarUrlResolver->resolve($author?->userbarName),
            'nbPost' => $author?->postCount,
        ];
    }
}
