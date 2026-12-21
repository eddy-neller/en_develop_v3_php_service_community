<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\UpdateArticle\UpdateArticleCommand;
use App\Application\News\UseCase\Command\UpdateArticle\UpdateArticleCommandHandler;
use App\Domain\News\Event\ArticlePublishedEvent;
use App\Domain\News\Event\ArticleRevisedEvent;
use App\Domain\News\Event\ArticleUnpublishedEvent;
use App\Domain\News\Exception\ArticleEditDeniedException;
use App\Domain\News\Exception\ArticleImageRequiredException;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticlePublicationDeniedException;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Exception\InvalidArticleTitleException;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class UpdateArticleTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testTheModeratorWhoWroteItRevisesIt(): void
    {
        $this->storeArticle(published: false);

        $item = $this->handler()->handle(new UpdateArticleCommand(
            NewsIds::ARTICLE,
            NewsIds::MODERATOR,
            false,
            title: ['en' => 'Site relaunch'],
            content: ['en' => 'The site is back.'],
        ));

        $this->assertSame(['en' => 'Site relaunch'], $item->title);
        $this->assertSame('site-relaunch', $item->slug);
        $this->assertSame(['en' => 'The site is back.'], $item->content);
        $this->assertFalse($item->published);
        $this->assertSame('mod', $item->author?->username);
        $this->assertSame([ArticleRevisedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testKeepingItsOwnTitleIsNoConflict(): void
    {
        $this->storeArticle();

        $item = $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, null, true, title: ['en' => 'Site launch', 'fr' => 'Lancement']));

        $this->assertSame(['en' => 'Site launch', 'fr' => 'Lancement'], $item->title);
    }

    public function testTheAdministratorPublishesAndUnpublishesAnyArticle(): void
    {
        $this->storeArticle(authorId: null, published: false, imageName: '0123456789abcdef0123456789abcdef.png');

        $this->assertTrue($this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, null, true, published: true))->published);
        $item = $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, null, true, published: false));

        $this->assertFalse($item->published);
        $this->assertNull($item->author);
        $this->assertSame([ArticlePublishedEvent::class, ArticleUnpublishedEvent::class], $this->eventBus->publishedClasses());
    }

    /**
     * Rien n'est écrit : la correction demandée avec la publication est refusée avec elle.
     */
    public function testAnArticleWithoutImageCannotBePublished(): void
    {
        $this->storeArticle(published: false);

        try {
            $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, null, true, title: ['en' => 'Site relaunch'], published: true));
            $this->fail('Un article sans image ne se publie pas.');
        } catch (ArticleImageRequiredException) {
        }

        $this->assertSame([], $this->eventBus->publishedClasses());
    }

    /**
     * Un modérateur ne publie pas, même son article, même sans rien changer.
     */
    public function testTheModeratorCannotPublish(): void
    {
        $this->storeArticle(published: true);

        $this->expectException(ArticlePublicationDeniedException::class);

        $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, NewsIds::MODERATOR, false, published: true));
    }

    public function testAnotherModeratorIsDenied(): void
    {
        $this->storeArticle();

        $this->expectException(ArticleEditDeniedException::class);

        $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, NewsIds::OTHER_MODERATOR, false, content: ['en' => 'Hijacked.']));
    }

    public function testATitleTakenByAnotherArticleIsAConflict(): void
    {
        $this->storeArticle();
        $this->storeArticle(id: NewsIds::OTHER_ARTICLE, title: 'Summer sale');

        $this->expectException(ArticleTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdateArticleCommand(NewsIds::ARTICLE, null, true, title: ['en' => 'Summer sale']));
    }

    public function testAnInvalidTitleIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(InvalidArticleTitleException::class);

        $this->handler()->handle(new UpdateArticleCommand(NewsIds::UNKNOWN, null, true, title: ['en' => 'A']));
    }

    public function testAnUnknownArticleIsRefused(): void
    {
        $this->expectException(ArticleNotFoundException::class);

        $this->handler()->handle(new UpdateArticleCommand(NewsIds::UNKNOWN, null, true, published: true));
    }

    private function handler(): UpdateArticleCommandHandler
    {
        return new UpdateArticleCommandHandler(
            $this->articles,
            $this->authors,
            $this->slugGenerator(),
            $this->clock(),
            $this->transactional(),
            $this->eventBus,
        );
    }
}
