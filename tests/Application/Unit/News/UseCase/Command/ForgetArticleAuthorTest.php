<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\News\UseCase\Command;

use App\Application\News\UseCase\Command\ForgetArticleAuthor\ForgetArticleAuthorCommand;
use App\Application\News\UseCase\Command\ForgetArticleAuthor\ForgetArticleAuthorCommandHandler;
use App\Domain\News\Event\ArticleAuthorForgottenEvent;
use App\Tests\Application\Unit\News\NewsIds;
use App\Tests\Application\Unit\News\NewsTestTrait;
use PHPUnit\Framework\TestCase;

final class ForgetArticleAuthorTest extends TestCase
{
    use NewsTestTrait;

    protected function setUp(): void
    {
        $this->setUpNews();
    }

    public function testHisArticlesStayPublishedOrNotButWithoutAuthor(): void
    {
        $this->storeArticle(published: true);
        $this->storeArticle(published: false, id: NewsIds::OTHER_ARTICLE, title: 'Summer sale');

        $this->handler()->handle(new ForgetArticleAuthorCommand(NewsIds::MODERATOR));

        $this->assertCount(2, $this->articles->articles);
        $this->assertNull($this->articles->articles[NewsIds::ARTICLE]->getAuthorId());
        $this->assertTrue($this->articles->articles[NewsIds::ARTICLE]->isPublished());
        $this->assertNull($this->articles->articles[NewsIds::OTHER_ARTICLE]->getAuthorId());
        $this->assertFalse($this->articles->articles[NewsIds::OTHER_ARTICLE]->isPublished());
        $this->assertSame([ArticleAuthorForgottenEvent::class, ArticleAuthorForgottenEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheArticlesOfOthersAreLeftAlone(): void
    {
        $this->storeArticle(authorId: NewsIds::OTHER_MODERATOR);

        $this->handler()->handle(new ForgetArticleAuthorCommand(NewsIds::MODERATOR));

        $this->assertSame(NewsIds::OTHER_MODERATOR, $this->articles->articles[NewsIds::ARTICLE]->getAuthorId()?->toString());
        $this->assertSame([], $this->eventBus->published);
    }

    public function testReplayedItChangesNothing(): void
    {
        $this->storeArticle();

        $this->handler()->handle(new ForgetArticleAuthorCommand(NewsIds::MODERATOR));
        $this->handler()->handle(new ForgetArticleAuthorCommand(NewsIds::MODERATOR));

        $this->assertSame([ArticleAuthorForgottenEvent::class], $this->eventBus->publishedClasses());
    }

    private function handler(): ForgetArticleAuthorCommandHandler
    {
        return new ForgetArticleAuthorCommandHandler($this->articles, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
