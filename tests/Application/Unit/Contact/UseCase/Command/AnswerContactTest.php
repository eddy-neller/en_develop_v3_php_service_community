<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Command;

use App\Application\Contact\UseCase\Command\AnswerContact\AnswerContactCommand;
use App\Application\Contact\UseCase\Command\AnswerContact\AnswerContactCommandHandler;
use App\Domain\Contact\Event\ContactAcceptedEvent;
use App\Domain\Contact\Event\ContactIgnoredEvent;
use App\Domain\Contact\Exception\ContactAlreadyAnsweredException;
use App\Domain\Contact\Exception\ContactAnswerDeniedException;
use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Exception\InvalidContactAnswerException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnswerContactTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testTheRecipientAcceptsAndTheyBecomeContacts(): void
    {
        $this->storeContact();

        $item = $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'accepted'));

        $this->assertSame('accepted', $item->status);
        $this->assertSame('alice', $item->requester?->username);
        $this->assertSame('bob', $item->recipient?->username);
        $this->assertEquals($this->now(), $item->updatedAt);
        $this->assertSame(ContactStatus::Accepted, $this->contacts->contacts[ContactIds::CONTACT]->getStatus());
        $this->assertSame([ContactIds::CONTACT], $this->contacts->readForUpdate, 'La demande est relue sous verrou.');
        $this->assertSame([[ContactIds::ALICE, ContactIds::BOB]], $this->contacts->lockedMembers, 'Les deux membres sont verrouillés.');
        $this->assertSame([ContactAcceptedEvent::class], $this->eventBus->publishedClasses());
    }

    /**
     * La ligne, puis les membres, puis les comptes : compter avant le verrou laisserait deux
     * acceptations simultanées dépasser la limite.
     */
    public function testTheRequestAndItsMembersAreLockedBeforeCounting(): void
    {
        $this->storeContact();

        $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'accepted'));

        $this->assertSame(['findByIdForUpdate', 'lockMembers', 'countAcceptedOf', 'countAcceptedOf'], $this->contacts->calls);
    }

    public function testTheRecipientIgnores(): void
    {
        $this->storeContact();

        $item = $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'ignored'));

        $this->assertSame('ignored', $item->status);
        $this->assertSame([ContactIgnoredEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheRequesterCannotAnswer(): void
    {
        $this->storeContact();

        $this->expectException(ContactAnswerDeniedException::class);

        $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::ALICE, 'accepted'));
    }

    public function testAStrangerDoesNotSeeTheRequest(): void
    {
        $this->storeContact();

        $this->expectException(ContactNotFoundException::class);

        $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::CAROL, 'accepted'));
    }

    public function testTheRecipientAcceptsARequestIgnoredEarlier(): void
    {
        $this->storeContact(status: ContactStatus::Ignored);

        $item = $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'accepted'));

        $this->assertSame('accepted', $item->status);
        $this->assertSame([ContactAcceptedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAnAcceptedRequestIsNotAnsweredAgain(): void
    {
        $this->storeContact(status: ContactStatus::Accepted);

        $this->expectException(ContactAlreadyAnsweredException::class);

        $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'ignored'));
    }

    public static function provideMembersWithAllTheirContacts(): iterable
    {
        yield 'the recipient' => [ContactIds::BOB, 'You cannot have more than 200 contacts.'];
        yield 'the requester' => [ContactIds::ALICE, 'This member already has 200 contacts, the maximum.'];
    }

    #[DataProvider('provideMembersWithAllTheirContacts')]
    public function testAcceptingIsRefusedWhenAMemberHasAllTheirContacts(string $full, string $message): void
    {
        $this->storeContact();
        for ($i = 1; $i <= Contact::MAX_CONTACTS; ++$i) {
            $this->storeContact(
                requester: $full,
                recipient: sprintf('660e8400-e29b-41d4-a716-%012d', $i),
                status: ContactStatus::Accepted,
                id: sprintf('880e8400-e29b-41d4-a716-%012d', $i),
            );
        }

        $this->expectException(ContactLimitReachedException::class);
        $this->expectExceptionMessage($message);

        $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'accepted'));
    }

    public function testAnUnknownRequestIsRefused(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->handler()->handle(new AnswerContactCommand(ContactIds::UNKNOWN, ContactIds::BOB, 'accepted'));
    }

    public function testAnUnknownAnswerIsRefusedBeforeReadingAnything(): void
    {
        $this->storeContact();

        $this->expectException(InvalidContactAnswerException::class);

        try {
            $this->handler()->handle(new AnswerContactCommand(ContactIds::CONTACT, ContactIds::BOB, 'maybe'));
        } finally {
            $this->assertSame([], $this->contacts->readForUpdate);
        }
    }

    private function handler(): AnswerContactCommandHandler
    {
        return new AnswerContactCommandHandler($this->contacts, $this->members, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
