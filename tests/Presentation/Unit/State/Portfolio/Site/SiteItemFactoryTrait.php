<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;

trait SiteItemFactoryTrait
{
    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private function createSiteItem(bool $published = true): SiteItem
    {
        return new SiteItem(
            id: self::SITE_ID,
            title: 'Concours Outremer',
            slug: 'concours-outremer',
            url: 'https://www.concours-outremer.org',
            date: '2011-03-31',
            role: ['en' => 'Developer', 'fr' => 'Développeur'],
            technology: 'PHP, SQL',
            description: ['en' => 'A preparation site.', 'fr' => 'Un site de préparation.'],
            clickCount: 42,
            published: $published,
            imageName: 'abc.png',
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-02 10:00:00'),
        );
    }

    private function presenter(): SiteResourcePresenter
    {
        $resolver = $this->createStub(SiteImageUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/site/' . $name,
        );

        return new SiteResourcePresenter($resolver);
    }

    private function requestIn(string $locale): Request
    {
        $request = new Request();
        $request->setLocale($locale);

        return $request;
    }
}
