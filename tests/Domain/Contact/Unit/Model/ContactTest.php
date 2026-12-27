<?php

declare(strict_types=1);

namespace App\Tests\Domain\Contact\Unit\Model;

use App\Domain\Contact\Event\ContactAcceptedEvent;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\Event\ContactIgnoredEvent;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\Exception\ContactAlreadyAnsweredException;
use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactAnswerDeniedException;
use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Exception\ContactRemovalDeniedException;
use App\Domain\Contact\Exception\ContactWithSelfException;
use App\Domain\Contact\Exception\InvalidContactAnswerException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactTest extends TestCase
{
    private const string CONTACT_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string EXISTING_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string REQUESTER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string RECIPIENT_ID = '550e8400-e29b-41d4-a716-446655440022';

    private const string STRANGER_ID = '550e8400-e29b-41d4-a716-446655440033';

    // ------------------------------------------------------------------ request

    public function testRequestBuildsAPendingRequest(): void
    {
        $now = new DateTimeImmutable('2026-01-01 10:00:00');

        $contact = $this->requestContact($now);

        $this->assertTrue($contact->getId()->equals(ContactId::fromString(self::CONTACT_ID)));
        $this->assertTrue($contact->getRequesterId()->equals($this->member(self::REQUESTER_ID)));
        $this->assertTrue($contact->getRecipientId()->equals($this->member(self::RECIPIENT_ID)));
        $this->assertSame(ContactStatus::Asked, $contact->getStatus());
        $this->assertSame($now, $contact->getCreatedAt());
        $this->assertSame($now, $contact->getUpdatedAt());

        $events = $contact->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ContactRequestedEvent::class, $events[0]);
        $this->assertSame(self::CONTACT_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testRequestRefusesToAddOneself(): void
    {
        $this->expectException(ContactWithSelfException::class);
        $this->expectExceptionMessage('You cannot add yourself to your contacts.');

        Contact::request(
            id: ContactId::fromString(self::CONTACT_ID),
            requesterId: $this->member(self::REQUESTER_ID),
            recipientId: $this->member(self::REQUESTER_ID),
            existing: null,
            requesterAcceptedContacts: 0,
            requesterSentRequests: 0,
            now: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    public static function provideExistingRequests(): iterable
    {
        yield 'already contacts, asked by me' => [self::REQUESTER_ID, self::RECIPIENT_ID, ContactStatus::Accepted, 'This member is already one of your contacts.'];
        yield 'already contacts, asked by them' => [self::RECIPIENT_ID, self::REQUESTER_ID, ContactStatus::Accepted, 'This member is already one of your contacts.'];
        yield 'my request is pending' => [self::REQUESTER_ID, self::RECIPIENT_ID, ContactStatus::Asked, 'You have already sent a request to this member.'];
        yield 'my request was ignored' => [self::REQUESTER_ID, self::RECIPIENT_ID, ContactStatus::Ignored, 'You have already sent a request to this member.'];
        yield 'their request is pending' => [self::RECIPIENT_ID, self::REQUESTER_ID, ContactStatus::Asked, 'This member has already sent you a request.'];
        yield 'I ignored their request' => [self::RECIPIENT_ID, self::REQUESTER_ID, ContactStatus::Ignored, 'This member has already sent you a request.'];
    }

    #[DataProvider('provideExistingRequests')]
    public function testRequestRefusesASecondRequestBetweenTheSameMembers(string $existingRequester, string $existingRecipient, ContactStatus $status, string $message): void
    {
        $this->expectException(ContactAlreadyExistsException::class);
        $this->expectExceptionMessage($message);

        $this->requestContact(
            new DateTimeImmutable('2026-01-01 10:00:00'),
            existing: $this->reconstituteContact(status: $status, requesterId: $existingRequester, recipientId: $existingRecipient, id: self::EXISTING_ID),
        );
    }

    public static function provideRequestersWithoutRoom(): iterable
    {
        yield 'contacts' => [Contact::MAX_CONTACTS, 0, 'You cannot have more than 200 contacts.'];
        yield 'sent requests' => [0, Contact::MAX_SENT_REQUESTS, 'You cannot have more than 50 unanswered requests. Withdraw one to send another.'];
    }

    #[DataProvider('provideRequestersWithoutRoom')]
    public function testRequestRefusesBeyondALimit(int $acceptedContacts, int $sentRequests, string $message): void
    {
        $this->expectException(ContactLimitReachedException::class);
        $this->expectExceptionMessage($message);

        $this->requestContact(new DateTimeImmutable('2026-01-01 10:00:00'), acceptedContacts: $acceptedContacts, sentRequests: $sentRequests);
    }

    public function testRequestIsAllowedJustBelowTheLimits(): void
    {
        $contact = $this->requestContact(
            new DateTimeImmutable('2026-01-01 10:00:00'),
            acceptedContacts: Contact::MAX_CONTACTS - 1,
            sentRequests: Contact::MAX_SENT_REQUESTS - 1,
        );

        $this->assertSame(ContactStatus::Asked, $contact->getStatus());
    }

    // ------------------------------------------------------------------ reconstitute

    public function testReconstituteRestoresTheStateWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $contact = $this->reconstituteContact(status: ContactStatus::Ignored, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertSame(ContactStatus::Ignored, $contact->getStatus());
        $this->assertTrue($contact->getRequesterId()->equals($this->member(self::REQUESTER_ID)));
        $this->assertTrue($contact->getRecipientId()->equals($this->member(self::RECIPIENT_ID)));
        $this->assertSame($createdAt, $contact->getCreatedAt());
        $this->assertSame($updatedAt, $contact->getUpdatedAt());
        $this->assertSame([], $contact->getDomainEvents());
    }

    // ------------------------------------------------------------------ answer

    public function testAnswerAcceptedMakesThemContacts(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $contact = $this->requestContact($createdAt);
        $contact->clearDomainEvents();

        $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Accepted, 0, 0, $now);

        $this->assertSame(ContactStatus::Accepted, $contact->getStatus());
        $this->assertSame($createdAt, $contact->getCreatedAt());
        $this->assertSame($now, $contact->getUpdatedAt());
        $this->assertCount(1, $contact->getDomainEvents());
        $this->assertInstanceOf(ContactAcceptedEvent::class, $contact->getDomainEvents()[0]);
        $this->assertSame($now, $contact->getDomainEvents()[0]->occurredOn());
    }

    public function testAnswerIgnoredLeavesTheRequestIgnored(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $contact = $this->requestContact(new DateTimeImmutable('2026-01-01 10:00:00'));
        $contact->clearDomainEvents();

        $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Ignored, 0, 0, $now);

        $this->assertSame(ContactStatus::Ignored, $contact->getStatus());
        $this->assertSame($now, $contact->getUpdatedAt());
        $this->assertCount(1, $contact->getDomainEvents());
        $this->assertInstanceOf(ContactIgnoredEvent::class, $contact->getDomainEvents()[0]);
    }

    public function testAnswerByAStrangerDoesNotRevealTheRequest(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->reconstituteContact()->answer($this->member(self::STRANGER_ID), ContactStatus::Accepted, 0, 0, new DateTimeImmutable('2026-02-01 10:00:00'));
    }

    public function testAnswerByTheRequesterIsDenied(): void
    {
        $this->expectException(ContactAnswerDeniedException::class);
        $this->expectExceptionMessage('Only the member who received this request can answer it.');

        $this->reconstituteContact()->answer($this->member(self::REQUESTER_ID), ContactStatus::Accepted, 0, 0, new DateTimeImmutable('2026-02-01 10:00:00'));
    }

    public function testAnswerAskedIsNotAnAnswer(): void
    {
        $this->expectException(InvalidContactAnswerException::class);
        $this->expectExceptionMessage('A request is answered with "accepted" or "ignored".');

        $this->reconstituteContact()->answer($this->member(self::RECIPIENT_ID), ContactStatus::Asked, 0, 0, new DateTimeImmutable('2026-02-01 10:00:00'));
    }

    public function testAnswerAcceptedIsStillPossibleOnAnIgnoredRequest(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $contact = $this->reconstituteContact(status: ContactStatus::Ignored);

        $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Accepted, 0, 0, $now);

        $this->assertSame(ContactStatus::Accepted, $contact->getStatus());
        $this->assertSame($now, $contact->getUpdatedAt());
        $this->assertCount(1, $contact->getDomainEvents());
        $this->assertInstanceOf(ContactAcceptedEvent::class, $contact->getDomainEvents()[0]);
    }

    public static function provideFinalAnswers(): iterable
    {
        yield 'accepted twice' => [ContactStatus::Accepted, ContactStatus::Accepted];
        yield 'ignored once accepted' => [ContactStatus::Accepted, ContactStatus::Ignored];
        yield 'ignored twice' => [ContactStatus::Ignored, ContactStatus::Ignored];
    }

    #[DataProvider('provideFinalAnswers')]
    public function testAnswerIsRefusedOnceSettled(ContactStatus $status, ContactStatus $answer): void
    {
        $contact = $this->reconstituteContact(status: $status);

        $this->expectException(ContactAlreadyAnsweredException::class);
        $this->expectExceptionMessage('This request has already been answered.');

        $contact->answer($this->member(self::RECIPIENT_ID), $answer, 0, 0, new DateTimeImmutable('2026-02-01 10:00:00'));
    }

    public static function provideMembersWithoutRoom(): iterable
    {
        yield 'the recipient' => [Contact::MAX_CONTACTS, 0, 'You cannot have more than 200 contacts.'];
        yield 'the requester' => [0, Contact::MAX_CONTACTS, 'This member already has 200 contacts, the maximum.'];
    }

    #[DataProvider('provideMembersWithoutRoom')]
    public function testAnswerAcceptedIsRefusedWhenAMemberHasAllTheirContacts(int $recipientContacts, int $requesterContacts, string $message): void
    {
        $contact = $this->reconstituteContact();

        try {
            $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Accepted, $recipientContacts, $requesterContacts, new DateTimeImmutable('2026-02-01 10:00:00'));
            $this->fail("La limite devait refuser l'acceptation.");
        } catch (ContactLimitReachedException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->assertSame(ContactStatus::Asked, $contact->getStatus());
        $this->assertSame([], $contact->getDomainEvents());
    }

    public function testAnswerAcceptedIsAllowedJustBelowTheLimit(): void
    {
        $contact = $this->reconstituteContact();

        $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Accepted, Contact::MAX_CONTACTS - 1, Contact::MAX_CONTACTS - 1, new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertSame(ContactStatus::Accepted, $contact->getStatus());
    }

    public function testAnswerIgnoredDoesNotDependOnTheLimit(): void
    {
        $contact = $this->reconstituteContact();

        $contact->answer($this->member(self::RECIPIENT_ID), ContactStatus::Ignored, Contact::MAX_CONTACTS, Contact::MAX_CONTACTS, new DateTimeImmutable('2026-02-01 10:00:00'));

        $this->assertSame(ContactStatus::Ignored, $contact->getStatus());
    }

    // ------------------------------------------------------------------ visibility

    public function testAssertVisibleToBothMembers(): void
    {
        $contact = $this->reconstituteContact();

        $contact->assertVisibleTo($this->member(self::REQUESTER_ID));
        $contact->assertVisibleTo($this->member(self::RECIPIENT_ID));

        $this->assertTrue($contact->involves($this->member(self::REQUESTER_ID)));
        $this->assertTrue($contact->involves($this->member(self::RECIPIENT_ID)));
    }

    public function testAssertVisibleToAStrangerThrowsNotFound(): void
    {
        $contact = $this->reconstituteContact();

        $this->assertFalse($contact->involves($this->member(self::STRANGER_ID)));

        $this->expectException(ContactNotFoundException::class);
        $this->expectExceptionMessage('Contact not found.');

        $contact->assertVisibleTo($this->member(self::STRANGER_ID));
    }

    // ------------------------------------------------------------------ removal

    public static function provideAllowedRemovals(): iterable
    {
        yield 'requester withdraws a pending request' => [ContactStatus::Asked, self::REQUESTER_ID];
        yield 'requester withdraws an ignored request' => [ContactStatus::Ignored, self::REQUESTER_ID];
        yield 'requester breaks the contact' => [ContactStatus::Accepted, self::REQUESTER_ID];
        yield 'recipient breaks the contact' => [ContactStatus::Accepted, self::RECIPIENT_ID];
    }

    #[DataProvider('provideAllowedRemovals')]
    public function testAssertRemovableByAllows(ContactStatus $status, string $memberId): void
    {
        $this->reconstituteContact(status: $status)->assertRemovableBy($this->member($memberId));

        $this->addToAssertionCount(1);
    }

    public static function provideRecipientsOfUnacceptedRequests(): iterable
    {
        yield 'pending' => [ContactStatus::Asked];
        yield 'ignored' => [ContactStatus::Ignored];
    }

    #[DataProvider('provideRecipientsOfUnacceptedRequests')]
    public function testAssertRemovableByTheRecipientOfAnUnacceptedRequestIsDenied(ContactStatus $status): void
    {
        $contact = $this->reconstituteContact(status: $status);

        $this->expectException(ContactRemovalDeniedException::class);
        $this->expectExceptionMessage('Only its author can withdraw a request that has not been accepted.');

        $contact->assertRemovableBy($this->member(self::RECIPIENT_ID));
    }

    public function testAssertRemovableByAStrangerThrowsNotFound(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->reconstituteContact(status: ContactStatus::Accepted)->assertRemovableBy($this->member(self::STRANGER_ID));
    }

    public function testDeleteRecordsTheFact(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $contact = $this->reconstituteContact();

        $contact->delete($now);

        $events = $contact->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ContactDeletedEvent::class, $events[0]);
        $this->assertSame(self::CONTACT_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    // ------------------------------------------------------------------ ce que chacun en voit

    public function testAnIgnoredRequestLooksPendingToItsAuthorOnly(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2026-01-05 10:00:00');
        $contact = $this->reconstituteContact(status: ContactStatus::Ignored, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertSame(ContactStatus::Asked, $contact->statusSeenBy($this->member(self::REQUESTER_ID)));
        $this->assertSame($createdAt, $contact->updatedAtSeenBy($this->member(self::REQUESTER_ID)));
        $this->assertSame(ContactStatus::Ignored, $contact->statusSeenBy($this->member(self::RECIPIENT_ID)));
        $this->assertSame($updatedAt, $contact->updatedAtSeenBy($this->member(self::RECIPIENT_ID)));
    }

    public function testBothMembersSeeAnAcceptedRequestAlike(): void
    {
        $updatedAt = new DateTimeImmutable('2026-01-05 10:00:00');
        $contact = $this->reconstituteContact(status: ContactStatus::Accepted, updatedAt: $updatedAt);

        foreach ([self::REQUESTER_ID, self::RECIPIENT_ID] as $member) {
            $this->assertSame(ContactStatus::Accepted, $contact->statusSeenBy($this->member($member)));
            $this->assertSame($updatedAt, $contact->updatedAtSeenBy($this->member($member)));
        }
    }

    // ------------------------------------------------------------------ helpers

    private function requestContact(DateTimeImmutable $now, ?Contact $existing = null, int $acceptedContacts = 0, int $sentRequests = 0): Contact
    {
        return Contact::request(
            id: ContactId::fromString(self::CONTACT_ID),
            requesterId: $this->member(self::REQUESTER_ID),
            recipientId: $this->member(self::RECIPIENT_ID),
            existing: $existing,
            requesterAcceptedContacts: $acceptedContacts,
            requesterSentRequests: $sentRequests,
            now: $now,
        );
    }

    private function reconstituteContact(
        ContactStatus $status = ContactStatus::Asked,
        string $requesterId = self::REQUESTER_ID,
        string $recipientId = self::RECIPIENT_ID,
        string $id = self::CONTACT_ID,
        ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $updatedAt = null,
    ): Contact {
        $createdAt ??= new DateTimeImmutable('2026-01-01 10:00:00');

        return Contact::reconstitute(
            id: ContactId::fromString($id),
            requesterId: $this->member($requesterId),
            recipientId: $this->member($recipientId),
            status: $status,
            createdAt: $createdAt,
            updatedAt: $updatedAt ?? $createdAt,
        );
    }

    private function member(string $id): MemberId
    {
        return MemberId::fromString($id);
    }
}
