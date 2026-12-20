<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Command;

use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommand;
use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommandHandler;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\Contact\Exception\UnknownContactMemberException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class RequestContactTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testItSendsAPendingRequestAndShowsBothMembers(): void
    {
        $item = $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));

        $this->assertSame(ContactIds::NEXT, $item->id);
        $this->assertSame('asked', $item->status);
        $this->assertSame(ContactIds::ALICE, $item->requesterId);
        $this->assertSame('alice', $item->requester?->username);
        $this->assertSame(ContactIds::BOB, $item->recipientId);
        $this->assertSame('bob', $item->recipient?->username);
        $this->assertEquals($this->now(), $item->createdAt);

        $this->assertArrayHasKey(ContactIds::NEXT, $this->contacts->contacts);
        $this->assertSame([[ContactIds::ALICE, ContactIds::BOB]], $this->contacts->lockedMembers, 'Les deux membres sont verrouillés avant de décider.');
        $this->assertSame([ContactRequestedEvent::class], $this->eventBus->publishedClasses());
        $this->assertCount(1, $this->members->calls);
    }

    public function testARequesterNotYetKnownHereMayAsk(): void
    {
        $item = $this->handler()->handle(new RequestContactCommand(ContactIds::CAROL, ContactIds::BOB));

        $this->assertSame(ContactIds::CAROL, $item->requesterId);
        $this->assertNull($item->requester);
    }

    public function testTheRecipientMustBeAKnownMember(): void
    {
        $this->expectException(UnknownContactMemberException::class);
        $this->expectExceptionMessage('No member matches this account.');

        try {
            $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::CAROL));
        } finally {
            $this->assertSame([], $this->contacts->contacts);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    public function testASecondRequestBetweenTheSameMembersIsRefused(): void
    {
        $this->storeContact(ContactIds::BOB, ContactIds::ALICE);

        $this->expectException(ContactAlreadyExistsException::class);
        $this->expectExceptionMessage('This member has already sent you a request.');

        $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));
    }

    public function testTheRequesterLimitIsCountedUnderLock(): void
    {
        for ($i = 0; $i < Contact::MAX_ACTIVE_CONTACTS; ++$i) {
            $this->storeContact(ContactIds::ALICE, sprintf('660e8400-e29b-41d4-a716-%012d', $i), ContactStatus::Accepted, sprintf('880e8400-e29b-41d4-a716-%012d', $i));
        }

        $this->expectException(ContactLimitReachedException::class);

        $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));
    }

    public function testAnInvalidIdentifierIsRefusedBeforeAnyLock(): void
    {
        $this->expectException(InvalidUuidException::class);

        try {
            $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, 'not-a-uuid'));
        } finally {
            $this->assertSame([], $this->contacts->lockedMembers);
        }
    }

    private function handler(): RequestContactCommandHandler
    {
        return new RequestContactCommandHandler($this->contacts, $this->members, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
