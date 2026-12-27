<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Model;

use App\Domain\Portfolio\Event\SiteClickedEvent;
use App\Domain\Portfolio\Event\SiteCreatedEvent;
use App\Domain\Portfolio\Event\SiteDeletedEvent;
use App\Domain\Portfolio\Event\SiteImageReplacedEvent;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Event\SiteRevisedEvent;
use App\Domain\Portfolio\Event\SiteUnpublishedEvent;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Site réalisé, présenté dans le portfolio.
 *
 * Un site naît **non publié** : l'administrateur le complète (capture d'écran comprise) avant de
 * le montrer. Le compteur de clics n'est jamais modifié ici : l'agrégat enregistre le clic
 * (`recordClick()`), et le repository incrémente le compteur par une requête atomique
 * (`RecordSiteClickCommandHandler`).
 */
final class Site
{
    use DomainEventTrait;

    private function __construct(
        private readonly SiteId $id,
        private SiteTitle $title,
        private Slug $slug,
        private SiteUrl $url,
        private SiteDate $date,
        private SiteRole $role,
        private SiteTechnology $technology,
        private SiteDescription $description,
        private bool $published,
        private readonly int $clickCount,
        private ?string $imageName,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        SiteId $id,
        SiteTitle $title,
        Slug $slug,
        SiteUrl $url,
        SiteDate $date,
        SiteRole $role,
        SiteTechnology $technology,
        SiteDescription $description,
        DateTimeImmutable $now,
    ): self {
        $site = new self(
            id: $id,
            title: $title,
            slug: $slug,
            url: $url,
            date: $date,
            role: $role,
            technology: $technology,
            description: $description,
            published: false,
            clickCount: 0,
            imageName: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $site->recordEvent(new SiteCreatedEvent($id, $now));

        return $site;
    }

    public static function reconstitute(
        SiteId $id,
        SiteTitle $title,
        Slug $slug,
        SiteUrl $url,
        SiteDate $date,
        SiteRole $role,
        SiteTechnology $technology,
        SiteDescription $description,
        bool $published,
        int $clickCount,
        ?string $imageName,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertClickCountNotNegative($clickCount);

        return new self(
            id: $id,
            title: $title,
            slug: $slug,
            url: $url,
            date: $date,
            role: $role,
            technology: $technology,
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
        ?SiteTitle $title,
        ?Slug $slug,
        ?SiteUrl $url,
        ?SiteDate $date,
        ?SiteRole $role,
        ?SiteTechnology $technology,
        ?SiteDescription $description,
        DateTimeImmutable $now,
    ): void {
        $this->assertTitleAndSlugTogether($title, $slug);

        $listingChanged = $this->reviseListing($title, $slug, $url, $date);
        $contentChanged = $this->reviseContent($role, $technology, $description);

        if (!$listingChanged && !$contentChanged) {
            return;
        }

        $this->touch($now);

        $this->recordEvent(new SiteRevisedEvent($this->id, $now));
    }

    /**
     * Ce qui situe le site dans la liste : titre et slug, adresse, date.
     */
    private function reviseListing(?SiteTitle $title, ?Slug $slug, ?SiteUrl $url, ?SiteDate $date): bool
    {
        $changed = false;

        if ($title instanceof SiteTitle && $slug instanceof Slug && (!$title->equals($this->title) || !$slug->equals($this->slug))) {
            $this->title = $title;
            $this->slug = $slug;
            $changed = true;
        }

        if ($url instanceof SiteUrl && !$url->equals($this->url)) {
            $this->url = $url;
            $changed = true;
        }

        if ($date instanceof SiteDate && !$date->equals($this->date)) {
            $this->date = $date;
            $changed = true;
        }

        return $changed;
    }

    /**
     * Ce que montre la fiche : rôle, technologies, description.
     */
    private function reviseContent(?SiteRole $role, ?SiteTechnology $technology, ?SiteDescription $description): bool
    {
        $changed = false;

        if ($role instanceof SiteRole && !$role->equals($this->role)) {
            $this->role = $role;
            $changed = true;
        }

        if ($technology instanceof SiteTechnology && !$technology->equals($this->technology)) {
            $this->technology = $technology;
            $changed = true;
        }

        if ($description instanceof SiteDescription && !$description->equals($this->description)) {
            $this->description = $description;
            $changed = true;
        }

        return $changed;
    }

    public function publish(DateTimeImmutable $now): void
    {
        if ($this->published) {
            return;
        }

        $this->published = true;
        $this->touch($now);

        $this->recordEvent(new SitePublishedEvent($this->id, $now));
    }

    public function unpublish(DateTimeImmutable $now): void
    {
        if (!$this->published) {
            return;
        }

        $this->published = false;
        $this->touch($now);

        $this->recordEvent(new SiteUnpublishedEvent($this->id, $now));
    }

    /**
     * Le nom vient du stockage, qui en tire un nouveau à chaque dépôt : l'ancienne image n'est
     * jamais réécrite, elle est supprimée par le cas d'usage une fois le changement validé.
     */
    public function replaceImage(string $imageName, DateTimeImmutable $now): void
    {
        $this->imageName = $imageName;
        $this->touch($now);

        $this->recordEvent(new SiteImageReplacedEvent($this->id, $now));
    }

    /**
     * Un visiteur suit le lien du site. Non publié, le site n'existe pas pour lui : il ne se visite
     * pas. Ni le compteur ni `updatedAt` ne changent ici : le compteur est écrit par le repository,
     * et un clic ne révise pas le site.
     */
    public function recordClick(DateTimeImmutable $now): void
    {
        $this->assertPublished();

        $this->recordEvent(new SiteClickedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new SiteDeletedEvent($this->id, $now));
    }

    /**
     * Un site invisible n'existe pas pour qui ne peut pas le voir : c'est la règle de lecture des
     * visiteurs, et celle du compteur de clics.
     */
    public function isVisibleTo(bool $canSeeUnpublished): bool
    {
        return $this->published || $canSeeUnpublished;
    }

    public function getId(): SiteId
    {
        return $this->id;
    }

    public function getTitle(): SiteTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getUrl(): SiteUrl
    {
        return $this->url;
    }

    public function getDate(): SiteDate
    {
        return $this->date;
    }

    public function getRole(): SiteRole
    {
        return $this->role;
    }

    public function getTechnology(): SiteTechnology
    {
        return $this->technology;
    }

    public function getDescription(): SiteDescription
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
            throw new LogicException(sprintf('A site cannot have %d clicks.', $clickCount));
        }
    }

    private function assertTitleAndSlugTogether(?SiteTitle $title, ?Slug $slug): void
    {
        if ((!$title instanceof SiteTitle) !== (!$slug instanceof Slug)) {
            throw new LogicException('A site title and its slug are revised together.');
        }
    }

    private function assertPublished(): void
    {
        if (!$this->published) {
            throw new SiteNotFoundException();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
