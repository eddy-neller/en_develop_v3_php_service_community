<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Command;

use App\Application\Contact\UseCase\Command\DeleteMemberContacts\DeleteMemberContactsCommand;
use App\Application\Contact\UseCase\Command\DeleteMemberContacts\DeleteMemberContactsCommandHandler;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteMemberContactsTest extends TestCase
{
    use ContactTestTrait;

    private const string THIRD = '770e8400-e29b-41d4-a716-446655440003';

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testEveryRequestOfTheDeletedAccountGoesOnBothSides(): void
    {
        $this->storeContact(ContactIds::ALICE, ContactIds::BOB, ContactStatus::Accepted);
        $this->storeContact(ContactIds::CAROL, ContactIds::ALICE, ContactStatus::Ignored, ContactIds::OTHER_CONTACT);
        $this->storeContact(ContactIds::BOB, ContactIds::CAROL, id: self::THIRD);

        $this->handler()->handle(new DeleteMemberContactsCommand(ContactIds::ALICE));

        $this->assertSame([self::THIRD], array_keys($this->contacts->contacts));
        $this->assertSame([ContactDeletedEvent::class, ContactDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testReplayedItChangesNothing(): void
    {
        $this->handler()->handle(new DeleteMemberContactsCommand(ContactIds::ALICE));

        $this->assertSame([], $this->eventBus->published);
    }

    private function handler(): DeleteMemberContactsCommandHandler
    {
        return new DeleteMemberContactsCommandHandler($this->contacts, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
