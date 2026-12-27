<?php

declare(strict_types=1);

namespace App\Domain\Partner\Model;

use App\Domain\Partner\Event\PartnerClickedEvent;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Event\PartnerDeletedEvent;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Event\PartnerOwnerChangedEvent;
use App\Domain\Partner\Event\PartnerOwnerForgottenEvent;
use App\Domain\Partner\Event\PartnerPublishedEvent;
use App\Domain\Partner\Event\PartnerRevisedEvent;
use App\Domain\Partner\Event\PartnerUnpublishedEvent;
use App\Domain\Partner\Exception\PartnerImageEditDeniedException;
use App\Domain\Partner\Exception\PartnerImageRequiredException;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\Partner\ValueObject\PartnerUrl;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Site partenaire, proposé par un membre.
 *
 * Un partenaire naît **non publié**, sans image et avec un propriétaire : le membre qui l'a
 * proposé. Avant la publication, ce propriétaire le voit et l'illustre, et rien de plus : corriger,
 * publier et supprimer reviennent à l'administrateur, qui ne publie qu'un partenaire illustré, et
 * qui seul change l'image d'un partenaire publié (`assertImageReplaceableBy()`). Si le compte du
 * propriétaire disparaît, le partenaire reste, sans propriétaire (`forgetOwner()`) ; l'administrateur
 * peut alors le confier à un autre compte (`changeOwner()`).
 *
 * Le compteur de clics n'est jamais modifié ici : l'agrégat enregistre le clic (`recordClick()`), et
 * le repository incrémente le compteur par une requête atomique (`RecordPartnerClickCommandHandler`).
 */
final class Partner
{
    use DomainEventTrait;

    private function __construct(
        private readonly PartnerId $id,
        private ?PartnerOwnerId $ownerId,
        private PartnerTitle $title,
        private Slug $slug,
        private PartnerUrl $url,
        private PartnerDescription $description,
        private bool $published,
        private readonly int $clickCount,
        private ?string $imageName,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        PartnerId $id,
        PartnerOwnerId $ownerId,
        PartnerTitle $title,
        Slug $slug,
        PartnerUrl $url,
        PartnerDescription $description,
        DateTimeImmutable $now,
    ): self {
        $partner = new self(
            id: $id,
            ownerId: $ownerId,
            title: $title,
            slug: $slug,
            url: $url,
            description: $description,
            published: false,
            clickCount: 0,
            imageName: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $partner->recordEvent(new PartnerCreatedEvent($id, $now));

        return $partner;
    }

    public static function reconstitute(
        PartnerId $id,
        ?PartnerOwnerId $ownerId,
        PartnerTitle $title,
        Slug $slug,
        PartnerUrl $url,
        PartnerDescription $description,
        bool $published,
        int $clickCount,
        ?string $imageName,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertClickCountNotNegative($clickCount);

        return new self(
            id: $id,
            ownerId: $ownerId,
            title: $title,
            slug: $slug,
            url: $url,
            description: $description,
            published: $published,
            clickCount: $clickCount,
            imageName: $imageName,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Correction de la fiche. Un champ omis (`null`) reste inchangé ; une correction qui ne change
     * rien n'enregistre aucun fait. Le slug suit le titre : l'un ne se donne jamais sans l'autre.
     */
    public function revise(
        ?PartnerTitle $title,
        ?Slug $slug,
        ?PartnerUrl $url,
        ?PartnerDescription $description,
        DateTimeImmutable $now,
    ): void {
        $this->assertTitleAndSlugTogether($title, $slug);

        $changed = false;

        if ($title instanceof PartnerTitle && $slug instanceof Slug && (!$title->equals($this->title) || !$slug->equals($this->slug))) {
            $this->title = $title;
            $this->slug = $slug;
            $changed = true;
        }

        if ($url instanceof PartnerUrl && !$url->equals($this->url)) {
            $this->url = $url;
            $changed = true;
        }

        if ($description instanceof PartnerDescription && !$description->equals($this->description)) {
            $this->description = $description;
            $changed = true;
        }

        if (!$changed) {
            return;
        }

        $this->touch($now);
        $this->recordEvent(new PartnerRevisedEvent($this->id, $now));
    }

    /**
     * Un partenaire publié a toujours une image. L'image se remplace sans jamais se retirer : la
     * vérifier ici suffit à ce qu'un partenaire publié en garde une.
     *
     * @throws PartnerImageRequiredException
     */
    public function publish(DateTimeImmutable $now): void
    {
        if ($this->published) {
            return;
        }

        $this->assertHasImage();

        $this->published = true;
        $this->touch($now);
        $this->recordEvent(new PartnerPublishedEvent($this->id, $now));
    }

    public function unpublish(DateTimeImmutable $now): void
    {
        if (!$this->published) {
            return;
        }

        $this->published = false;
        $this->touch($now);
        $this->recordEvent(new PartnerUnpublishedEvent($this->id, $now));
    }

    /**
     * L'administrateur illustre tout partenaire ; le propriétaire, le sien tant qu'il est en attente :
     * une image publiée a été validée, la changer échapperait à cette validation. Pour les autres, un
     * partenaire en attente n'existe pas.
     *
     * @throws PartnerNotFoundException
     * @throws PartnerImageEditDeniedException
     */
    public function assertImageReplaceableBy(?PartnerOwnerId $editor, bool $isAdministrator): void
    {
        if (!$this->isVisibleTo($editor, $isAdministrator)) {
            throw new PartnerNotFoundException();
        }

        if ($this->published && !$isAdministrator) {
            throw PartnerImageEditDeniedException::create();
        }
    }

    /**
     * Le nom vient du stockage, qui en tire un nouveau à chaque dépôt : l'ancienne image n'est
     * jamais réécrite, elle est supprimée par le cas d'usage une fois le changement validé.
     */
    public function replaceImage(string $imageName, DateTimeImmutable $now): void
    {
        $this->imageName = $imageName;
        $this->touch($now);
        $this->recordEvent(new PartnerImageReplacedEvent($this->id, $now));
    }

    /**
     * L'administrateur confie le partenaire à un autre compte, ou à un compte enfin, s'il était resté
     * sans propriétaire. Le même propriétaire ne change rien.
     */
    public function changeOwner(PartnerOwnerId $ownerId, DateTimeImmutable $now): void
    {
        if ($this->ownerId instanceof PartnerOwnerId && $this->ownerId->equals($ownerId)) {
            return;
        }

        $this->ownerId = $ownerId;
        $this->touch($now);
        $this->recordEvent(new PartnerOwnerChangedEvent($this->id, $now));
    }

    /**
     * Le compte du propriétaire a été supprimé chez `service_identity` : le lien s'efface, le
     * partenaire garde son état de publication. Rejoué, ne fait rien.
     */
    public function forgetOwner(DateTimeImmutable $now): void
    {
        if (!$this->ownerId instanceof PartnerOwnerId) {
            return;
        }

        $this->ownerId = null;
        $this->touch($now);
        $this->recordEvent(new PartnerOwnerForgottenEvent($this->id, $now));
    }

    /**
     * Un visiteur suit le lien du partenaire. En attente, le partenaire n'existe pas pour lui : il
     * ne se visite pas. Ni le compteur ni `updatedAt` ne changent ici : le compteur est écrit par le
     * repository, et un clic ne révise pas le partenaire.
     */
    public function recordClick(DateTimeImmutable $now): void
    {
        $this->assertPublished();

        $this->recordEvent(new PartnerClickedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new PartnerDeletedEvent($this->id, $now));
    }

    /**
     * Un partenaire non publié n'existe que pour son propriétaire et pour qui voit tout,
     * l'administrateur. `$viewer` est `null` pour un visiteur anonyme, qui n'est propriétaire de
     * rien, pas même d'un partenaire dont le propriétaire a été oublié.
     */
    public function isVisibleTo(?PartnerOwnerId $viewer, bool $canSeeUnpublished): bool
    {
        return $this->published || $canSeeUnpublished || $this->isOwnedBy($viewer);
    }

    private function isOwnedBy(?PartnerOwnerId $viewer): bool
    {
        return $viewer instanceof PartnerOwnerId
            && $this->ownerId instanceof PartnerOwnerId
            && $this->ownerId->equals($viewer);
    }

    public function getId(): PartnerId
    {
        return $this->id;
    }

    public function getOwnerId(): ?PartnerOwnerId
    {
        return $this->ownerId;
    }

    public function getTitle(): PartnerTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getUrl(): PartnerUrl
    {
        return $this->url;
    }

    public function getDescription(): PartnerDescription
    {
        return $this->description;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function getClickCount(): int
    {
        return $this->clickCount;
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

    private static function assertClickCountNotNegative(int $clickCount): void
    {
        if ($clickCount < 0) {
            throw new LogicException(sprintf('A partner cannot have %d clicks.', $clickCount));
        }
    }

    private function assertTitleAndSlugTogether(?PartnerTitle $title, ?Slug $slug): void
    {
        if ((!$title instanceof PartnerTitle) !== (!$slug instanceof Slug)) {
            throw new LogicException('A partner title and its slug are revised together.');
        }
    }

    private function assertHasImage(): void
    {
        if (null === $this->imageName) {
            throw new PartnerImageRequiredException();
        }
    }

    private function assertPublished(): void
    {
        if (!$this->published) {
            throw new PartnerNotFoundException();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
