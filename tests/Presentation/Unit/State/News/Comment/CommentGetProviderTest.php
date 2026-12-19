<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News\Comment;

use ApiPlatform\Metadata\Operation;
use App\Application\News\ReadModel\CommentItem;
use App\Application\News\UseCase\Query\DisplayComment\DisplayCommentQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\News\State\Comment\CommentGetProvider;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\News\NewsStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CommentGetProviderTest extends TestCase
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
        yield 'member' => [self::AUTHOR_ID, false];
        yield 'moderator' => [self::OTHER_ID, true];
    }

    #[DataProvider('provideReaders')]
    public function testProvideTellsTheQueryWhoOpensIt(string $userAccountId, bool $isModerator): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($userAccountId, $isModerator): CommentItem {
                $this->assertInstanceOf(DisplayCommentQuery::class, $query);
                $this->assertSame(self::COMMENT_ID, $query->commentId);
                $this->assertSame($userAccountId, $query->viewerId);
                $this->assertSame($isModerator, $query->isModerator);

                return $this->createCommentItem();
            });

        $resource = $this->provider($this->reader($userAccountId, false, $isModerator))->provide($this->operation, ['id' => self::COMMENT_ID]);

        $this->assertSame(self::COMMENT_ID, $resource->id);
        $this->assertSame(self::ARTICLE_ID, $resource->articleId);
        $this->assertSame('Great article!', $resource->content);
        $this->assertSame('2026-01-03 10:00:00', $resource->createdAt->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-04 10:00:00', $resource->updatedAt->format('Y-m-d H:i:s'));
    }

    public static function provideAuthors(): iterable
    {
        yield 'known here' => [self::AUTHOR_ID, true, [
            'userAccountId' => self::AUTHOR_ID,
            'username' => 'member',
            'quote' => 'Carpe diem',
            'signature' => 'Member signature',
            'userbarUrl' => '/uploads/images/community/userbar/bar.png',
        ]];
        yield 'not yet known here' => [self::AUTHOR_ID, false, [
            'userAccountId' => self::AUTHOR_ID,
            'username' => null,
            'quote' => null,
            'signature' => null,
            'userbarUrl' => null,
        ]];
        yield 'account deleted' => [null, false, null];
    }

    /**
     * @param array<string, string|null>|null $member
     */
    #[DataProvider('provideAuthors')]
    public function testTheAuthorComesWithItsPublicProfile(?string $authorId, bool $authorKnown, ?array $member): void
    {
        $this->queryBus->expects($this->once())->method('dispatch')->willReturn($this->createCommentItem($authorId, $authorKnown));

        $this->assertSame($member, $this->provider($this->reader(self::OTHER_ID, false, true))->provide($this->operation, ['id' => self::COMMENT_ID])->member);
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

    private function provider(NewsReader $reader): CommentGetProvider
    {
        return new CommentGetProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
