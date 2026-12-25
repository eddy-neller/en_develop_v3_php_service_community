<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Guestbook;

use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use App\Infrastructure\Persistence\Doctrine\Guestbook\DoctrineSignatureRepository;
use App\Infrastructure\Persistence\Doctrine\Guestbook\SignatureEntity;
use App\Infrastructure\Persistence\Doctrine\Guestbook\SignatureMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineSignatureRepositoryTest extends KernelTestCase
{
    private const string FIRST_ID = '11111111-1111-4111-8111-111111111111';

    private const string SECOND_ID = '22222222-2222-4222-8222-222222222222';

    private const string THIRD_ID = '33333333-3333-4333-8333-333333333333';

    private EntityManagerInterface $em;

    private DoctrineSignatureRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $repository = self::getContainer()->get(DoctrineSignatureRepository::class);
        self::assertInstanceOf(DoctrineSignatureRepository::class, $repository);
        $this->repository = $repository;
    }

    public function testAddedSignatureIsReadBackWithItsDates(): void
    {
        $createdAt = new DateTimeImmutable('2019-05-04 18:30:00');
        $updatedAt = new DateTimeImmutable('2020-01-02 08:00:00');
        $this->repository->add($this->signature(self::FIRST_ID, $createdAt, $updatedAt));
        $this->em->clear();

        $signature = $this->repository->findById(SignatureId::fromString(self::FIRST_ID));

        $this->assertNotNull($signature);
        $this->assertSame('Eddy', $signature->getAuthor()->toString());
        $this->assertSame('Bravo pour le site', $signature->getMessage()->toString());
        $this->assertEquals($createdAt, $signature->getCreatedAt());
        $this->assertEquals($updatedAt, $signature->getUpdatedAt());
    }

    public function testFindByIdReturnsNullForAnUnknownSignature(): void
    {
        $this->assertNull($this->repository->findById(SignatureId::fromString(self::FIRST_ID)));
    }

    public function testSavePersistsAModeration(): void
    {
        $this->repository->add($this->signature(self::FIRST_ID));
        $this->em->clear();

        $signature = $this->repository->findById(SignatureId::fromString(self::FIRST_ID));
        $this->assertNotNull($signature);
        $signature->moderate(null, SignatureMessage::fromString('Message corrigé'), new DateTimeImmutable('2025-02-01 10:00:00'));
        $this->repository->save($signature);
        $this->em->clear();

        $reloaded = $this->repository->findById(SignatureId::fromString(self::FIRST_ID));
        $this->assertNotNull($reloaded);
        $this->assertSame('Message corrigé', $reloaded->getMessage()->toString());
        $this->assertSame('2025-02-01 10:00:00', $reloaded->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testSaveThrowsForASignatureThatIsNotStored(): void
    {
        $this->expectException(SignatureNotFoundException::class);

        $this->repository->save($this->signature(self::FIRST_ID));
    }

    public function testDeleteRemovesTheSignature(): void
    {
        $this->repository->add($this->signature(self::FIRST_ID));

        $this->repository->delete($this->signature(self::FIRST_ID));

        $this->em->clear();

        $this->assertNull($this->repository->findById(SignatureId::fromString(self::FIRST_ID)));
    }

    /**
     * Trois signatures de la même seconde : le départage par identifiant rend l'ordre total, et
     * deux pages consécutives ne se recouvrent pas.
     */
    public function testListPaginatesWithATotalOrder(): void
    {
        $sameSecond = new DateTimeImmutable('2025-01-01 10:00:00');
        foreach ([self::THIRD_ID, self::FIRST_ID, self::SECOND_ID] as $id) {
            $this->repository->add($this->signature($id, $sameSecond, $sameSecond));
        }

        $firstPage = $this->repository->list(null, ['createdAt' => 'DESC'], 1, 2);
        $secondPage = $this->repository->list(null, ['createdAt' => 'DESC'], 2, 2);

        $this->assertSame(3, $firstPage['totalItems']);
        $this->assertSame(2, $firstPage['totalPages']);
        $this->assertSame([self::FIRST_ID, self::SECOND_ID], $this->ids($firstPage['items']));
        $this->assertSame([self::THIRD_ID], $this->ids($secondPage['items']));
    }

    public function testListOrdersByCreationDate(): void
    {
        $this->repository->add($this->signature(self::FIRST_ID, new DateTimeImmutable('2025-01-01 10:00:00')));
        $this->repository->add($this->signature(self::SECOND_ID, new DateTimeImmutable('2025-01-03 10:00:00')));
        $this->repository->add($this->signature(self::THIRD_ID, new DateTimeImmutable('2025-01-02 10:00:00')));

        $this->assertSame([self::SECOND_ID, self::THIRD_ID, self::FIRST_ID], $this->ids($this->repository->list(null, ['createdAt' => 'DESC'], 1, 10)['items']));
        $this->assertSame([self::FIRST_ID, self::THIRD_ID, self::SECOND_ID], $this->ids($this->repository->list(null, ['createdAt' => 'ASC'], 1, 10)['items']));
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideSearches')]
    public function testListSearchesTheAuthorAndTheMessage(string $search, array $expectedIds): void
    {
        $this->repository->add($this->signature(self::FIRST_ID, author: 'Zoé', message: 'Un café 100% crème'));
        $this->repository->add($this->signature(self::SECOND_ID, author: 'Café Alice', message: 'Bravo'));
        $this->repository->add($this->signature(self::THIRD_ID, author: 'Bob', message: 'Merci à Zoe'));

        $result = $this->repository->list($search, ['createdAt' => 'ASC'], 1, 10);

        $this->assertSame($expectedIds, $this->ids($result['items']));
        $this->assertSame(count($expectedIds), $result['totalItems']);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'in either field, without the accents' => ['CAFE', [self::FIRST_ID, self::SECOND_ID]];
        yield 'with an accent the message lacks' => ['zoé', [self::FIRST_ID, self::THIRD_ID]];
        yield 'in the author only' => ['alice', [self::SECOND_ID]];
        yield 'a percent sign is a character' => ['0% c', [self::FIRST_ID]];
        yield 'nothing found' => ['b%o', []];
    }

    /**
     * Un aller-retour de mapping sans changement métier ne doit rien rendre sale
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     */
    public function testMappingRoundTripLeavesAnEmptyChangeset(): void
    {
        $this->repository->add($this->signature(self::FIRST_ID));
        $this->em->clear();

        $entity = $this->em->find(SignatureEntity::class, self::FIRST_ID);
        $this->assertInstanceOf(SignatureEntity::class, $entity);

        $mapper = new SignatureMapper();
        $mapper->toDoctrine($mapper->toDomain($entity), $entity);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();

        $this->assertSame([], $unitOfWork->getEntityChangeSet($entity));
    }

    /**
     * @param list<Signature> $signatures
     *
     * @return list<string>
     */
    private function ids(array $signatures): array
    {
        return array_map(static fn (Signature $signature): string => $signature->getId()->toString(), $signatures);
    }

    private function signature(
        string $id,
        ?DateTimeImmutable $createdAt = null,
        ?DateTimeImmutable $updatedAt = null,
        string $author = 'Eddy',
        string $message = 'Bravo pour le site',
    ): Signature {
        $createdAt ??= new DateTimeImmutable('2025-01-01 10:00:00');

        return Signature::reconstitute(
            id: SignatureId::fromString($id),
            author: SignatureAuthor::fromString($author),
            message: SignatureMessage::fromString($message),
            createdAt: $createdAt,
            updatedAt: $updatedAt ?? $createdAt,
        );
    }
}
