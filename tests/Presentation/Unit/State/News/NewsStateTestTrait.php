<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\News;

use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\News\Port\ArticleImageUrlResolverInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\ReadModel\CommentItem;
use App\Application\News\ReadModel\NewsAuthor;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;

trait NewsStateTestTrait
{
    private const string ARTICLE_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string COMMENT_ID = '880e8400-e29b-41d4-a716-446655440001';

    private const string AUTHOR_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    private function createArticleItem(bool $published = true, ?string $authorId = self::AUTHOR_ID, bool $authorKnown = true): ArticleItem
    {
        return new ArticleItem(
            id: self::ARTICLE_ID,
            authorId: $authorId,
            author: null !== $authorId && $authorKnown ? new NewsAuthor($authorId, 'mod', 'Carpe diem', 'Mod signature', 'bar.png') : null,
            title: ['en' => 'Site launch', 'fr' => 'Lancement du site'],
            slug: 'site-launch',
            content: ['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'],
            published: $published,
            commentCount: 3,
            imageName: 'abc.png',
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    private function createCommentItem(?string $authorId = self::AUTHOR_ID, bool $authorKnown = true): CommentItem
    {
        return new CommentItem(
            id: self::COMMENT_ID,
            articleId: self::ARTICLE_ID,
            authorId: $authorId,
            author: null !== $authorId && $authorKnown ? new NewsAuthor($authorId, 'member', 'Carpe diem', 'Member signature', 'bar.png') : null,
            content: 'Great article!',
            createdAt: new DateTimeImmutable('2026-01-03 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-04 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme. Un administrateur est aussi modérateur, comme dans la
     * hiérarchie des rôles.
     */
    private function reader(?string $userAccountId = null, bool $isAdministrator = false, bool $isModerator = false): NewsReader
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturnCallback(static fn (string $role): bool => match ($role) {
            'ROLE_ADMIN' => $isAdministrator,
            'ROLE_MODERATEUR' => $isAdministrator || $isModerator,
            default => false,
        });

        return new NewsReader($security);
    }

    private function presenter(?NewsReader $reader = null): NewsResourcePresenter
    {
        $imageUrlResolver = $this->createStub(ArticleImageUrlResolverInterface::class);
        $imageUrlResolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/news/' . $name,
        );
        $userbarUrlResolver = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $userbarUrlResolver->method('resolve')->willReturnCallback(
            static fn (?string $name): ?string => null === $name ? null : '/uploads/images/community/userbar/' . $name,
        );

        return new NewsResourcePresenter($imageUrlResolver, $userbarUrlResolver, $reader ?? $this->reader());
    }

    private function requestIn(string $locale): Request
    {
        $request = new Request();
        $request->setLocale($locale);

        return $request;
    }
}
