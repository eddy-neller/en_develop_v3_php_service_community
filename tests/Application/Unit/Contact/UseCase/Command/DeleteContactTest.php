<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Command;

use App\Application\Contact\UseCase\Command\DeleteContact\DeleteContactCommand;
use App\Application\Contact\UseCase\Command\DeleteContact\DeleteContactCommandHandler;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Exception\ContactRemovalDeniedException;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteContactTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testTheRequesterWithdrawsAPendingRequest(): void
    {
        $this->storeContact();

        $this->handler()->handle(new DeleteContactCommand(ContactIds::CONTACT, ContactIds::ALICE));

        $this->assertSame([], $this->contacts->contacts);
        $this->assertSame([ContactIds::CONTACT], $this->contacts->readForUpdate, 'La demande est relue sous verrou.');
        $this->assertSame([ContactDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheRecipientBreaksAnAcceptedContact(): void
    {
        $this->storeContact(status: ContactStatus::Accepted);

        $this->handler()->handle(new DeleteContactCommand(ContactIds::CONTACT, ContactIds::BOB));

        $this->assertSame([], $this->contacts->contacts);
    }

    public function testTheRecipientCannotWithdrawAPendingRequest(): void
    {
        $this->storeContact();

        $this->expectException(ContactRemovalDeniedException::class);

        try {
            $this->handler()->handle(new DeleteContactCommand(ContactIds::CONTACT, ContactIds::BOB));
        } finally {
            $this->assertArrayHasKey(ContactIds::CONTACT, $this->contacts->contacts);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    public function testAnUnknownRequestIsRefused(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->handler()->handle(new DeleteContactCommand(ContactIds::UNKNOWN, ContactIds::ALICE));
    }

    private function handler(): DeleteContactCommandHandler
    {
        return new DeleteContactCommandHandler($this->contacts, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
