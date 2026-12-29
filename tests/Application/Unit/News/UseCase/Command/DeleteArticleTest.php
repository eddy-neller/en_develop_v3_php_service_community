<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\Port\ArticleImageStorageInterface;
use App\Application\News\UseCase\Command\DeleteArticle\DeleteArticleCommand;
use App\Application\News\UseCase\Command\DeleteArticle\DeleteArticleCommandHandler;
use App\Domain\News\Event\ArticleDeletedEvent;
use App\Domain\News\Exception\ArticleEditDeniedException;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteArticleTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testTheModeratorWhoWroteItDeletesItAndItsImage(): void
    {
        $this->storeArticle(imageName: 'old.png');
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->expects($this->once())->method('remove')->with('old.png');

        $this->handler($imageStorage)->handle(new DeleteArticleCommand(NewsIds::ARTICLE, NewsIds::MODERATOR, false));

        $this->assertSame([], $this->articles->articles);
        $this->assertSame([ArticleDeletedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([NewsIds::ARTICLE], $this->articles->readForUpdate, "L'article est relu verrouillé : un envoi simultané laisserait un fichier orphelin.");
    }

    public function testAnArticleWithoutImageRemovesNothing(): void
    {
        $this->storeArticle(authorId: null);
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->handler($imageStorage)->handle(new DeleteArticleCommand(NewsIds::ARTICLE, null, true));

        $this->assertSame([], $this->articles->articles);
    }

    public function testAnotherModeratorIsDeniedAndTheImageStays(): void
    {
        $this->storeArticle(imageName: 'old.png');
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('remove');

        $this->expectException(ArticleEditDeniedException::class);

        $this->handler($imageStorage)->handle(new DeleteArticleCommand(NewsIds::ARTICLE, NewsIds::OTHER_MODERATOR, false));
    }

    public function testAnUnknownArticleIsRefused(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->handler($this->createStub(ArticleImageStorageInterface::class))->handle(new DeleteArticleCommand(NewsIds::UNKNOWN, null, true));
    }

    private function handler(ArticleImageStorageInterface $imageStorage): DeleteArticleCommandHandler
    {
        return new DeleteArticleCommandHandler($this->articles, $imageStorage, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
