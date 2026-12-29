<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Contact;

use App\Domain\Contact\ValueObject\MemberId;
use App\Infrastructure\Persistence\Doctrine\Contact\DoctrineContactMemberDirectory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineContactMemberDirectoryTest extends KernelTestCase
{
    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const string GONE = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private const string UNKNOWN = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';

    private EntityManagerInterface $em;

    private DoctrineContactMemberDirectory $directory;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->directory = new DoctrineContactMemberDirectory($em);
    }

    public function testFindByIdsReadsTheActiveMembersAndTheirUsername(): void
    {
        $this->insertMember(self::ALICE, 'alice');
        $this->insertMember(self::BOB, null);
        $this->insertMember(self::GONE, 'gone', 'deleted');

        $members = $this->directory->findByIds([
            MemberId::fromString(self::ALICE),
            MemberId::fromString(self::BOB),
            MemberId::fromString(self::GONE),
            MemberId::fromString(self::UNKNOWN),
            MemberId::fromString(self::ALICE),
        ]);

        $ids = array_keys($members);
        sort($ids);

        $this->assertSame([self::ALICE, self::BOB], $ids, "Ni le membre supprimé ni l'inconnu ne sont des membres.");
        $this->assertSame(self::ALICE, $members[self::ALICE]->userAccountId);
        $this->assertSame('alice', $members[self::ALICE]->username);
        $this->assertNull($members[self::BOB]->username, "Un membre dont le pseudo n'est pas encore arrivé reste un membre.");
    }

    public function testFindByIdsWithoutIdentifiersReadsNothing(): void
    {
        $this->assertSame([], $this->directory->findByIds([]));
    }

    public function testOnlyADeletedMemberIsDeleted(): void
    {
        $this->insertMember(self::ALICE, 'alice');
        $this->insertMember(self::GONE, null, 'deleted');

        $this->assertTrue($this->directory->isDeleted(MemberId::fromString(self::GONE)));
        $this->assertFalse($this->directory->isDeleted(MemberId::fromString(self::ALICE)));
        $this->assertFalse($this->directory->isDeleted(MemberId::fromString(self::UNKNOWN)), "Pas encore arrivé par le bus n'est pas supprimé.");
    }

    private function insertMember(string $id, ?string $username, string $status = 'active'): void
    {
        $this->em->getConnection()->insert('member', [
            'user_account_id' => $id,
            'username' => $username,
            'status' => $status,
            'profile' => '{}',
            'userbar_name' => null,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }
}
