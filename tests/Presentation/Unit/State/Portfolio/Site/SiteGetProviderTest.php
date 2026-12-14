<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Portfolio\UseCase\Query\DisplaySite\DisplaySiteQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Portfolio\State\Site\SiteGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class SiteGetProviderTest extends TestCase
{
    use SiteItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Security&Stub $security;

    private Operation&MockObject $operation;

    private SiteGetProvider $provider;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->security = $this->createStub(Security::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->provider = new SiteGetProvider($this->queryBus, new SiteResourcePresenter(), $this->security);
    }

    public static function provideVisibility(): iterable
    {
        yield 'visitor sees only published sites' => [false];
        yield 'admin sees unpublished sites' => [true];
    }

    #[DataProvider('provideVisibility')]
    public function testProvideDispatchesTheQueryWithTheCallerVisibility(bool $isAdmin): void
    {
        $this->security->method('isGranted')->willReturn($isAdmin);
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($isAdmin): SiteItem {
                $this->assertInstanceOf(DisplaySiteQuery::class, $query);
                $this->assertSame(self::SITE_ID, $query->siteId);
                $this->assertSame($isAdmin, $query->includeUnpublished);

                return $this->createSiteItem();
            });

        $resource = $this->provider->provide($this->operation, ['id' => self::SITE_ID], ['request' => $this->requestIn('fr')]);

        $this->assertSame(self::SITE_ID, $resource->id);
        $this->assertSame('Développeur', $resource->role);
        $this->assertSame('Un site de préparation.', $resource->description);
        $this->assertSame('PHP, SQL', $resource->technologie);
        $this->assertSame(42, $resource->nbClic);
        $this->assertSame('/uploads/images/community/site/abc.png', $resource->imageUrl);
        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $resource->translations['role']);
    }

    public function testProvideFallsBackToEnglishForAnUnknownLocale(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createSiteItem());

        $resource = $this->provider->provide($this->operation, ['id' => self::SITE_ID], ['request' => $this->requestIn('de')]);

        $this->assertSame('Developer', $resource->role);
        $this->assertSame('A preparation site.', $resource->description);
    }

    public function testProvideUsesEnglishWithoutRequest(): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createSiteItem());

        $this->assertSame('Developer', $this->provider->provide($this->operation, ['id' => self::SITE_ID])->role);
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->provider->provide($this->operation, $uriVariables);
    }
}
