<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\Port\ArticleImageStorageInterface;
use App\Application\News\Port\ArticleImageValidatorInterface;
use App\Application\News\UseCase\Command\ReplaceArticleImage\ReplaceArticleImageCommand;
use App\Application\News\UseCase\Command\ReplaceArticleImage\ReplaceArticleImageCommandHandler;
use App\Application\Shared\Port\FileInterface;
use App\Domain\News\Event\ArticleImageReplacedEvent;
use App\Domain\News\Exception\ArticleEditDeniedException;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\InvalidArticleImageException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class ReplaceArticleImageTest extends TestCase
{
    use NewsTestTrait;

    private FileInterface $file;

    protected function setUp(): void
    {
        $this->setUpNews();
        $this->file = $this->createStub(FileInterface::class);
    }

    public function testTheModeratorWhoWroteItReplacesTheImageAndThePreviousOneIsRemoved(): void
    {
        $this->storeArticle(imageName: 'old.png');
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->expects($this->once())->method('store')->with($this->file)->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('old.png');

        $item = $this->handler($imageStorage)->handle(new ReplaceArticleImageCommand(NewsIds::ARTICLE, NewsIds::MODERATOR, false, $this->file));

        $this->assertSame('new.png', $item->imageName);
        $this->assertSame('mod', $item->author?->username);
        $this->assertSame([ArticleImageReplacedEvent::class], $this->eventBus->publishedClasses());
        $this->assertSame([NewsIds::ARTICLE], $this->articles->readForUpdate, "L'article est relu verrouillé : un envoi simultané laisserait un fichier orphelin.");
    }

    public function testAFirstImageRemovesNothing(): void
    {
        $this->storeArticle(authorId: null);
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->never())->method('remove');

        $item = $this->handler($imageStorage)->handle(new ReplaceArticleImageCommand(NewsIds::ARTICLE, null, true, $this->file));

        $this->assertSame('new.png', $item->imageName);
        $this->assertNull($item->author);
    }

    public function testAnInvalidImageIsRefusedBeforeItIsStored(): void
    {
        $validator = $this->createStub(ArticleImageValidatorInterface::class);
        $validator->method('validate')->willThrowException(InvalidArticleImageException::missing());
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->expects($this->never())->method('store');

        $this->expectException(InvalidArticleImageException::class);

        $this->handler($imageStorage, $validator)->handle(new ReplaceArticleImageCommand(NewsIds::ARTICLE, null, true, $this->file));
    }

    /**
     * Le droit refusé arrive après le dépôt : l'image déposée pour rien est retirée, l'ancienne reste.
     */
    public function testADeniedModeratorLeavesNoOrphanAndKeepsTheOldImage(): void
    {
        $this->storeArticle(imageName: 'old.png');
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('new.png');

        try {
            $this->handler($imageStorage)->handle(new ReplaceArticleImageCommand(NewsIds::ARTICLE, NewsIds::OTHER_MODERATOR, false, $this->file));
            $this->fail('Another moderator must be denied.');
        } catch (ArticleEditDeniedException) {
            $this->assertSame('old.png', $this->articles->articles[NewsIds::ARTICLE]->getImageName());
        }
    }

    public function testAnUnknownArticleLeavesNoOrphan(): void
    {
        $imageStorage = $this->createMock(ArticleImageStorageInterface::class);
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(ArticleNotFoundException::class);

        $this->handler($imageStorage)->handle(new ReplaceArticleImageCommand(NewsIds::UNKNOWN, null, true, $this->file));
    }

    private function handler(ArticleImageStorageInterface $imageStorage, ?ArticleImageValidatorInterface $validator = null): ReplaceArticleImageCommandHandler
    {
        return new ReplaceArticleImageCommandHandler(
            $this->articles,
            $this->authors,
            $validator ?? $this->createStub(ArticleImageValidatorInterface::class),
            $imageStorage,
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
