<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Gallery;

use ApiPlatform\Metadata\Operation;
use App\Application\Gallery\Port\GalleryImageUrlResolverInterface;
use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Gallery\ReadModel\CategoryRef;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Gallery\Security\GalleryReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use DateTimeImmutable;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\UserInterface;

trait GalleryStateTestTrait
{
    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string PARENT_ID = '550e8400-e29b-41d4-a716-446655440002';

    private const string IMAGE_ID = '550e8400-e29b-41d4-a716-446655440003';

    private const string USER_ID = '550e8400-e29b-41d4-a716-446655440004';

    private function categoryItem(): CategoryItem
    {
        return new CategoryItem(
            id: self::CATEGORY_ID,
            title: 'Oil',
            slug: 'oil',
            description: 'Paintings made with oil.',
            parentId: self::PARENT_ID,
            level: 1,
            imageCount: 2,
            totalImageCount: 5,
            ancestors: [new CategoryRef(self::PARENT_ID, 'Painting', 'painting')],
            children: [],
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    private function imageItem(): ImageItem
    {
        return new ImageItem(
            id: self::IMAGE_ID,
            categoryId: self::CATEGORY_ID,
            ownerId: self::USER_ID,
            imageName: 'abc.jpg',
            width: 1280,
            height: 960,
            weight: 204800,
            viewCount: 7,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme.
     */
    private function reader(?string $userAccountId = null, bool $isAdministrator = false): GalleryReader
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $security->method('isGranted')->willReturn($isAdministrator);

        return new GalleryReader($security);
    }

    private function presenter(?GalleryReader $reader = null): GalleryResourcePresenter
    {
        $resolver = $this->createStub(GalleryImageUrlResolverInterface::class);
        $resolver->method('resolve')->willReturnCallback(static fn (string $name): string => '/uploads/images/community/gallery/' . $name);

        return new GalleryResourcePresenter($resolver, $reader ?? $this->reader());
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
        return new UploadedFile(__FILE__, 'gallery.png', 'image/png', null, true);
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
