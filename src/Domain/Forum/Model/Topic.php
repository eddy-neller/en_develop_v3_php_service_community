<?php

declare(strict_types=1);

namespace App\Domain\Forum\Model;

use App\Domain\Forum\Event\TopicAuthorForgottenEvent;
use App\Domain\Forum\Event\TopicDeletedEvent;
use App\Domain\Forum\Event\TopicModeratedEvent;
use App\Domain\Forum\Event\TopicMovedEvent;
use App\Domain\Forum\Event\TopicOpenedEvent;
use App\Domain\Forum\Event\TopicRetitledEvent;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\TopicClosedException;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\Forum\ValueObject\TopicModeration;
use App\Domain\Forum\ValueObject\TopicTitle;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Sujet du forum, ouvert par un membre avec son message initial.
 *
 * Agrégat à part de ses messages, qu'il ne charge jamais : un sujet peut en porter des centaines.
 * Il ne connaît de son message initial que l'identifiant, pour que son texte se corrige avec le
 * titre (`PATCH /forum/topics/{id}`).
 *
 * Ses compteurs (messages, vues) et son dernier message sont **lus, jamais écrits** ici : la
 * persistance les tient à jour à chaque écriture, en SQL, dans la transaction de l'écriture.
 *
 * Si le compte de l'auteur disparaît, le sujet reste, anonyme (`forgetAuthor()`), et n'est plus
 * qu'aux modérateurs.
 */
final class Topic
{
    use DomainEventTrait;

    private function __construct(
        private readonly TopicId $id,
        private CategoryId $categoryId,
        private ?AuthorId $authorId,
        private TopicTitle $title,
        private Slug $slug,
        private readonly PostId $initialPostId,
        private bool $pinned,
        private bool $closed,
        private readonly int $postCount,
        private readonly int $viewCount,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * L'existence de la catégorie se vérifie avant : le cas d'usage la cherche. Le message initial
     * s'écrit avec le sujet, dans la même transaction (`Post::writeInitial()`).
     */
    public static function open(
        TopicId $id,
        CategoryId $categoryId,
        AuthorId $authorId,
        TopicTitle $title,
        Slug $slug,
        PostId $initialPostId,
        DateTimeImmutable $now,
    ): self {
        $topic = new self(
            id: $id,
            categoryId: $categoryId,
            authorId: $authorId,
            title: $title,
            slug: $slug,
            initialPostId: $initialPostId,
            pinned: false,
            closed: false,
            postCount: 0,
            viewCount: 0,
            createdAt: $now,
            updatedAt: $now,
        );

        $topic->recordEvent(new TopicOpenedEvent($id, $now));

        return $topic;
    }

    public static function reconstitute(
        TopicId $id,
        CategoryId $categoryId,
        ?AuthorId $authorId,
        TopicTitle $title,
        Slug $slug,
        PostId $initialPostId,
        bool $pinned,
        bool $closed,
        int $postCount,
        int $viewCount,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertCountersNotNegative($postCount, $viewCount);

        return new self(
            id: $id,
            categoryId: $categoryId,
            authorId: $authorId,
            title: $title,
            slug: $slug,
            initialPostId: $initialPostId,
            pinned: $pinned,
            closed: $closed,
            postCount: $postCount,
            viewCount: $viewCount,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Un modérateur corrige tous les sujets ; un membre, seulement les siens. L'authentification
     * est vérifiée avant, par la Presentation.
     *
     * @throws ForumEditDeniedException
     */
    public function assertEditableBy(?AuthorId $editor, bool $isModerator): void
    {
        if ($isModerator) {
            return;
        }

        if ($editor instanceof AuthorId && $this->authorId instanceof AuthorId && $this->authorId->equals($editor)) {
            return;
        }

        throw ForumEditDeniedException::topic();
    }

    /**
     * Fermé, le sujet ne reçoit plus de réponse, pas même d'un modérateur.
     *
     * @throws TopicClosedException
     */
    public function assertOpenForReplies(): void
    {
        if ($this->closed) {
            throw TopicClosedException::create();
        }
    }

    /**
     * Nouveau titre. Le slug le suit. Une correction qui ne change rien n'enregistre aucun fait.
     */
    public function retitle(TopicTitle $title, Slug $slug, DateTimeImmutable $now): void
    {
        if ($title->equals($this->title) && $slug->equals($this->slug)) {
            return;
        }

        $this->title = $title;
        $this->slug = $slug;
        $this->touch($now);
        $this->recordEvent(new TopicRetitledEvent($this->id, $now));
    }

    /**
     * L'existence de la catégorie se vérifie avant. Vers sa catégorie actuelle, rien ne change.
     */
    public function moveTo(CategoryId $categoryId, DateTimeImmutable $now): void
    {
        if ($categoryId->equals($this->categoryId)) {
            return;
        }

        $previousCategoryId = $this->categoryId;
        $this->categoryId = $categoryId;
        $this->touch($now);
        $this->recordEvent(new TopicMovedEvent($this->id, $previousCategoryId, $categoryId, $now));
    }

    /**
     * Ferme, rouvre, épingle ou désépingle. Une action déjà faite ne change rien : un lot peut
     * contenir des sujets déjà dans l'état demandé.
     */
    public function moderate(TopicModeration $moderation, DateTimeImmutable $now): void
    {
        $closed = match ($moderation) {
            TopicModeration::Open => false,
            TopicModeration::Close => true,
            TopicModeration::Pin, TopicModeration::Unpin => $this->closed,
        };
        $pinned = match ($moderation) {
            TopicModeration::Pin => true,
            TopicModeration::Unpin => false,
            TopicModeration::Open, TopicModeration::Close => $this->pinned,
        };

        if ($closed === $this->closed && $pinned === $this->pinned) {
            return;
        }

        $this->closed = $closed;
        $this->pinned = $pinned;
        $this->touch($now);
        $this->recordEvent(new TopicModeratedEvent($this->id, $moderation, $now));
    }

    /**
     * Un visiteur lit le sujet. Ni le compteur ni `updatedAt` ne changent ici : le compteur est
     * écrit par le repository, et une lecture ne révise pas le sujet.
     */
    public function recordView(DateTimeImmutable $now): void
    {
        $this->recordEvent(new TopicViewedEvent($this->id, $now));
    }

    /**
     * Le compte de l'auteur a été supprimé chez `service_identity` : le sujet reste, anonyme.
     * Rejoué, il ne fait rien.
     */
    public function forgetAuthor(DateTimeImmutable $now): void
    {
        if (!$this->authorId instanceof AuthorId) {
            return;
        }

        $this->authorId = null;
        $this->touch($now);
        $this->recordEvent(new TopicAuthorForgottenEvent($this->id, $now));
    }

    /**
     * Ses messages partent avec lui.
     */
    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new TopicDeletedEvent($this->id, $now));
    }

    public function getId(): TopicId
    {
        return $this->id;
    }

    public function getCategoryId(): CategoryId
    {
        return $this->categoryId;
    }

    public function getAuthorId(): ?AuthorId
    {
        return $this->authorId;
    }

    public function getTitle(): TopicTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getInitialPostId(): PostId
    {
        return $this->initialPostId;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Messages du sujet, le message initial compris.
     */
    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertCountersNotNegative(int $postCount, int $viewCount): void
    {
        if ($postCount < 0 || $viewCount < 0) {
            throw new LogicException(sprintf('A topic cannot hold %d posts and %d views.', $postCount, $viewCount));
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
