<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Query;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Query\DisplayListPartner\DisplayListPartnerQuery;
use App\Application\Partner\UseCase\Query\DisplayListPartner\DisplayListPartnerQueryHandler;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListPartnerTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string ALICE = '550e8400-e29b-41d4-a716-446655440011';

    private const string BOB = '550e8400-e29b-41d4-a716-446655440022';

    public function testHandleListsTheMostClickedFirstByDefault(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(null, false, null, null, ['nbClic' => 'DESC'], 1, 30)
            ->willReturn(['items' => [$this->createPartner(imageName: 'abc.png')], 'totalItems' => 1, 'totalPages' => 1]);

        $list = new DisplayListPartnerQueryHandler($repository)->handle(new DisplayListPartnerQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame('abc.png', $list->items[0]->imageName);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandlePassesTheReaderTheFilterAndThePageOn(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(
                $this->callback(static fn (PartnerOwnerId $viewer): bool => self::ALICE === $viewer->toString()),
                true,
                false,
                'Café',
                ['title' => 'ASC'],
                2,
                5,
            )
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        $list = new DisplayListPartnerQueryHandler($repository)->handle(new DisplayListPartnerQuery(
            page: '2',
            itemsPerPage: '5',
            orderBy: ['title' => 'ASC'],
            published: false,
            viewerId: self::ALICE,
            includeUnpublished: true,
            search: ' Café ',
        ));

        $this->assertSame([], $list->items);
    }

    public function testABlankSearchIsIgnored(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(null, false, null, null, ['nbClic' => 'DESC'], 1, 30)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        new DisplayListPartnerQueryHandler($repository)->handle(new DisplayListPartnerQuery(search: '  '));
    }

    /**
     * Les mêmes champs dans un autre ordre donnent une autre liste : une clé commune servirait l'une
     * pour l'autre.
     */
    public function testCacheKeyDependsOnTheOrderOfSortFields(): void
    {
        $this->assertNotSame(
            new DisplayListPartnerQuery(orderBy: ['title' => 'ASC', 'nbClic' => 'DESC'])->cacheKey(),
            new DisplayListPartnerQuery(orderBy: ['nbClic' => 'DESC', 'title' => 'ASC'])->cacheKey(),
        );
    }

    /**
     * Une clé commune à deux lecteurs servirait à l'un la liste que seul l'autre a le droit de voir.
     */
    public function testCacheKeySeparatesReadersWhoDoNotSeeTheSameThing(): void
    {
        $keys = [
            new DisplayListPartnerQuery()->cacheKey(),
            new DisplayListPartnerQuery(viewerId: self::ALICE)->cacheKey(),
            new DisplayListPartnerQuery(viewerId: self::BOB)->cacheKey(),
            new DisplayListPartnerQuery(includeUnpublished: true)->cacheKey(),
            new DisplayListPartnerQuery(search: 'cafe')->cacheKey(),
        ];

        $this->assertCount(5, array_unique($keys));
        $this->assertSame(
            new DisplayListPartnerQuery(viewerId: self::ALICE, includeUnpublished: true)->cacheKey(),
            new DisplayListPartnerQuery(viewerId: self::BOB, includeUnpublished: true)->cacheKey(),
            'Les administrateurs voient la même liste.',
        );
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayListPartnerQuery();

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['partners'], $query->cacheTags());
    }
}
