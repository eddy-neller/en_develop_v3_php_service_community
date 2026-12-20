<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Query;

use App\Application\Contact\UseCase\Query\DisplayReceivedContactCount\DisplayReceivedContactCountQuery;
use App\Application\Contact\UseCase\Query\DisplayReceivedContactCount\DisplayReceivedContactCountQueryHandler;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayReceivedContactCountTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testItCountsTheRequestsAwaitingTheMembersAnswer(): void
    {
        $this->storeContact(ContactIds::ALICE, ContactIds::BOB);
        $this->storeContact(ContactIds::CAROL, ContactIds::BOB, ContactStatus::Ignored, ContactIds::OTHER_CONTACT);

        $this->assertSame(1, $this->handler()->handle(new DisplayReceivedContactCountQuery(ContactIds::BOB))->count);
        $this->assertSame(0, $this->handler()->handle(new DisplayReceivedContactCountQuery(ContactIds::ALICE))->count);
    }

    private function handler(): DisplayReceivedContactCountQueryHandler
    {
        return new DisplayReceivedContactCountQueryHandler($this->contacts);
    }
}
