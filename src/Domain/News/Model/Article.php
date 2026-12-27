<?php

declare(strict_types=1);

namespace App\Domain\News\Model;

use App\Domain\News\Event\ArticleAuthorForgottenEvent;
use App\Domain\News\Event\ArticleCreatedEvent;
use App\Domain\News\Event\ArticleDeletedEvent;
use App\Domain\News\Event\ArticleImageReplacedEvent;
use App\Domain\News\Event\ArticlePublishedEvent;
use App\Domain\News\Event\ArticleRevisedEvent;
use App\Domain\News\Event\ArticleUnpublishedEvent;
use App\Domain\News\Exception\ArticleEditDeniedException;
use App\Domain\News\Exception\ArticleImageRequiredException;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticlePublicationDeniedException;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Article d'actualité, écrit par un modérateur ou par l'administrateur.
 *
 * Il naît **non publié** et sans image : son auteur le relit, le corrige et l'illustre,
 * l'administrateur seul le publie, et seulement illustré. Non publié, il n'existe que pour
 * l'administrateur et pour son auteur. Si le compte de l'auteur
 * disparaît, l'article reste, sans auteur (`forgetAuthor()`), et n'est plus qu'à l'administrateur.
 *
 * Le nombre de commentaires n'est jamais modifié ici : chaque commentaire ajouté ou retiré le
 * corrige par un incrément SQL, dans sa propre transaction (`CommentRepositoryInterface`). Le
 * compteur lu avec l'agrégat effacerait sinon les commentaires écrits entre-temps.
 */
final class Article
{
    use DomainEventTrait;

    private function __construct(
        private readonly ArticleId $id,
        private ?AuthorId $authorId,
        private ArticleTitle $title,
        private Slug $slug,
        private ArticleContent $content,
        private bool $published,
        private readonly int $commentCount,
        private ?string $imageName,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        ArticleId $id,
        AuthorId $authorId,
        ArticleTitle $title,
        Slug $slug,
        ArticleContent $content,
        DateTimeImmutable $now,
    ): self {
        $article = new self(
            id: $id,
            authorId: $authorId,
            title: $title,
            slug: $slug,
            content: $content,
            published: false,
            commentCount: 0,
            imageName: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $article->recordEvent(new ArticleCreatedEvent($id, $now));

        return $article;
    }

    public static function reconstitute(
        ArticleId $id,
        ?AuthorId $authorId,
        ArticleTitle $title,
        Slug $slug,
        ArticleContent $content,
        bool $published,
        int $commentCount,
        ?string $imageName,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertCommentCountNotNegative($commentCount);

        return new self(
            id: $id,
            authorId: $authorId,
            title: $title,
            slug: $slug,
            content: $content,
            published: $published,
            commentCount: $commentCount,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * L'administrateur retouche tous les articles, un modérateur seulement les siens. Le rôle de
     * modérateur est vérifié avant, par la Presentation ; reste ici ce qui dépend de l'article.
     *
     * @throws ArticleEditDeniedException
     */
    public function assertEditableBy(?AuthorId $editor, bool $isAdministrator): void
    {
        if ($isAdministrator || $this->isWrittenBy($editor)) {
            return;
        }

        throw ArticleEditDeniedException::create();
    }

    /**
     * Publier ou retirer un article revient à l'administrateur seul, même pour l'auteur.
     *
     * @throws ArticlePublicationDeniedException
     */
    public function assertPublishableBy(bool $isAdministrator): void
    {
        if (!$isAdministrator) {
            throw ArticlePublicationDeniedException::create();
        }
    }

    /**
     * Correction de l'article. Un champ omis (`null`) reste inchangé ; une correction qui ne change
     * rien n'enregistre aucun fait. Le slug suit le titre : l'un ne se donne jamais sans l'autre.
     */
    public function revise(
        ?ArticleTitle $title,
        ?Slug $slug,
        ?ArticleContent $content,
        DateTimeImmutable $now,
    ): void {
        $this->assertTitleAndSlugTogether($title, $slug);

        $changed = false;

        if ($title instanceof ArticleTitle && $slug instanceof Slug && (!$title->equals($this->title) || !$slug->equals($this->slug))) {
            $this->title = $title;
            $this->slug = $slug;
            $changed = true;
        }

        if ($content instanceof ArticleContent && !$content->equals($this->content)) {
            $this->content = $content;
            $changed = true;
        }

        if (!$changed) {
            return;
        }

        $this->touch($now);
        $this->recordEvent(new ArticleRevisedEvent($this->id, $now));
    }

    /**
     * Un article publié a toujours une image. L'image se remplace sans jamais se retirer : la
     * vérifier ici suffit à ce qu'un article publié en garde une.
     *
     * @throws ArticleImageRequiredException
     */
    public function publish(DateTimeImmutable $now): void
    {
        if ($this->published) {
            return;
        }

        $this->assertHasImage();

        $this->published = true;
        $this->touch($now);
        $this->recordEvent(new ArticlePublishedEvent($this->id, $now));
    }

    public function unpublish(DateTimeImmutable $now): void
    {
        if (!$this->published) {
            return;
        }

        $this->published = false;
        $this->touch($now);
        $this->recordEvent(new ArticleUnpublishedEvent($this->id, $now));
    }

    /**
     * Le nom vient du stockage, qui en tire un nouveau à chaque dépôt : l'ancienne image n'est
     * jamais réécrite, elle est supprimée par le cas d'usage une fois le changement validé.
     */
    public function replaceImage(string $imageName, DateTimeImmutable $now): void
    {
        $this->imageName = $imageName;
        $this->touch($now);
        $this->recordEvent(new ArticleImageReplacedEvent($this->id, $now));
    }

    /**
     * Le compte de l'auteur a été supprimé chez `service_identity` : le lien s'efface, l'article
     * garde son état de publication. Rejoué (le bus livre au moins une fois), il ne fait rien.
     */
    public function forgetAuthor(DateTimeImmutable $now): void
    {
        if (!$this->authorId instanceof AuthorId) {
            return;
        }

        $this->authorId = null;
        $this->touch($now);
        $this->recordEvent(new ArticleAuthorForgottenEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new ArticleDeletedEvent($this->id, $now));
    }

    /**
     * Un article non publié n'existe que pour son auteur et pour qui voit tout, l'administrateur.
     * `$viewer` est `null` pour un visiteur anonyme, qui n'est l'auteur de rien, pas même d'un
     * article dont l'auteur a été oublié.
     */
    public function isVisibleTo(?AuthorId $viewer, bool $canSeeUnpublished): bool
    {
        return $this->published || $canSeeUnpublished || $this->isWrittenBy($viewer);
    }

    /**
     * Un commentaire ne s'écrit que sous un article publié. Un article en attente n'existe pas pour
     * le membre qui voudrait le commenter : 404, comme à sa lecture.
     *
     * @throws ArticleNotFoundException
     */
    public function assertOpenForComments(): void
    {
        if (!$this->published) {
            throw new ArticleNotFoundException();
        }
    }

    private function isWrittenBy(?AuthorId $viewer): bool
    {
        return $viewer instanceof AuthorId
            && $this->authorId instanceof AuthorId
            && $this->authorId->equals($viewer);
    }

    public function getId(): ArticleId
    {
        return $this->id;
    }

    public function getAuthorId(): ?AuthorId
    {
        return $this->authorId;
    }

    public function getTitle(): ArticleTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getContent(): ArticleContent
    {
        return $this->content;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function getCommentCount(): int
    {
        return $this->commentCount;
    }

    public function getImageName(): ?string
    {
        return $this->imageName;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertCommentCountNotNegative(int $commentCount): void
    {
        if ($commentCount < 0) {
            throw new LogicException(sprintf('An article cannot have %d comments.', $commentCount));
        }
    }

    private function assertTitleAndSlugTogether(?ArticleTitle $title, ?Slug $slug): void
    {
        if ((!$title instanceof ArticleTitle) !== (!$slug instanceof Slug)) {
            throw new LogicException('An article title and its slug are revised together.');
        }
    }

    private function assertHasImage(): void
    {
        if (null === $this->imageName) {
            throw new ArticleImageRequiredException();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
