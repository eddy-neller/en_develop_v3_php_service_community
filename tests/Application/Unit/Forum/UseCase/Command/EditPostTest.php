<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Command;

use App\Application\Forum\UseCase\Command\EditPost\EditPostCommand;
use App\Application\Forum\UseCase\Command\EditPost\EditPostCommandHandler;
use App\Domain\Forum\Event\PostEditedEvent;
use App\Domain\Forum\Exception\ForumEditDeniedException;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\TestCase;

final class EditPostTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    public function testTheAuthorCorrectsTheirReply(): void
    {
        $this->storePost();

        $item = $this->handler()->handle(new EditPostCommand(ForumIds::REPLY, ForumIds::OTHER_MEMBER, false, 'Thanks a lot for the welcome.'));

        $this->assertSame('Thanks a lot for the welcome.', $item->content);
        $this->assertEquals($this->now(), $item->updatedAt);
        $this->assertSame('other', $item->author?->username);
        $this->assertSame([PostEditedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAModeratorCorrectsAnyReply(): void
    {
        $this->storePost();

        $item = $this->handler()->handle(new EditPostCommand(ForumIds::REPLY, ForumIds::MEMBER, true, 'Thanks a lot for the welcome.'));

        $this->assertSame('Thanks a lot for the welcome.', $item->content);
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storePost();

        $this->expectException(ForumEditDeniedException::class);

        $this->handler()->handle(new EditPostCommand(ForumIds::REPLY, ForumIds::MEMBER, false, 'Thanks a lot for the welcome.'));
    }

    public function testAnUnknownPostIsRefused(): void
    {
        $this->expectException(PostNotFoundException::class);

        $this->handler()->handle(new EditPostCommand(ForumIds::UNKNOWN, null, true, 'Thanks a lot for the welcome.'));
    }

    private function handler(): EditPostCommandHandler
    {
        return new EditPostCommandHandler($this->posts, $this->authors, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
