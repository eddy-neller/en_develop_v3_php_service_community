<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Article;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\UseCase\Query\DisplayArticle\DisplayArticleQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Article\ArticleGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ArticleGetProviderTest extends TestCase
{
    use NewsStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public static function provideReaders(): iterable
    {
        yield 'visitor' => [null, false];
        yield 'moderator' => [self::OTHER_ID, false];
        yield 'administrator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideReaders')]
    public function testProvideTellsTheQueryWhoIsReading(?string $userAccountId, bool $isAdministrator): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($userAccountId, $isAdministrator): ArticleItem {
                $this->assertInstanceOf(DisplayArticleQuery::class, $query);
                $this->assertSame(self::ARTICLE_ID, $query->articleId);
                $this->assertSame($userAccountId, $query->viewerId);
                $this->assertSame($isAdministrator, $query->includeUnpublished);

                return $this->createArticleItem();
            });

        $resource = $this->provider($this->reader($userAccountId, $isAdministrator, true))
            ->provide($this->operation, ['id' => self::ARTICLE_ID], ['request' => $this->requestIn('fr')]);

        $this->assertSame(self::ARTICLE_ID, $resource->id);
        $this->assertSame('Lancement du site', $resource->title);
        $this->assertSame('site-launch', $resource->slug);
        $this->assertSame('Le site est en ligne.', $resource->content);
        $this->assertSame(3, $resource->nbComment);
        $this->assertSame('/uploads/images/community/news/abc.png', $resource->imageUrl);
        $this->assertSame(['userAccountId' => self::AUTHOR_ID, 'username' => 'mod'], $resource->member);
        $this->assertSame('2026-01-02 10:00:00', $resource->updatedAt->format('Y-m-d H:i:s'));
    }

    public static function provideAuthors(): iterable
    {
        yield 'known here' => [self::AUTHOR_ID, true, ['userAccountId' => self::AUTHOR_ID, 'username' => 'mod']];
        yield 'not yet known here' => [self::AUTHOR_ID, false, ['userAccountId' => self::AUTHOR_ID, 'username' => null]];
        yield 'account deleted' => [null, false, null];
    }

    /**
     * @param array{userAccountId: string, username: string|null}|null $member
     */
    #[DataProvider('provideAuthors')]
    public function testTheAuthorIsShownToEveryone(?string $authorId, bool $authorKnown, ?array $member): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createArticleItem(authorId: $authorId, authorKnown: $authorKnown));

        $this->assertSame($member, $this->provider($this->reader())->provide($this->operation, ['id' => self::ARTICLE_ID])->member);
    }

    public static function provideReservedFields(): iterable
    {
        $translations = [
            'title' => ['en' => 'Site launch', 'fr' => 'Lancement du site'],
            'content' => ['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'],
        ];

        yield 'visitor' => [null, false, self::AUTHOR_ID, null, null];
        yield 'another moderator' => [self::OTHER_ID, false, self::AUTHOR_ID, null, null];
        yield 'its author' => [self::AUTHOR_ID, false, self::AUTHOR_ID, false, $translations];
        yield 'administrator' => [self::OTHER_ID, true, self::AUTHOR_ID, false, $translations];
        yield 'visitor, article without author' => [null, false, null, null, null];
        yield 'administrator, article without author' => [self::OTHER_ID, true, null, false, $translations];
    }

    /**
     * Un champ à `null` est absent de la réponse : qui ne corrige pas l'article ne reçoit ni son état
     * de publication ni ses traductions.
     *
     * @param array<string, array<string, string>>|null $translations
     */
    #[DataProvider('provideReservedFields')]
    public function testReservedFieldsDependOnTheReader(
        ?string $userAccountId,
        bool $isAdministrator,
        ?string $authorId,
        ?bool $published,
        ?array $translations,
    ): void {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createArticleItem(published: false, authorId: $authorId));

        $resource = $this->provider($this->reader($userAccountId, $isAdministrator, true))->provide($this->operation, ['id' => self::ARTICLE_ID]);

        $this->assertSame($published, $resource->published);
        $this->assertSame($translations, $resource->translations);
    }

    public function testProvideFallsBackToEnglish(): void
    {
        $this->queryBus->expects($this->exactly(2))->method('dispatch')->willReturn($this->createArticleItem());
        $provider = $this->provider($this->reader());

        $inGerman = $provider->provide($this->operation, ['id' => self::ARTICLE_ID], ['request' => $this->requestIn('de')]);
        $withoutRequest = $provider->provide($this->operation, ['id' => self::ARTICLE_ID]);

        $this->assertSame(['Site launch', 'The site is online.'], [$inGerman->title, $inGerman->content]);
        $this->assertSame(['Site launch', 'The site is online.'], [$withoutRequest->title, $withoutRequest->content]);
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->provider($this->reader())->provide($this->operation, $uriVariables);
    }

    private function provider(NewsReader $reader): ArticleGetProvider
    {
        return new ArticleGetProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
