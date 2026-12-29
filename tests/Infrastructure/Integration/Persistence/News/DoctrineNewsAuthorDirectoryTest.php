<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\News;

use App\Domain\News\ValueObject\AuthorId;
use App\Infrastructure\Persistence\Doctrine\News\DoctrineNewsAuthorDirectory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineNewsAuthorDirectoryTest extends KernelTestCase
{
    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const string GONE = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private const string UNKNOWN = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';

    private EntityManagerInterface $em;

    private DoctrineNewsAuthorDirectory $directory;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->directory = new DoctrineNewsAuthorDirectory($em);
    }

    public function testFindByIdsReadsTheActiveMembersWithTheirPublicProfile(): void
    {
        $this->insertMember(self::ALICE, 'alice', '{"quote": "Carpe diem", "signature": "Alice, from Paris", "city": "Paris"}', 'abc.png');
        $this->insertMember(self::BOB, null);
        $this->insertMember(self::GONE, 'gone', status: 'deleted');

        $authors = $this->directory->findByIds([
            AuthorId::fromString(self::ALICE),
            AuthorId::fromString(self::BOB),
            AuthorId::fromString(self::GONE),
            AuthorId::fromString(self::UNKNOWN),
            AuthorId::fromString(self::ALICE),
        ]);

        $ids = array_keys($authors);
        sort($ids);

        $this->assertSame([self::ALICE, self::BOB], $ids, "Ni le membre supprimé ni l'inconnu ne sont des auteurs.");
        $this->assertSame('alice', $authors[self::ALICE]->username);
        $this->assertSame('Carpe diem', $authors[self::ALICE]->quote);
        $this->assertSame('Alice, from Paris', $authors[self::ALICE]->signature);
        $this->assertSame('abc.png', $authors[self::ALICE]->userbarName);
        $this->assertNull($authors[self::BOB]->username, "Un membre dont le pseudo n'est pas encore arrivé reste un auteur.");
        $this->assertNull($authors[self::BOB]->quote);
        $this->assertNull($authors[self::BOB]->userbarName);
    }

    public function testFindByIdsWithoutIdentifiersReadsNothing(): void
    {
        $this->assertSame([], $this->directory->findByIds([]));
    }

    public function testOnlyADeletedMemberIsDeleted(): void
    {
        $this->insertMember(self::ALICE, 'alice');
        $this->insertMember(self::GONE, null, status: 'deleted');

        $this->assertTrue($this->directory->isDeleted(AuthorId::fromString(self::GONE)));
        $this->assertFalse($this->directory->isDeleted(AuthorId::fromString(self::ALICE)));
        $this->assertFalse($this->directory->isDeleted(AuthorId::fromString(self::UNKNOWN)), "Pas encore arrivé par le bus n'est pas supprimé.");
    }

    private function insertMember(string $id, ?string $username, string $profile = '{}', ?string $userbarName = null, string $status = 'active'): void
    {
        $this->em->getConnection()->insert('member', [
            'user_account_id' => $id,
            'username' => $username,
            'status' => $status,
            'profile' => $profile,
            'userbar_name' => $userbarName,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }
}
