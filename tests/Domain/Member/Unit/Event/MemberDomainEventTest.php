<?php

declare(strict_types=1);

namespace App\Tests\Domain\Member\Unit\Event;

use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Event\MemberDomainEventInterface;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\ValueObject\UserAccountId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du membre : chacun désigne le membre par le compte
 * d'identity qu'il reflète, porte l'instant du fait et garde son nom.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class MemberDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440042';

    /**
     * @param Closure(UserAccountId, DateTimeImmutable): MemberDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsAggregate(Closure $factory, string $expectedName): void
    {
        $userAccountId = UserAccountId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-15 10:00:00');

        $event = $factory($userAccountId, $occurredOn);

        $this->assertSame($userAccountId, $event->getUserAccountId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(UserAccountId, DateTimeImmutable): MemberDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'deleted' => [static fn (UserAccountId $id, DateTimeImmutable $at): MemberDomainEventInterface => new MemberDeletedEvent($id, $at), 'community.member.deleted'];
        yield 'provisioned' => [static fn (UserAccountId $id, DateTimeImmutable $at): MemberDomainEventInterface => new MemberProvisionedEvent($id, $at), 'community.member.provisioned'];
        yield 'renamed' => [static fn (UserAccountId $id, DateTimeImmutable $at): MemberDomainEventInterface => new MemberRenamedEvent($id, $at), 'community.member.renamed'];
    }
}
