<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Jukebox;

use ApiPlatform\Metadata\Operation;
use App\Application\Jukebox\Port\SongAudioUrlResolverInterface;
use App\Application\Jukebox\ReadModel\CategoryItem;
use App\Application\Jukebox\ReadModel\CategoryRef;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Jukebox\Security\JukeboxReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use DateTimeImmutable;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\UserInterface;

trait JukeboxStateTestTrait
{
    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string PARENT_ID = '550e8400-e29b-41d4-a716-446655440002';

    private const string SONG_ID = '550e8400-e29b-41d4-a716-446655440003';

    private const string USER_ID = '550e8400-e29b-41d4-a716-446655440004';

    private function categoryItem(): CategoryItem
    {
        return new CategoryItem(
            id: self::CATEGORY_ID,
            title: 'Heavy',
            slug: 'heavy',
            description: 'Loud and fast.',
            parentId: self::PARENT_ID,
            level: 1,
            songCount: 2,
            totalSongCount: 5,
            ancestors: [new CategoryRef(self::PARENT_ID, 'Metal', 'metal')],
            children: [],
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    private function songItem(): SongItem
    {
        return new SongItem(
            id: self::SONG_ID,
            categoryId: self::CATEGORY_ID,
            ownerId: self::USER_ID,
            title: 'TM Network - Get Wild',
            fileName: 'abc.mp3',
            msDuration: 238837,
            weight: 3821446,
            listenCount: 7,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme.
     */
    private function reader(?string $userAccountId = null, bool $isAdministrator = false): JukeboxReader
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturn($isAdministrator);

        return new JukeboxReader($security);
    }

    private function presenter(?JukeboxReader $reader = null): JukeboxResourcePresenter
    {
        $resolver = $this->createStub(SongAudioUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(static fn (string $name): string => '/uploads/audio/community/jukebox/' . $name);

        return new JukeboxResourcePresenter($resolver, $reader ?? $this->reader());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    private function operation(): Operation
    {
        return $this->createStub(Operation::class);
    }

    private function uploadedFile(): UploadedFile
    {
        return new UploadedFile(__FILE__, 'Get Wild.mp3', 'audio/mpeg', null, true);
    }

    private function assertInvalidInput(callable $call): void
    {
        try {
            $call();
            $this->fail('An invalid input must be refused.');
        } catch (LogicException $exception) {
            $this->assertSame(PresentationErrorCode::INVALID_INPUT->value, $exception->getMessage());
        }
    }
}
