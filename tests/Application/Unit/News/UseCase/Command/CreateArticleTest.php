<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\CreateArticle\CreateArticleCommand;
use App\Application\News\UseCase\Command\CreateArticle\CreateArticleCommandHandler;
use App\Domain\News\Event\ArticleCreatedEvent;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Exception\DeletedAuthorException;
use App\Domain\News\Exception\InvalidArticleContentException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class CreateArticleTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testTheArticleIsBornPendingWithItsAuthor(): void
    {
        $item = $this->handler()->handle(new CreateArticleCommand(
            NewsIds::MODERATOR,
            ['en' => 'Site launch', 'fr' => 'Lancement du site'],
            ['en' => 'The site is online.'],
        ));

        $this->assertSame($this->articles->nextId, $item->id);
        $this->assertFalse($item->published);
        $this->assertSame('site-launch', $item->slug);
        $this->assertSame(['en' => 'Site launch', 'fr' => 'Lancement du site'], $item->title);
        $this->assertSame(NewsIds::MODERATOR, $item->authorId);
        $this->assertSame('mod', $item->author?->username);
        $this->assertSame(0, $item->commentCount);
        $this->assertNull($item->imageName);
        $this->assertArrayHasKey($this->articles->nextId, $this->articles->articles);
        $this->assertSame([ArticleCreatedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([[NewsIds::MODERATOR]], $this->authors->calls);
    }

    public function testAnAuthorNotYetKnownHereStillWrites(): void
    {
        $item = $this->handler()->handle(new CreateArticleCommand(NewsIds::OTHER_MODERATOR, ['en' => 'Site launch'], ['en' => 'The site is online.']));

        $this->assertSame(NewsIds::OTHER_MODERATOR, $item->authorId);
        $this->assertNull($item->author);
    }

    public function testATakenTitleIsAConflict(): void
    {
        $this->storeArticle();

        $this->expectException(ArticleTitleAlreadyUsedException::class);

        $this->handler()->handle(new CreateArticleCommand(NewsIds::MODERATOR, ['en' => 'Site launch'], ['en' => 'Another text.']));
    }

    public function testAnInvalidContentIsRefusedBeforeAnythingIsStored(): void
    {
        try {
            $this->handler()->handle(new CreateArticleCommand(NewsIds::MODERATOR, ['en' => 'Site launch'], ['en' => 'A']));
            $this->fail('A one-character content must be refused.');
        } catch (InvalidArticleContentException) {
            $this->assertSame([], $this->articles->articles);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    public function testADeletedAuthorMayNotWrite(): void
    {
        $this->authors->deleted = [NewsIds::MODERATOR];

        $this->expectException(DeletedAuthorException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->handler()->handle(new CreateArticleCommand(NewsIds::MODERATOR, ['en' => 'Site launch'], ['en' => 'The site is online.']));
        } finally {
            $this->assertSame([], $this->articles->articles);
            $this->assertSame([], $this->eventBus->published);
        }
    }

    private function handler(): CreateArticleCommandHandler
    {
        return new CreateArticleCommandHandler(
            $this->articles,
            $this->authors,
            $this->slugGenerator(),
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
