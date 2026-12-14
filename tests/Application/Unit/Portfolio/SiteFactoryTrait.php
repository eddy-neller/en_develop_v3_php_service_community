<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio;

use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteDate;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\Portfolio\ValueObject\SiteUrl;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

trait SiteFactoryTrait
{
    private function createSite(
        string $id = '550e8400-e29b-41d4-a716-446655440000',
        bool $published = true,
        ?string $imageName = null,
    ): Site {
        return Site::reconstitute(
            id: SiteId::fromString($id),
            title: SiteTitle::fromString('Concours Outremer'),
            slug: Slug::fromString('concours-outremer'),
            url: SiteUrl::fromString('http://www.concours-outremer.org'),
            date: SiteDate::fromString('2011-03-31'),
            role: SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']),
            technology: SiteTechnology::fromString('PHP, SQL'),
            description: SiteDescription::fromTranslations(['en' => 'A contest.', 'fr' => 'Un concours.']),
            published: $published,
            clickCount: 42,
            imageName: $imageName,
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-01 10:00:00'),
        );
    }
}
