<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Gallery;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\UseCase\Command\ForgetGalleryImageOwner\ForgetGalleryImageOwnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemoryGalleryImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrat de `/api/gallery` de l'API en_develop_v2, aux écarts près que décrivent
 * `GalleryCategoryResource` et `GalleryImageResource`.
 *
 * `user_moder` a déposé les images du jeu de données (`GalleryTestDataSeeder`), `user_moder_1` est
 * un autre modérateur.
 */
final class GalleryTest extends BaseTest
{
    private const string CATEGORIES = self::URL_API . 'community/gallery/categories';

    private const string IMAGES = self::URL_API . 'community/gallery/images';

    private const string UNKNOWN = '1a2b3c4d-0099-4a00-8000-000000000099';

    private const string AUTHOR = 'user_moder';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    /** PNG 1x1, valide pour `getimagesize()`. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemoryGalleryImageStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $categories = $container->get(CategoryRepositoryInterface::class);
        $images = $container->get(ImageRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$categories instanceof CategoryRepositoryInterface || !$images instanceof ImageRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Gallery test data services not found.');
        }

        new GalleryTestDataSeeder($categories, $images, $transactional)->seed($this->userIdOf(self::AUTHOR));
        $this->getManager()->clear();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    // ---- Catégories : lecture ----

    public function testACategoryDescribesItsPlaceInTheTree(): void
    {
        $art = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART));
        $oil = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));

        self::assertSame([0, 1, 3], [$art['level'], $art['nbImage'], $art['nbImageTotal']]);
        self::assertSame(['Painting'], array_column($art['children'], 'title'));
        self::assertTrue($art['hasChildren']);
        self::assertSame(1, $art['nbChildren']);
        self::assertSame([2, 2, 2], [$oil['level'], $oil['nbImage'], $oil['nbImageTotal']]);
        self::assertFalse($oil['hasChildren']);
        self::assertSame(0, $oil['nbChildren']);
        self::assertSame(['Art', 'Painting'], array_column($oil['ancestors'], 'title'));
        self::assertSame(GalleryTestDataSeeder::PAINTING, $oil['parentId']);
        self::assertArrayHasKey('updatedAt', $oil);
    }

    public static function provideCategoryLists(): Generator
    {
        yield 'Every category, by title' => [[], ['Art', 'Nature', 'Oil', 'Painting']];
        yield 'Roots' => [['level' => 0], ['Art', 'Nature']];
        yield 'Children of Art' => [['parent' => GalleryTestDataSeeder::ART], ['Painting']];
        // Ex aequo (Painting et Oil, deux images chacune) : l'identifiant départage.
        yield 'By branch total' => [['order' => ['nbImageTotal' => 'desc']], ['Art', 'Painting', 'Oil', 'Nature']];
        yield 'Deepest first' => [['order' => ['level' => 'desc']], ['Oil', 'Painting', 'Art', 'Nature']];
        yield 'By title' => [['q' => 'OIL'], ['Oil']];
        yield 'Paginated' => [['itemsPerPage' => 3, 'page' => 2], ['Painting']];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $titles
     */
    #[DataProvider('provideCategoryLists')]
    public function testTheCategoryListFiltersAndSorts(array $query, array $titles): void
    {
        $list = $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query]);

        self::assertSame($titles, array_column($list, 'title'));
        self::assertArrayHasKey('hasChildren', $list[0]);
        self::assertArrayHasKey('nbChildren', $list[0]);
        self::assertArrayNotHasKey('ancestors', $list[0]);
        self::assertArrayNotHasKey('description', $list[0]);
    }

    public function testAnUnknownCategoryIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->category(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/not-a-uuid', Response::HTTP_NOT_FOUND);
    }

    // ---- Catégories : écriture ----

    public function testAnAdministratorCreatesASubcategory(): void
    {
        $created = $this->ok(Request::METHOD_POST, self::CATEGORIES, [
            'json' => ['title' => 'Watercolour', 'description' => 'Paintings made with water.', 'parentId' => GalleryTestDataSeeder::PAINTING],
        ], 'user_admin', Response::HTTP_CREATED);

        self::assertSame('watercolour', $created['slug']);
        self::assertSame(2, $created['level']);
        self::assertSame(['Art', 'Painting'], array_column($created['ancestors'], 'title'));

        $painting = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::PAINTING));
        self::assertSame(['Oil', 'Watercolour'], array_column($painting['children'], 'title'), 'the cached category is purged');
    }

    public static function provideRefusedCreations(): Generator
    {
        yield 'Without token' => [null, ['title' => 'Music'], Response::HTTP_UNAUTHORIZED];
        yield 'As moderator' => ['user_moder', ['title' => 'Music'], Response::HTTP_FORBIDDEN];
        yield 'Title too short' => ['user_admin', ['title' => 'M'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Parent not a uuid' => ['user_admin', ['title' => 'Music', 'parentId' => 'nope'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Unknown parent' => ['user_admin', ['title' => 'Music', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND];
        yield 'Title taken' => ['user_admin', ['title' => 'Nature'], Response::HTTP_CONFLICT];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCreations')]
    public function testARefusedCreation(?string $user, array $payload, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::CATEGORIES, $code, ['json' => $payload], $user);
    }

    public function testMovingABranchRecomputesItsPlace(): void
    {
        $moved = $this->patchCategory(GalleryTestDataSeeder::PAINTING, ['parentId' => GalleryTestDataSeeder::NATURE]);

        self::assertSame([1, 2], [$moved['level'], $moved['nbImageTotal']]);
        self::assertSame(['Nature'], array_column($moved['ancestors'], 'title'));

        $nature = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE));
        $art = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART));
        self::assertSame(2, $nature['nbImageTotal']);
        self::assertSame(1, $art['nbImageTotal']);

        $oil = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));
        self::assertSame(['Nature', 'Painting'], array_column($oil['ancestors'], 'title'));
    }

    public function testANullParentMovesTheCategoryToTheRootAndANullDescriptionRemovesIt(): void
    {
        $this->patchCategory(GalleryTestDataSeeder::OIL, ['description' => 'Paintings made with oil.']);
        $patched = $this->patchCategory(GalleryTestDataSeeder::OIL, ['title' => 'Oil painting']);

        self::assertSame('Paintings made with oil.', $patched['description'], 'an absent field is left unchanged');
        self::assertSame(GalleryTestDataSeeder::PAINTING, $patched['parentId']);

        $patched = $this->patchCategory(GalleryTestDataSeeder::OIL, ['parentId' => null, 'description' => null]);

        self::assertSame(0, $patched['level']);
        self::assertArrayNotHasKey('parentId', $patched);
        self::assertArrayNotHasKey('description', $patched);
    }

    public function testACategoryCannotMoveUnderItsOwnBranch(): void
    {
        $this->fails(Request::METHOD_PATCH, $this->category(GalleryTestDataSeeder::ART), Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['parentId' => GalleryTestDataSeeder::OIL],
        ], 'user_admin', 'A category cannot be moved under itself or one of its subcategories.');
    }

    public function testOnlyAnEmptyCategoryIsDeleted(): void
    {
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::PAINTING), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with subcategories cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::OIL), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with images cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_FORBIDDEN, [], 'user_moder');

        $this->ok(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::NATURE), [], 'user_admin', Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_NOT_FOUND);
    }

    // ---- Images : lecture ----

    public static function provideImageLists(): Generator
    {
        yield 'Every image, newest first' => [[], 3];
        yield 'Directly in Art' => [['category' => GalleryTestDataSeeder::ART], 1];
        yield 'In the branch of Art' => [['category' => GalleryTestDataSeeder::ART, 'includeSubcategories' => 'true'], 3];
        yield 'Directly in Painting' => [['category' => GalleryTestDataSeeder::PAINTING], 0];
        yield 'In the branch of Painting' => [['category' => GalleryTestDataSeeder::PAINTING, 'includeSubcategories' => 'true'], 2];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideImageLists')]
    public function testTheImageListFiltersOnACategoryOrItsBranch(array $query, int $count): void
    {
        $list = $this->ok(Request::METHOD_GET, self::IMAGES, ['query' => $query]);

        self::assertCount($count, $list);
    }

    public function testTheImageListSortsByCategoryTitle(): void
    {
        $list = $this->ok(Request::METHOD_GET, self::IMAGES, ['query' => ['order' => ['category.title' => 'asc']]]);

        self::assertSame([GalleryTestDataSeeder::ART, GalleryTestDataSeeder::OIL, GalleryTestDataSeeder::OIL], array_column($list, 'categoryId'));
        self::assertSame(204800, $list[0]['weight'], 'a gallery card shows the file size');
    }

    public function testAnImageShowsItsAuthorToTheAdministratorOnly(): void
    {
        $visitor = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));
        $admin = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [], 'user_admin');

        self::assertSame('/uploads/images/community/gallery/' . GalleryTestDataSeeder::OIL_IMAGE_NAME, $visitor['imageUrl']);
        self::assertSame([1280, 960, 204800, 0], [$visitor['width'], $visitor['height'], $visitor['weight'], $visitor['nbView']]);
        self::assertArrayNotHasKey('userAccountId', $visitor);
        self::assertSame($this->userIdOf(self::AUTHOR), $admin['userAccountId']);
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->image(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::IMAGES . '?category=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    // ---- Images : écriture ----

    public function testAModeratorUploadsAnImageAndTheCategoryCountsIt(): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::IMAGES, $this->upload(GalleryTestDataSeeder::NATURE), 'user_moder_1', Response::HTTP_CREATED);

        self::assertSame(GalleryTestDataSeeder::NATURE, $uploaded['categoryId']);
        self::assertSame([1, 1, 0], [$uploaded['width'], $uploaded['height'], $uploaded['nbView']]);
        self::assertMatchesRegularExpression('#^/uploads/images/community/gallery/[a-z0-9]{32}\.png$#', $uploaded['imageUrl']);
        self::assertTrue(InMemoryGalleryImageStorage::has(basename($uploaded['imageUrl'])));

        $nature = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE));
        self::assertSame([1, 1], [$nature['nbImage'], $nature['nbImageTotal']]);
    }

    public static function provideRefusedUploads(): Generator
    {
        yield 'Without token' => [null, GalleryTestDataSeeder::NATURE, self::PNG, Response::HTTP_UNAUTHORIZED];
        yield 'As member' => ['user_member', GalleryTestDataSeeder::NATURE, self::PNG, Response::HTTP_FORBIDDEN];
        yield 'Not an image' => ['user_moder', GalleryTestDataSeeder::NATURE, null, Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Without category' => ['user_moder', null, self::PNG, Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Unknown category' => ['user_moder', self::UNKNOWN, self::PNG, Response::HTTP_NOT_FOUND];
    }

    #[DataProvider('provideRefusedUploads')]
    public function testARefusedUpload(?string $user, ?string $categoryId, ?string $png, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::IMAGES, $code, $this->upload($categoryId, $png), $user);
        self::assertSame(0, InMemoryGalleryImageStorage::count(), 'a refused upload leaves nothing in the bucket');
    }

    public function testTheAuthorReplacesTheFileAndTheOldOneIsRemoved(): void
    {
        $first = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), self::AUTHOR);
        $second = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), 'user_admin');

        self::assertNotSame($first['imageUrl'], $second['imageUrl']);
        self::assertFalse(InMemoryGalleryImageStorage::has(basename($first['imageUrl'])));
        self::assertTrue(InMemoryGalleryImageStorage::has(basename($second['imageUrl'])));
    }

    public static function provideEditsByAnotherModerator(): Generator
    {
        yield 'Replace the file' => [Request::METHOD_POST, '/image'];
        yield 'Move' => [Request::METHOD_PATCH, ''];
        yield 'Delete' => [Request::METHOD_DELETE, ''];
    }

    #[DataProvider('provideEditsByAnotherModerator')]
    public function testAnotherModeratorCannotEditTheImage(string $method, string $suffix): void
    {
        $options = match ($method) {
            Request::METHOD_POST => $this->upload(),
            Request::METHOD_PATCH => ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => GalleryTestDataSeeder::NATURE]],
            default => [],
        };

        $this->fails($method, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . $suffix, Response::HTTP_FORBIDDEN, $options, 'user_moder_1', 'Only the administrator or the moderator who uploaded this image can change it.');
        self::assertSame(0, InMemoryGalleryImageStorage::count(), 'a refused replacement leaves nothing in the bucket');
    }

    public function testMovingAnImageMovesOneUnitBetweenTheCounters(): void
    {
        $moved = $this->ok(Request::METHOD_PATCH, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['categoryId' => GalleryTestDataSeeder::NATURE],
        ], self::AUTHOR);

        self::assertSame(GalleryTestDataSeeder::NATURE, $moved['categoryId']);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL))['nbImage']);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE))['nbImage']);
        self::assertSame(2, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART))['nbImageTotal']);
    }

    public function testTheAuthorDeletesTheImageAndItsFile(): void
    {
        $replaced = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), self::AUTHOR);

        $this->ok(Request::METHOD_DELETE, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [], self::AUTHOR, Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemoryGalleryImageStorage::has(basename($replaced['imageUrl'])));
        $this->fails(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE), Response::HTTP_NOT_FOUND);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL))['nbImage']);
    }

    public function testAVisitorCountsAView(): void
    {
        $this->ok(Request::METHOD_PATCH, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH]], null, Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_PATCH, $this->image(self::UNKNOWN) . '/increment', Response::HTTP_NOT_FOUND, ['headers' => ['Content-Type' => self::MERGE_PATCH]]);
    }

    /**
     * Ce que fait le handler de `identity.user.deleted` : l'image reste, sans auteur, et son ancien
     * auteur ne peut plus la retoucher.
     */
    public function testAnImageWhoseAuthorWasDeletedOnlyBelongsToTheAdministrator(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new ForgetGalleryImageOwnerCommand($this->userIdOf(self::AUTHOR)));

        $admin = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [], 'user_admin');
        self::assertArrayNotHasKey('userAccountId', $admin);

        $this->fails(Request::METHOD_DELETE, $this->image(GalleryTestDataSeeder::OIL_IMAGE), Response::HTTP_FORBIDDEN, [], self::AUTHOR);
        $this->ok(Request::METHOD_DELETE, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [], 'user_admin', Response::HTTP_NO_CONTENT);
    }

    // ---- Outils ----

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function ok(string $method, string $url, array $options = [], ?string $user = null, int $code = Response::HTTP_OK): array
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        return Response::HTTP_NO_CONTENT === $code ? [] : $response->toArray(false);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function fails(string $method, string $url, int $code, array $options = [], ?string $user = null, ?string $message = null): void
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        if (null !== $message) {
            self::assertStringContainsString($message, $response->getContent(false));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function patchCategory(string $id, array $payload): array
    {
        return $this->ok(Request::METHOD_PATCH, $this->category($id), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], 'user_admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @return array<string, mixed>
     */
    private function upload(?string $categoryId = null, ?string $png = self::PNG): array
    {
        $contents = null === $png ? 'not an image' : (string) base64_decode($png, true);

        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => null === $categoryId ? [] : ['categoryId' => $categoryId],
                'files' => ['imageFile' => new UploadedFile($this->tempFile($contents), 'gallery.png', 'image/png', null, true)],
            ],
        ];
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gallery-api-');

        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function category(string $id): string
    {
        return self::CATEGORIES . '/' . $id;
    }

    private function image(string $id): string
    {
        return self::IMAGES . '/' . $id;
    }
}
