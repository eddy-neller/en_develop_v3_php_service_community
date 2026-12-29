<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Command;

use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommand;
use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommandHandler;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\Contact\Exception\DeletedRequesterException;
use App\Domain\Contact\Exception\UnknownContactMemberException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * Compter avant le verrou laisserait deux demandes simultanées dépasser la limite.
     */
    public function testTheMembersAreLockedBeforeAnythingIsReadOrCounted(): void
    {
        $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));

        $this->assertSame('lockMembers', $this->contacts->calls[0]);
        $this->assertEqualsCanonicalizing(['lockMembers', 'findBetween', 'countAcceptedOf', 'countUnacceptedSentBy'], $this->contacts->calls);
    }

    public function testARequesterNotYetKnownHereMayAsk(): void
    {
        $item = $this->handler()->handle(new RequestContactCommand(ContactIds::CAROL, ContactIds::BOB));

        $this->assertSame(ContactIds::CAROL, $item->requesterId);
        $this->assertNull($item->requester);
    }

    public function testADeletedRequesterMayNotAsk(): void
    {
        $this->members->deleted = [ContactIds::CAROL];

        $this->expectException(DeletedRequesterException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->handler()->handle(new RequestContactCommand(ContactIds::CAROL, ContactIds::BOB));
        } finally {
            $this->assertSame([], $this->contacts->contacts);
            $this->assertSame([], $this->eventBus->published);
        }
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

    public static function provideRequestersWithoutRoom(): iterable
    {
        yield 'all their contacts' => [Contact::MAX_CONTACTS, ContactStatus::Accepted, 'You cannot have more than 200 contacts.'];
        yield 'all their requests, pending' => [Contact::MAX_SENT_REQUESTS, ContactStatus::Asked, 'You cannot have more than 50 unanswered requests.'];
        yield 'all their requests, ignored' => [Contact::MAX_SENT_REQUESTS, ContactStatus::Ignored, 'You cannot have more than 50 unanswered requests.'];
    }

    #[DataProvider('provideRequestersWithoutRoom')]
    public function testTheRequesterLimitsAreCounted(int $count, ContactStatus $status, string $message): void
    {
        $this->storeContactsOfAlice($count, $status);

        $this->expectException(ContactLimitReachedException::class);
        $this->expectExceptionMessage($message);

        $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));
    }

    public function testReceivedRequestsDoNotCountInTheLimit(): void
    {
        $this->storeContactsOfAlice(Contact::MAX_SENT_REQUESTS, ContactStatus::Asked, received: true);

        $item = $this->handler()->handle(new RequestContactCommand(ContactIds::ALICE, ContactIds::BOB));

        $this->assertSame('asked', $item->status);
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

    private function storeContactsOfAlice(int $count, ContactStatus $status, bool $received = false): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $other = sprintf('660e8400-e29b-41d4-a716-%012d', $i);

            $this->storeContact(
                requester: $received ? $other : ContactIds::ALICE,
                recipient: $received ? ContactIds::ALICE : $other,
                status: $status,
                id: sprintf('880e8400-e29b-41d4-a716-%012d', $i),
            );
        }
    }

    private function handler(): RequestContactCommandHandler
    {
        return new RequestContactCommandHandler($this->contacts, $this->members, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
