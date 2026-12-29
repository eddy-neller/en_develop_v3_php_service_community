<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use App\Application\Forum\Port\ForumAuthorDirectoryInterface;
use App\Application\Forum\ReadModel\ForumAuthor;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit les auteurs dans la table des membres, avec leur nombre de messages du forum, en une requête
 * par page : c'est la même base, celle du service, et aucun module ne possède l'autre. Un membre
 * supprimé (pierre tombale) n'est pas un auteur : il n'a plus de profil. Un membre qui n'a encore
 * rien écrit n'a pas de ligne de statistiques : 0 message.
 */
final readonly class DoctrineForumAuthorDirectory implements ForumAuthorDirectoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function findByIds(array $authorIds): array
    {
        $ids = array_values(array_unique(array_map(static fn (AuthorId $id): string => $id->toString(), $authorIds)));

        if ([] === $ids) {
            return [];
        }

        /** @var list<array{0: MemberEntity, postCount: int|string}> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('m', 'COALESCE(s.postCount, 0) AS postCount')
            ->from(MemberEntity::class, 'm')
            ->leftJoin(MemberStatsEntity::class, 's', 'WITH', 's.userAccountId = m.userAccountId')
            ->where('m.userAccountId IN (:ids)')
            ->andWhere('m.status = :active')
            ->setParameter('ids', $ids)
            ->setParameter('active', MemberStatus::Active->value)
            ->getQuery()
            ->getResult();

        $authors = [];

        foreach ($rows as $row) {
            $member = $row[0];
            $profile = $member->getProfile();
            $userAccountId = $member->getUserAccountId()->toString();

            $authors[$userAccountId] = new ForumAuthor(
                userAccountId: $userAccountId,
                username: $member->getUsername(),
                quote: $profile['quote'] ?? null,
                signature: $profile['signature'] ?? null,
                userbarName: $member->getUserbarName(),
                postCount: max(0, (int) $row['postCount']),
            );
        }

        return $authors;
    }

    public function isDeleted(AuthorId $authorId): bool
    {
        return 0 < (int) $this->em->createQueryBuilder()
            ->select('COUNT(m.userAccountId)')
            ->from(MemberEntity::class, 'm')
            ->where('m.userAccountId = :id')
            ->andWhere('m.status = :deleted')
            ->setParameter('id', $authorId->toString())
            ->setParameter('deleted', MemberStatus::Deleted->value)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
