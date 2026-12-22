<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Member;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Domain\Member\ValueObject\UserAccountId;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit `forum_member_stats`, la table où le forum compte les messages de chaque auteur : c'est la
 * même base, celle du service, et le forum lit déjà celle des membres pour ses auteurs
 * (`DoctrineForumAuthorDirectory`). Une requête par page, sur la clé primaire.
 */
final readonly class DoctrineMemberForumPostCountReader implements MemberForumPostCountReaderInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function countByMembers(array $userAccountIds): array
    {
        $ids = array_values(array_unique(array_map(static fn (UserAccountId $id): string => $id->toString(), $userAccountIds)));

        if ([] === $ids) {
            return [];
        }

        /** @var array<string, int|string> $rows */
        $rows = $this->em->getConnection()->fetchAllKeyValue(
            'SELECT user_account_id, post_count FROM forum_member_stats WHERE user_account_id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );

        return array_map(static fn (int|string $count): int => (int) $count, $rows);
    }
}
