<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Member;

use App\Domain\Member\ValueObject\UserAccountId;
use App\Infrastructure\Persistence\Doctrine\Member\DoctrineMemberForumPostCountReader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineMemberForumPostCountReaderTest extends KernelTestCase
{
    private const string ALICE = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const string BOB = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const string SILENT = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private EntityManagerInterface $em;

    private DoctrineMemberForumPostCountReader $reader;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $this->em = $em;
        $this->reader = new DoctrineMemberForumPostCountReader($em);
    }

    public function testCountByMembersReadsTheCountsTheForumKeeps(): void
    {
        $this->em->getConnection()->insert('forum_member_stats', ['user_account_id' => self::ALICE, 'post_count' => 12]);
        $this->em->getConnection()->insert('forum_member_stats', ['user_account_id' => self::BOB, 'post_count' => 0]);

        $counts = $this->reader->countByMembers([
            UserAccountId::fromString(self::ALICE),
            UserAccountId::fromString(self::BOB),
            UserAccountId::fromString(self::SILENT),
            UserAccountId::fromString(self::ALICE),
        ]);
        ksort($counts);

        $this->assertSame([self::ALICE => 12, self::BOB => 0], $counts, "Un membre qui n'a rien écrit n'a pas de ligne : il est absent.");
    }

    public function testCountByMembersWithoutIdentifiersReadsNothing(): void
    {
        $this->assertSame([], $this->reader->countByMembers([]));
    }
}
