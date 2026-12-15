<?php

declare(strict_types=1);

namespace App\Tests\Domain\Member\Unit\Model;

use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Event\MemberProfileUpdatedEvent;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\Event\MemberUserbarReplacedEvent;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    public function testProvisionCreatesAnActiveMemberWithItsUsername(): void
    {
        $asOf = new DateTimeImmutable('2026-12-01 09:00:00');
        $now = new DateTimeImmutable('2026-12-01 09:00:05');

        $member = Member::provision($this->account(), MemberUsername::fromString('venom'), $asOf, $now);

        $this->assertTrue($member->getUserAccountId()->equals($this->account()));
        $this->assertSame('venom', $member->getUsername()?->toString());
        $this->assertSame($asOf, $member->getUsernameAsOf());
        $this->assertSame(MemberStatus::Active, $member->getStatus());
        $this->assertFalse($member->isDeleted());
        $this->assertSame($now, $member->getCreatedAt());
        $this->assertSame($now, $member->getUpdatedAt());
    }

    public function testProvisionRecordsTheProvisionedEvent(): void
    {
        $now = new DateTimeImmutable('2026-12-01 09:00:05');

        $events = Member::provision($this->account(), null, new DateTimeImmutable('2026-12-01 09:00:00'), $now)->getDomainEvents();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberProvisionedEvent::class, $events[0]);
        $this->assertTrue($events[0]->getUserAccountId()->equals($this->account()));
        $this->assertSame(self::ACCOUNT, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.member.provisioned', $events[0]->eventName());
    }

    public function testProvisionWithoutUsernameLeavesItUndated(): void
    {
        $member = Member::provision($this->account(), null, new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable());

        $this->assertNull($member->getUsername());
        $this->assertNull($member->getUsernameAsOf());
    }

    public function testTombstoneCreatesADeletedMemberWithoutUsername(): void
    {
        $now = new DateTimeImmutable('2026-12-01 09:00:00');

        $member = Member::tombstone($this->account(), $now);

        $this->assertTrue($member->isDeleted());
        $this->assertNull($member->getUsername());
        $this->assertSame($now, $member->getCreatedAt());
        $events = $member->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberDeletedEvent::class, $events[0]);
        $this->assertSame('community.member.deleted', $events[0]->eventName());
    }

    public function testReconstituteRestoresThePersistedState(): void
    {
        $asOf = new DateTimeImmutable('2026-12-01 09:00:00');
        $createdAt = new DateTimeImmutable('2026-12-01 09:00:05');
        $updatedAt = new DateTimeImmutable('2026-12-02 10:00:00');

        $member = Member::reconstitute($this->account(), MemberUsername::fromString('venom'), $asOf, MemberStatus::Active, $createdAt, $updatedAt);

        $this->assertSame('venom', $member->getUsername()?->toString());
        $this->assertSame($asOf, $member->getUsernameAsOf());
        $this->assertSame($createdAt, $member->getCreatedAt());
        $this->assertSame($updatedAt, $member->getUpdatedAt());
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testLearnUsernameAppliesANewerUsername(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $asOf = new DateTimeImmutable('2026-12-02 09:00:00');
        $now = new DateTimeImmutable('2026-12-02 09:00:01');

        $member->learnUsername(MemberUsername::fromString('eddy'), $asOf, $now);

        $this->assertSame('eddy', $member->getUsername()?->toString());
        $this->assertSame($asOf, $member->getUsernameAsOf());
        $this->assertSame($now, $member->getUpdatedAt());
        $events = $member->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberRenamedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
        $this->assertSame('community.member.renamed', $events[0]->eventName());
    }

    public function testLearnUsernameIgnoresAnOlderFact(): void
    {
        $member = $this->member('eddy', '2026-12-02 09:00:00');

        $member->learnUsername(MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-03 09:00:00'));

        $this->assertSame('eddy', $member->getUsername()?->toString());
        $this->assertSame('2026-12-01 10:00:00', $member->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testLearnUsernameIgnoresTheRedeliveryOfTheAppliedFact(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');

        $member->learnUsername(MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-03 09:00:00'));

        $this->assertSame('2026-12-01 10:00:00', $member->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testLearnUsernameBreaksASameSecondTieByArrival(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');

        $member->learnUsername(MemberUsername::fromString('eddy'), new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-03 09:00:00'));

        $this->assertSame('eddy', $member->getUsername()?->toString());
        $this->assertCount(1, $member->getDomainEvents());
    }

    public function testLearnUsernameAdvancesTheDateOfAnUnchangedUsername(): void
    {
        // Renommages A (1), B (2) puis A (3), recus dans l'ordre 1, 3, 2 : le B en retard ne doit
        // pas ecraser le A final.
        $member = $this->member('venom', '2026-12-01 09:00:00');

        $member->learnUsername(MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-03 09:00:00'), new DateTimeImmutable('2026-12-03 09:00:01'));
        $member->learnUsername(MemberUsername::fromString('eddy'), new DateTimeImmutable('2026-12-02 09:00:00'), new DateTimeImmutable('2026-12-03 09:00:02'));

        $this->assertSame('venom', $member->getUsername()?->toString());
        $this->assertSame('2026-12-03 09:00:00', $member->getUsernameAsOf()?->format('Y-m-d H:i:s'));
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testLearnUsernameGivesAFirstUsernameToAMemberProvisionedWithout(): void
    {
        $member = Member::provision($this->account(), null, new DateTimeImmutable('2026-12-01 09:00:00'), new DateTimeImmutable('2026-12-01 09:00:00'));
        $member->clearDomainEvents();

        $member->learnUsername(MemberUsername::fromString('venom'), new DateTimeImmutable('2026-11-30 09:00:00'), new DateTimeImmutable('2026-12-02 09:00:00'));

        $this->assertSame('venom', $member->getUsername()?->toString());
        $this->assertCount(1, $member->getDomainEvents());
    }

    public function testLearnUsernameNeverRevivesADeletedMember(): void
    {
        $member = Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00'));
        $member->clearDomainEvents();

        $member->learnUsername(MemberUsername::fromString('venom'), new DateTimeImmutable('2026-12-02 09:00:00'), new DateTimeImmutable('2026-12-02 09:00:01'));

        $this->assertTrue($member->isDeleted());
        $this->assertNull($member->getUsername());
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testDeleteTurnsTheMemberIntoATombstoneAndForgetsItsUsername(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $now = new DateTimeImmutable('2026-12-04 09:00:00');

        $member->delete($now);

        $this->assertTrue($member->isDeleted());
        $this->assertSame(MemberStatus::Deleted, $member->getStatus());
        $this->assertNull($member->getUsername());
        $this->assertNull($member->getUsernameAsOf());
        $this->assertSame($now, $member->getUpdatedAt());
        $this->assertSame('2026-12-01 10:00:00', $member->getCreatedAt()->format('Y-m-d H:i:s'));
        $events = $member->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberDeletedEvent::class, $events[0]);
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testDeleteIsIdempotent(): void
    {
        $member = Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00'));
        $member->clearDomainEvents();

        $member->delete(new DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertSame('2026-12-01 09:00:00', $member->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testUpdateProfileReplacesTheProfileAndRecordsTheFact(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $now = new DateTimeImmutable('2026-12-04 09:00:00');

        $member->updateProfile(MemberProfile::fromArray(['city' => 'Paris']), $now);

        $this->assertSame('Paris', $member->getProfile()->getCity());
        $this->assertSame($now, $member->getUpdatedAt());
        $events = $member->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberProfileUpdatedEvent::class, $events[0]);
    }

    public function testUpdateProfileWithTheSameProfileChangesNothing(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $member->updateProfile(MemberProfile::fromArray(['city' => 'Paris']), new DateTimeImmutable('2026-12-02 09:00:00'));
        $member->clearDomainEvents();

        $member->updateProfile(MemberProfile::fromArray(['city' => 'Paris']), new DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertSame('2026-12-02 09:00:00', $member->getUpdatedAt()->format('Y-m-d H:i:s'));
        $this->assertSame([], $member->getDomainEvents());
    }

    public function testUpdateProfileRefusesADeletedMember(): void
    {
        $member = Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00'));

        $this->expectException(MemberNotFoundException::class);

        $member->updateProfile(MemberProfile::fromArray(['city' => 'Paris']), new DateTimeImmutable('2026-12-04 09:00:00'));
    }

    public function testReplaceUserbarRecordsTheFact(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $now = new DateTimeImmutable('2026-12-04 09:00:00');

        $member->replaceUserbar('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', $now);

        $this->assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', $member->getUserbarName());
        $this->assertSame($now, $member->getUpdatedAt());
        $events = $member->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MemberUserbarReplacedEvent::class, $events[0]);
    }

    public function testReplaceUserbarRefusesADeletedMember(): void
    {
        $member = Member::tombstone($this->account(), new DateTimeImmutable('2026-12-01 09:00:00'));

        $this->expectException(MemberNotFoundException::class);

        $member->replaceUserbar('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', new DateTimeImmutable('2026-12-04 09:00:00'));
    }

    public function testDeleteForgetsTheProfileAndTheUserbar(): void
    {
        $member = $this->member('venom', '2026-12-01 09:00:00');
        $member->updateProfile(MemberProfile::fromArray(['signature' => 'Salut']), new DateTimeImmutable('2026-12-02 09:00:00'));
        $member->replaceUserbar('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif', new DateTimeImmutable('2026-12-02 09:00:00'));

        $member->delete(new DateTimeImmutable('2026-12-04 09:00:00'));

        $this->assertTrue($member->getProfile()->equals(MemberProfile::empty()));
        $this->assertNull($member->getUserbarName());
    }

    private function account(): UserAccountId
    {
        return UserAccountId::fromString(self::ACCOUNT);
    }

    /**
     * Membre persiste, cree et mis a jour le 2026-12-01 a 10:00, sans evenement en attente.
     */
    private function member(string $username, string $asOf): Member
    {
        return Member::reconstitute(
            $this->account(),
            MemberUsername::fromString($username),
            new DateTimeImmutable($asOf),
            MemberStatus::Active,
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-01 10:00:00'),
        );
    }
}
