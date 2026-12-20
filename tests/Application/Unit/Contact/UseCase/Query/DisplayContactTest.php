<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Query;

use App\Application\Contact\UseCase\Query\DisplayContact\DisplayContactQuery;
use App\Application\Contact\UseCase\Query\DisplayContact\DisplayContactQueryHandler;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayContactTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testEitherMemberReadsTheRequest(): void
    {
        $this->storeContact();

        foreach ([ContactIds::ALICE, ContactIds::BOB] as $viewer) {
            $item = $this->handler()->handle(new DisplayContactQuery(ContactIds::CONTACT, $viewer));

            $this->assertSame(ContactIds::CONTACT, $item->id);
            $this->assertSame('alice', $item->requester?->username);
            $this->assertSame('bob', $item->recipient?->username);
        }
    }

    public function testAStrangerDoesNotSeeIt(): void
    {
        $this->storeContact();

        $this->expectException(ContactNotFoundException::class);

        $this->handler()->handle(new DisplayContactQuery(ContactIds::CONTACT, ContactIds::CAROL));
    }

    public function testAnUnknownRequestIsNotFound(): void
    {
        $this->expectException(ContactNotFoundException::class);

        $this->handler()->handle(new DisplayContactQuery(ContactIds::UNKNOWN, ContactIds::ALICE));
    }

    private function handler(): DisplayContactQueryHandler
    {
        return new DisplayContactQueryHandler($this->contacts, $this->members);
    }
}
