<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\NewsAuthor;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\News\ValueObject\AuthorId;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit les auteurs dans la table des membres, en une requête par page : c'est la même base, celle du
 * service, et aucun module ne possède l'autre. Un membre supprimé (pierre tombale) n'est pas un
 * auteur : il n'a plus de profil.
 */
final readonly class DoctrineNewsAuthorDirectory implements NewsAuthorDirectoryInterface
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

        /** @var list<MemberEntity> $members */
        $members = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MemberEntity::class, 'm')
            ->where('m.userAccountId IN (:ids)')
            ->andWhere('m.status = :active')
            ->setParameter('ids', $ids)
            ->setParameter('active', MemberStatus::Active->value)
            ->getQuery()
            ->getResult();

        $authors = [];

        foreach ($members as $member) {
            $profile = $member->getProfile();
            $userAccountId = $member->getUserAccountId()->toString();

            $authors[$userAccountId] = new NewsAuthor(
                userAccountId: $userAccountId,
                username: $member->getUsername(),
                quote: $profile['quote'] ?? null,
                signature: $profile['signature'] ?? null,
                userbarName: $member->getUserbarName(),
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
