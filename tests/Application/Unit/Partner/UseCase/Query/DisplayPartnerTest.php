<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Query;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQuery;
use App\Application\Partner\UseCase\Query\DisplayPartner\DisplayPartnerQueryHandler;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayPartnerTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    public function testHandleReturnsThePublishedPartner(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findById')
            ->with($this->callback(static fn (PartnerId $id): bool => $id->equals(PartnerId::fromString(self::PARTNER_ID))))
            ->willReturn($this->createPartner(imageName: 'abc.png'));

        $item = new DisplayPartnerQueryHandler($repository)->handle(new DisplayPartnerQuery(self::PARTNER_ID));

        $this->assertSame(self::PARTNER_ID, $item->id);
        $this->assertSame(self::OWNER_ID, $item->ownerId);
        $this->assertSame('Café Crème', $item->title);
        $this->assertSame('cafe-creme', $item->slug);
        $this->assertSame('https://www.cafe-creme.fr', $item->url);
        $this->assertSame(['en' => 'A coffee shop.', 'fr' => 'Un café.'], $item->description);
        $this->assertSame(42, $item->clickCount);
        $this->assertSame('abc.png', $item->imageName);
    }

    public static function provideReadersOfAPendingPartner(): iterable
    {
        yield 'its owner' => [new DisplayPartnerQuery(self::PARTNER_ID, self::OWNER_ID), true];
        yield 'an administrator' => [new DisplayPartnerQuery(self::PARTNER_ID, self::OTHER_ID, true), true];
        yield 'another member' => [new DisplayPartnerQuery(self::PARTNER_ID, self::OTHER_ID), false];
        yield 'a visitor' => [new DisplayPartnerQuery(self::PARTNER_ID), false];
    }

    #[DataProvider('provideReadersOfAPendingPartner')]
    public function testHandleShowsAPendingPartnerOnlyToItsOwnerAndAdministrators(DisplayPartnerQuery $query, bool $visible): void
    {
        $repository = $this->createStub(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createPartner(published: false));

        if (!$visible) {
            $this->expectException(PartnerNotFoundException::class);
        }

        $this->assertFalse(new DisplayPartnerQueryHandler($repository)->handle($query)->published);
    }

    public function testHandleThrowsWhenPartnerNotFound(): void
    {
        $repository = $this->createStub(PartnerRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);

        $this->expectException(PartnerNotFoundException::class);

        new DisplayPartnerQueryHandler($repository)->handle(new DisplayPartnerQuery(self::PARTNER_ID));
    }

    /**
     * Une clé commune à deux lecteurs servirait à l'un ce que seul l'autre a le droit de voir.
     */
    public function testCacheKeySeparatesReadersWhoDoNotSeeTheSameThing(): void
    {
        $prefix = 'partner-item-' . self::PARTNER_ID;

        $this->assertSame($prefix . '-published', new DisplayPartnerQuery(self::PARTNER_ID)->cacheKey());
        $this->assertSame($prefix . '-viewer-' . self::OWNER_ID, new DisplayPartnerQuery(self::PARTNER_ID, self::OWNER_ID)->cacheKey());
        $this->assertSame($prefix . '-all', new DisplayPartnerQuery(self::PARTNER_ID, self::OWNER_ID, true)->cacheKey());
        $this->assertSame($prefix . '-all', new DisplayPartnerQuery(self::PARTNER_ID, self::OTHER_ID, true)->cacheKey());
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayPartnerQuery(self::PARTNER_ID);

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['partners'], $query->cacheTags());
    }
}
