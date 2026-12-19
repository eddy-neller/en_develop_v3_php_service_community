<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\EditComment\EditCommentCommand;
use App\Application\News\UseCase\Command\EditComment\EditCommentCommandHandler;
use App\Domain\News\Event\CommentEditedEvent;
use App\Domain\News\Exception\CommentEditDeniedException;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Exception\InvalidCommentContentException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class EditCommentTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testItsAuthorEditsIt(): void
    {
        $this->storeComment();

        $item = $this->handler()->handle(new EditCommentCommand(NewsIds::COMMENT, NewsIds::MEMBER, false, 'Nice reading.'));

        $this->assertSame('Nice reading.', $item->content);
        $this->assertSame('member', $item->author?->username);
        $this->assertSame('2026-02-01 10:00:00', $item->updatedAt->format('Y-m-d H:i:s'));
        $this->assertSame([CommentEditedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testAModeratorEditsAnyCommentEvenWithoutAuthor(): void
    {
        $this->storeComment(null);

        $item = $this->handler()->handle(new EditCommentCommand(NewsIds::COMMENT, NewsIds::MODERATOR, true, 'Moderated.'));

        $this->assertSame('Moderated.', $item->content);
        $this->assertNull($item->author);
    }

    public function testAnotherMemberIsDenied(): void
    {
        $this->storeComment();

        $this->expectException(CommentEditDeniedException::class);

        $this->handler()->handle(new EditCommentCommand(NewsIds::COMMENT, NewsIds::OTHER_MEMBER, false, 'Hijacked.'));
    }

    public function testAnInvalidContentIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(InvalidCommentContentException::class);

        $this->handler()->handle(new EditCommentCommand(NewsIds::UNKNOWN, null, true, ''));
    }

    public function testAnUnknownCommentIsRefused(): void
    {
        $this->expectException(CommentNotFoundException::class);

        $this->handler()->handle(new EditCommentCommand(NewsIds::UNKNOWN, null, true, 'Nice reading.'));
    }

    private function handler(): EditCommentCommandHandler
    {
        return new EditCommentCommandHandler($this->comments, $this->authors, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
