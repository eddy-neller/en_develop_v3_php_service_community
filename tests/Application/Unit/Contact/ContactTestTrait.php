<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Tests\Application\Unit\Contact\Double\InMemoryContactMemberDirectory;
use App\Tests\Application\Unit\Contact\Double\InMemoryContactRepository;
use App\Tests\Application\Unit\Contact\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Les doubles du carnet, et de quoi y poser une demande. `ALICE` est connue de l'annuaire sous le
 * pseudo « alice », `BOB` sous « bob » ; `CAROL` n'y est pas.
 */
trait ContactTestTrait
{
    private InMemoryContactRepository $contacts;

    private InMemoryContactMemberDirectory $members;

    private RecordingEventBus $eventBus;

    private function setUpContacts(): void
    {
        $this->contacts = new InMemoryContactRepository();
        $this->members = new InMemoryContactMemberDirectory();
        $this->eventBus = new RecordingEventBus();

        $this->members->know(ContactIds::ALICE, 'alice');
        $this->members->know(ContactIds::BOB, 'bob');
    }

    private function storeContact(
        string $requester = ContactIds::ALICE,
        string $recipient = ContactIds::BOB,
        ContactStatus $status = ContactStatus::Asked,
        string $id = ContactIds::CONTACT,
    ): Contact {
        $contact = Contact::reconstitute(
            id: ContactId::fromString($id),
            requesterId: MemberId::fromString($requester),
            recipientId: MemberId::fromString($recipient),
            status: $status,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->contacts->add($contact);

        return $contact;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-02-01 10:00:00');
    }

    private function clock(): ClockInterface
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now());

        return $clock;
    }

    private function transactional(): TransactionalInterface
    {
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $transactional;
    }
}
